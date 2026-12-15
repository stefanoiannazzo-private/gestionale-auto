<?php

namespace App\Models;

use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Ciclo di stock: ingresso di un veicolo con il suo acquisto, i suoi costi (Fase 5), la sua
 * vendita (Fase 6) e le sue foto e pubblicazioni. Gli stati commerciale ed editoriale sono separati.
 *
 * @property CommercialStatus $commercial_status
 * @property EditorialStatus $editorial_status
 */
class StockEntry extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'purchase_date', 'purchase_price_cents', 'mileage_km', 'title', 'public_description',
        'base_price_cents', 'internal_notes',
    ];

    protected $attributes = [
        'commercial_status' => 'for_sale',
        'editorial_status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'purchase_price_cents' => 'integer',
            'base_price_cents' => 'integer',
            'commercial_status' => CommercialStatus::class,
            'editorial_status' => EditorialStatus::class,
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(StockPhoto::class)->orderBy('position')->orderBy('id');
    }

    public function cover(): HasOne
    {
        return $this->hasOne(StockPhoto::class)->where('is_cover', true);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderByDesc('id');
    }

    public function conditionReport(): HasOne
    {
        return $this->hasOne(ConditionReport::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class)->orderByRaw("FIELD(status, 'in_progress', 'to_start', 'completed', 'cancelled')")->orderBy('expected_release_on')->orderBy('id');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(CostEntry::class)->orderBy('incurred_on')->orderBy('id');
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->orderByDesc('id');
    }

    public function confirmedSale(): HasOne
    {
        return $this->hasOne(Sale::class)->where('status', 'confirmed');
    }

    public function displayTitle(): string
    {
        return $this->title ?: ($this->vehicle?->name() ?: 'Veicolo senza titolo');
    }

    /** Etichetta usata nelle ricerche a tendina (es. nuova pratica di vendita). */
    public function optionLabel(): string
    {
        return $this->displayTitle().($this->vehicle?->plate ? ' · '.$this->vehicle->plate : '');
    }

    public function isOpen(): bool
    {
        return $this->commercial_status !== CommercialStatus::Sold;
    }

    public function scopeSearch(Builder $query, string $term): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $ident = Vehicle::normalizeIdentifier($term);

        $query->where(function (Builder $q) use ($like, $ident) {
            $q->where('title', 'like', $like)
                ->orWhereHas('vehicle', function (Builder $v) use ($like, $ident) {
                    $v->where('version', 'like', $like)
                        ->orWhereHas('make', fn (Builder $m) => $m->where('name', 'like', $like))
                        ->orWhereHas('model', fn (Builder $m) => $m->where('name', 'like', $like))
                        ->orWhereRaw(
                            "CONCAT_WS(' ', (select name from vehicle_makes where vehicle_makes.id = vehicles.make_id), (select name from vehicle_models where vehicle_models.id = vehicles.model_id)) like ?",
                            [$like]
                        );
                    if ($ident !== null) {
                        $identLike = '%'.$ident.'%';
                        $v->orWhere('plate_normalized', 'like', $identLike)->orWhere('vin_normalized', 'like', $identLike);
                    }
                });
        });
    }
}
