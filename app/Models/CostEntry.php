<?php

namespace App\Models;

use App\Enums\CostCategory;
use App\Enums\CostKind;
use App\Enums\VatMode;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Voce di costo del ciclo di stock, importi in centesimi interi. Imponibile, IVA e totale
 * sono calcolati da VatCalculator e salvati: il riepilogo somma i totali delle voci (D-007).
 */
class CostEntry extends Model
{
    use BelongsToTenant;

    protected $fillable = ['category', 'supplier_id', 'description', 'incurred_on', 'kind'];

    protected function casts(): array
    {
        return [
            'category' => CostCategory::class,
            'kind' => CostKind::class,
            'vat_mode' => VatMode::class,
            'incurred_on' => 'date',
            'vat_rate_bp' => 'integer',
            'amount_entered_cents' => 'integer',
            'net_cents' => 'integer',
            'vat_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
