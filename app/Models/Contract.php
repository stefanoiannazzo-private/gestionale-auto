<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contratto (proposta d'acquisto) generato da una pratica: uno per pratica. Conserva il PDF
 * generato e, dopo la firma, la copia firmata caricata da chi gestisce la vendita.
 */
class Contract extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'total_cents' => 'integer',
            'listing_total_cents' => 'integer',
            'generated_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function signedDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'signed_document_id');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function isSigned(): bool
    {
        return $this->signed_document_id !== null;
    }
}
