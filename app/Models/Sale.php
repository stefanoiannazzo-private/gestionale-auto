<?php

namespace App\Models;

use App\Enums\SaleStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    /** Voci economiche del contratto: modificabili finché il contratto non è firmato. */
    public const CONTRACT_TERMS = [
        'accessory_items', 'accessories_cents', 'transfer_fee_cents', 'consulting_cents',
        'trade_in_description', 'trade_in_value_cents', 'deposit_cents',
    ];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return [
            'status' => SaleStatus::class,
            'sale_date' => 'date',
            'final_price_cents' => 'integer',
            'accessory_items' => 'array',
            'accessories_cents' => 'integer',
            'transfer_fee_cents' => 'integer',
            'consulting_cents' => 'integer',
            'trade_in_value_cents' => 'integer',
            'deposit_cents' => 'integer',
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

    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class);
    }

    /**
     * Righe degli accessori del contratto, nell'ordine inserito. Il loro totale è in accessories_cents.
     *
     * @return list<array{description: ?string, cents: ?int}>
     */
    public function accessoryItems(): array
    {
        return array_values(array_map(fn (array $i) => [
            'description' => isset($i['description']) && $i['description'] !== '' ? (string) $i['description'] : null,
            'cents' => isset($i['cents']) ? (int) $i['cents'] : null,
        ], $this->accessory_items ?? []));
    }

    /** Prezzo di vendita più consulenza (esente IVA): il "prezzo totale" mostrato nei contratti. */
    public function listingTotalCents(): int
    {
        return (int) $this->final_price_cents + (int) $this->consulting_cents;
    }

    /** Totale del contratto: prezzo + accessori + voltura + consulenza − valore permuta. */
    public function contractTotalCents(): int
    {
        return $this->listingTotalCents() + (int) $this->accessories_cents + (int) $this->transfer_fee_cents - (int) $this->trade_in_value_cents;
    }

    /** Da saldare prima della consegna: totale meno caparra confirmatoria. */
    public function balanceDueCents(): int
    {
        return $this->contractTotalCents() - (int) $this->deposit_cents;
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
