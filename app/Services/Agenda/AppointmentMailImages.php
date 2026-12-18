<?php

namespace App\Services\Agenda;

use App\Models\Appointment;
use App\Models\StockPhoto;
use App\Models\TenantSetting;
use App\Services\Vehicles\PhotoService;
use App\Support\Tenancy\TenantStorage;
use GdImage;
use Throwable;

/**
 * Immagini incorporate nelle email degli appuntamenti: foto di copertina del veicolo (JPEG 16:9,
 * letto da ogni client di posta) e logo del rivenditore. Vanno nel messaggio come allegati inline,
 * quindi funzionano anche per veicoli non più pubblicati. Un errore non blocca l'email: niente immagine.
 */
class AppointmentMailImages
{
    public function __construct(private readonly PhotoService $photos, private readonly TenantStorage $storage) {}

    public function cover(Appointment $a): ?string
    {
        if (! $a->stock_entry_id || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        try {
            $photo = StockPhoto::query()->where('stock_entry_id', $a->stock_entry_id)
                ->orderByDesc('is_cover')->orderBy('position')->orderBy('id')->first();
            $path = $photo ? ($this->photos->variantPath($photo, 'medium') ?? $this->photos->variantPath($photo, 'large')) : null;
            $src = $path ? @imagecreatefromstring((string) $this->storage->disk()->get($path)) : false;
            if (! $src instanceof GdImage) {
                return null;
            }
            // Ritaglio centrale 16:9 a 1200×675 (resa nitida sugli schermi ad alta densità a 600 px).
            [$w, $h] = [imagesx($src), imagesy($src)];
            $cw = min($w, (int) round($h * 16 / 9));
            $ch = (int) round($cw * 9 / 16);
            $out = imagecreatetruecolor(1200, 675);
            imagecopyresampled($out, $src, 0, 0, (int) (($w - $cw) / 2), (int) (($h - $ch) / 2), 1200, 675, $cw, $ch);
            ob_start();
            imagejpeg($out, null, 80);

            return (string) ob_get_clean();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return array{data: string, mime: string}|null */
    public function logo(): ?array
    {
        $path = TenantSetting::current()->logo_path;
        try {
            if (! $path || ! $this->storage->owns($path) || ! $this->storage->disk()->exists($path)) {
                return null;
            }
            $bytes = (string) $this->storage->disk()->get($path);
            $type = @getimagesizefromstring($bytes)[2] ?? null;
            if ($type === IMAGETYPE_WEBP && ($img = @imagecreatefromstring($bytes)) instanceof GdImage) {
                imagesavealpha($img, true);
                ob_start();
                imagepng($img);
                $bytes = (string) ob_get_clean();
                $type = IMAGETYPE_PNG;
            }

            return match ($type) {
                IMAGETYPE_PNG => ['data' => $bytes, 'mime' => 'image/png'],
                IMAGETYPE_JPEG => ['data' => $bytes, 'mime' => 'image/jpeg'],
                IMAGETYPE_GIF => ['data' => $bytes, 'mime' => 'image/gif'],
                default => null, // SVG e altri formati: molti client di posta non li mostrano
            };
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
