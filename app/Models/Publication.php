<?php

namespace App\Models;

use App\Enums\PublicationState;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pubblicazione di un ciclo di stock su un canale. Il prezzo è ereditato dal prezzo base della
 * scheda salvo un prezzo specifico per il canale, che non viene mai sovrascritto.
 *
 * @property PublicationState $state
 */
class Publication extends Model
{
    use BelongsToTenant;

    protected $attributes = ['desired_state' => 'unpublished', 'state' => 'removed', 'version' => 1, 'failures' => 0];

    protected function casts(): array
    {
        return [
            'state' => PublicationState::class,
            'price_override_cents' => 'integer',
            'version' => 'integer',
            'synced_version' => 'integer',
            'failures' => 'integer',
            'first_published_at' => 'datetime',
            'published_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PublicationAttempt::class)->orderByDesc('id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function wantsPublished(): bool
    {
        return $this->desired_state === 'published';
    }

    /** Prezzo effettivo sul canale: specifico se impostato, altrimenti il prezzo base attuale. */
    public function effectivePriceCents(): ?int
    {
        return $this->price_override_cents ?? $this->stockEntry?->base_price_cents;
    }
}
