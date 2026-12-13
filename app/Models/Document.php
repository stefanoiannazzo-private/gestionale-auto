<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento privato. Un solo record canonico per file; appartenenza esplicita al ciclo di
 * stock (acquisto) e, dalla Fase 6, alla pratica di vendita. Mai pubblico.
 */
class Document extends Model
{
    use BelongsToTenant;

    protected $fillable = ['category', 'description', 'path', 'original_name', 'mime', 'size', 'sha256'];

    protected function casts(): array
    {
        return ['category' => DocumentCategory::class];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
