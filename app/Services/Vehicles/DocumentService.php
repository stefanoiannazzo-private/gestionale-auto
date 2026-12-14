<?php

namespace App\Services\Vehicles;

use App\Enums\DocumentCategory;
use App\Models\Document;
use App\Models\Sale;
use App\Models\StockEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Documenti privati d'acquisto del ciclo di stock. Disco privato, download solo tramite
 * controller autorizzato; nessun percorso pubblico.
 */
class DocumentService
{
    public function __construct(
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function upload(StockEntry $entry, UploadedFile $file, ?string $description, User $by): Document
    {
        return $this->store($entry, null, $file, $description, $by);
    }

    /** Allegato della pratica: un solo record e un solo file, letto da cliente e veicolo tramite la pratica. */
    public function uploadToSale(Sale $sale, UploadedFile $file, ?string $description, User $by, DocumentCategory $category = DocumentCategory::Sale): Document
    {
        return $this->store(null, $sale, $file, $description, $by, $category);
    }

    /** PDF prodotto dal gestionale (stato d'uso, contratto): stesso disco privato, stesso record canonico. */
    public function storeGenerated(StockEntry|Sale $owner, string $bytes, string $name, DocumentCategory $category, ?string $description, User $by): Document
    {
        $sale = $owner instanceof Sale ? $owner : null;
        $folder = $sale ? 'documents/sales/'.$sale->id : 'documents/purchase/'.$owner->id;
        $path = $this->storage->put($folder.'/'.Str::uuid()->toString().'.pdf', $bytes);

        try {
            return DB::transaction(function () use ($owner, $sale, $bytes, $name, $category, $description, $by, $path) {
                $doc = new Document([
                    'category' => $category,
                    'description' => $description,
                    'path' => $path,
                    'original_name' => mb_substr($name, 0, 255),
                    'mime' => 'application/pdf',
                    'size' => strlen($bytes),
                    'sha256' => hash('sha256', $bytes),
                ]);
                $doc->stock_entry_id = $sale ? null : $owner->id;
                $doc->sale_id = $sale?->id;
                $doc->uploaded_by = $by->id;
                $doc->save();
                $this->audit->log('document.generated', $owner, ['document_id' => $doc->id, 'category' => $category->value]);

                return $doc;
            });
        } catch (\Throwable $e) {
            $this->storage->disk()->delete($path);
            throw $e;
        }
    }

    private function store(?StockEntry $entry, ?Sale $sale, UploadedFile $file, ?string $description, User $by, ?DocumentCategory $category = null): Document
    {
        $mime = (string) $file->getMimeType(); // tipo rilevato dal contenuto
        $ext = match ($mime) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };
        $folder = $sale ? 'documents/sales/'.$sale->id : 'documents/purchase/'.$entry->id;
        $path = $this->storage->put($folder.'/'.Str::uuid()->toString().'.'.$ext, file_get_contents($file->getRealPath()));

        try {
            return DB::transaction(function () use ($entry, $sale, $file, $description, $by, $path, $mime, $category) {
                $doc = new Document([
                    'category' => $category ?? ($sale ? DocumentCategory::Sale : DocumentCategory::Purchase),
                    'description' => $description,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $mime,
                    'size' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                ]);
                $doc->stock_entry_id = $entry?->id;
                $doc->sale_id = $sale?->id;
                $doc->uploaded_by = $by->id;
                $doc->save();
                $this->audit->log('document.uploaded', $sale ?? $entry, ['document_id' => $doc->id, 'category' => $doc->category->value]);

                return $doc;
            });
        } catch (\Throwable $e) {
            $this->storage->disk()->delete($path);
            throw $e;
        }
    }

    /** Documento d'acquisto creato da un file già nel disco privato del tenant (es. importazione): copia separata. */
    public function attachStored(StockEntry $entry, string $sourcePath, string $originalName, string $mime, ?string $description, User $by): Document
    {
        if (! $this->storage->owns($sourcePath)) {
            throw new \InvalidArgumentException('File non appartenente al tenant.');
        }
        $ext = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
        $path = $this->storage->path('documents/purchase/'.$entry->id.'/'.Str::uuid()->toString().'.'.$ext);
        $this->storage->disk()->copy($sourcePath, $path);

        try {
            return DB::transaction(function () use ($entry, $path, $originalName, $mime, $description, $by) {
                $disk = $this->storage->disk();
                $doc = new Document([
                    'category' => DocumentCategory::Purchase,
                    'description' => $description,
                    'path' => $path,
                    'original_name' => mb_substr($originalName, 0, 255),
                    'mime' => $mime,
                    'size' => $disk->size($path),
                    'sha256' => hash('sha256', (string) $disk->get($path)),
                ]);
                $doc->stock_entry_id = $entry->id;
                $doc->uploaded_by = $by->id;
                $doc->save();
                $this->audit->log('document.uploaded', $entry, ['document_id' => $doc->id, 'category' => $doc->category->value]);

                return $doc;
            });
        } catch (\Throwable $e) {
            $this->storage->disk()->delete($path);
            throw $e;
        }
    }

    public function delete(StockEntry|Sale $owner, Document $document): void
    {
        $path = $document->path;
        $document->delete();
        if ($this->storage->owns($path)) {
            $this->storage->disk()->delete($path);
        }
        $this->audit->log('document.deleted', $owner, ['document_id' => $document->id, 'name' => $document->original_name]);
    }

    public function pathFor(Document $document): ?string
    {
        return $this->storage->owns($document->path) && $this->storage->disk()->exists($document->path) ? $document->path : null;
    }
}
