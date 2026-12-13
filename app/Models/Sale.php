<?php

namespace App\Models;

use App\Enums\SaleStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pratica di vendita: collega un ciclo di stock a un cliente. Data e prezzo definitivo vivono
 * solo qui; scheda veicolo e storico cliente li leggono da questa pratica (nessuna copia).
 * Alla conferma si salva uno snapshot di cliente e veicolo: modifiche successive alle
 * anagrafiche non riscrivono la rappresentazione storica della vendita.
 *
 * @property SaleStatus $status
 */
class Sale extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'sale_date', 'final_price_cents', 'notes'];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return [
            'status' => SaleStatus::class,
            'sale_date' => 'date',
            'final_price_cents' => 'integer',
            'snapshot' => 'array',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderByDesc('id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(SaleRevision::class)->orderByDesc('id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** Nome del cliente come appariva alla conferma (snapshot) o attuale per le bozze. */
    public function customerName(): string
    {
        return $this->snapshot['customer']['name'] ?? $this->customer?->displayName() ?? '—';
    }

    public function vehicleTitle(): string
    {
        return $this->snapshot['vehicle']['title'] ?? $this->stockEntry?->displayTitle() ?? '—';
    }
}
