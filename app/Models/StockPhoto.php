<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto destinata agli annunci. Originale e varianti stanno sul disco privato del tenant:
 * il gestionale le serve tramite controller autorizzato; il sito (Fase 9) esporrà solo le
 * varianti dei veicoli pubblicati.
 */
class StockPhoto extends Model
{
    use BelongsToTenant;

    protected $fillable = ['position', 'directory', 'original_name', 'mime', 'size', 'width', 'height', 'sha256', 'variants'];

    protected $attributes = ['is_cover' => false];

    protected function casts(): array
    {
        return ['variants' => 'array', 'is_cover' => 'boolean'];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }
}
