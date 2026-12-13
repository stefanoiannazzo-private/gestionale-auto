<?php

namespace App\Services\Vehicles;

use App\Enums\EditorialStatus;
use App\Models\StockEntry;
use App\Models\StockPhoto;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Publishing\PublicationService;
use App\Support\Tenancy\TenantStorage;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Galleria del ciclo di stock: caricamento con varianti WebP, copertina unica, riordino,
 * eliminazione. Le varianti sono ricodificate da zero: i metadati EXIF (posizione GPS
 * compresa) non arrivano mai nelle immagini destinate agli annunci.
 */
class PhotoService
{
    public function __construct(
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
        private readonly Publishability $publishability,
        private readonly PublicationService $publications,
    ) {}

    /** Dopo un cambio di foto: una scheda pronta rimasta senza foto torna in bozza; i canali si aggiornano o ritirano. */
    private function photosChanged(StockEntry $entry): void
    {
        $entry->refresh();
        if ($entry->editorial_status === EditorialStatus::Ready && ! $this->publishability->isPublishable($entry)) {
            $entry->editorial_status = EditorialStatus::Draft;
            $entry->save();
            $this->audit->log('vehicle.marked_draft', $entry, ['reason' => 'foto mancanti']);
        }
        $this->publications->entryChanged($entry);
    }

    public function upload(StockEntry $entry, UploadedFile $file, User $by): StockPhoto
    {
        $max = (int) config('vehicles.photos.max_per_vehicle');
        if ($entry->photos()->count() >= $max) {
            throw new VehicleException("Hai raggiunto il limite di {$max} foto per veicolo.");
        }

        $info = @getimagesize($file->getRealPath());
        if ($info === false) {
            throw new VehicleException('Il file non è un\'immagine leggibile.');
        }
        [$w, $h] = $info;
        $min = (int) config('vehicles.photos.min_side_px');
        if (min($w, $h) < $min) {
            throw new VehicleException("La foto è troppo piccola: il lato corto deve essere almeno {$min} pixel.");
        }
        if ($w * $h > 60_000_000) {
            throw new VehicleException('La foto ha una risoluzione troppo alta (oltre 60 megapixel).');
        }

        $previousLimit = ini_get('memory_limit');
        ini_set('memory_limit', '1024M');

        try {
            $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
            if (! $image instanceof GdImage) {
                throw new VehicleException('Impossibile leggere l\'immagine.');
            }
            $image = $this->applyExifOrientation($image, $file);

            $relativeDir = 'photos/'.$entry->id.'/'.Str::uuid()->toString();
            $ext = match ($info['mime']) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'jpg',
            };
            $this->storage->put("{$relativeDir}/original.{$ext}", file_get_contents($file->getRealPath()));

            $variants = [];
            foreach (config('vehicles.photos.variants') as $name => $longSide) {
                $variants[$name] = $this->storeVariant($image, $relativeDir, $name, (int) $longSide);
            }
            $width = imagesx($image);
            $height = imagesy($image);
            imagedestroy($image);
        } finally {
            ini_set('memory_limit', (string) $previousLimit);
        }

        $directory = $this->storage->path($relativeDir);

        try {
            return DB::transaction(function () use ($entry, $file, $info, $width, $height, $variants, $directory, $by) {
                StockEntry::query()->whereKey($entry->id)->lockForUpdate()->first();
                $photo = new StockPhoto([
                    'position' => (int) $entry->photos()->max('position') + 1,
                    'directory' => $directory,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $info['mime'],
                    'size' => $file->getSize(),
                    'width' => $width,
                    'height' => $height,
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'variants' => $variants,
                ]);
                $photo->stock_entry_id = $entry->id;
                $photo->uploaded_by = $by->id;
                $photo->is_cover = ! $entry->photos()->where('is_cover', true)->exists();
                $photo->save();

                $this->audit->log('photo.uploaded', $entry, ['photo_id' => $photo->id]);
                $this->publications->entryChanged($entry);

                return $photo;
            });
        } catch (\Throwable $e) {
            $this->storage->disk()->deleteDirectory($directory);
            throw $e;
        }
    }

    public function setCover(StockEntry $entry, StockPhoto $photo): void
    {
        DB::transaction(function () use ($entry, $photo) {
            StockEntry::query()->whereKey($entry->id)->lockForUpdate()->first();
            StockPhoto::query()->where('stock_entry_id', $entry->id)->where('is_cover', true)->update(['is_cover' => false]);
            $photo->is_cover = true;
            $photo->save();
        });
        $this->audit->log('photo.cover_set', $entry, ['photo_id' => $photo->id]);
        $this->photosChanged($entry);
    }

    /** @param  list<int>  $ids  tutti gli id delle foto del ciclo, nel nuovo ordine */
    public function reorder(StockEntry $entry, array $ids): void
    {
        DB::transaction(function () use ($entry, $ids) {
            StockEntry::query()->whereKey($entry->id)->lockForUpdate()->first();
            $current = $entry->photos()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $given = collect($ids)->map(fn ($id) => (int) $id);
            if ($given->duplicates()->isNotEmpty() || $given->sort()->values()->all() !== $current) {
                throw new VehicleException('L\'ordine inviato non corrisponde alle foto del veicolo: ricarica la pagina.');
            }
            foreach ($given->values() as $i => $id) {
                StockPhoto::query()->whereKey($id)->update(['position' => $i + 1]);
            }
        });
        $this->audit->log('photos.reordered', $entry);
        $this->photosChanged($entry);
    }

    public function delete(StockEntry $entry, StockPhoto $photo): void
    {
        $directory = $photo->directory;
        DB::transaction(function () use ($entry, $photo) {
            StockEntry::query()->whereKey($entry->id)->lockForUpdate()->first();
            $wasCover = $photo->is_cover;
            $photo->delete();
            if ($wasCover) {
                $next = $entry->photos()->first();
                if ($next) {
                    $next->is_cover = true;
                    $next->save();
                }
            }
        });
        if ($this->storage->owns($directory)) {
            $this->storage->disk()->deleteDirectory($directory);
        }
        $this->audit->log('photo.deleted', $entry, ['photo_id' => $photo->id]);
        $this->photosChanged($entry);
    }

    /** Percorso del file di una variante, verificato come appartenente al tenant corrente. */
    public function variantPath(StockPhoto $photo, string $variant): ?string
    {
        $file = $photo->variants[$variant] ?? null;
        if ($file === null) {
            return null;
        }
        $path = $photo->directory.'/'.$file;

        return $this->storage->owns($path) && $this->storage->disk()->exists($path) ? $path : null;
    }

    private function storeVariant(GdImage $image, string $relativeDir, string $name, int $longSide): string
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $longSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        // Fondo bianco per le immagini con trasparenza (gli annunci non la gestiscono in modo uniforme).
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagewebp($out, null, (int) config('vehicles.photos.quality'));
        $bytes = (string) ob_get_clean();
        imagedestroy($out);

        $fileName = "{$name}.webp";
        $this->storage->put("{$relativeDir}/{$fileName}", $bytes);

        return $fileName;
    }

    private function applyExifOrientation(GdImage $image, UploadedFile $file): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($file->getRealPath());
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
