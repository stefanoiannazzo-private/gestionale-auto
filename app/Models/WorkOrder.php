<?php

namespace App\Models;

use App\Enums\WorkOrderStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Lavorazione affidata a un fornitore su un ciclo di stock. Il suo prezzo vive nell'unica
 * voce di costo collegata (cost_entries.work_order_id), mai in un secondo campo.
 *
 * @property WorkOrderStatus $status
 */
class WorkOrder extends Model
{
    use BelongsToTenant;

    protected $fillable = ['supplier_id', 'description', 'status', 'assigned_on', 'expected_release_on', 'completed_on', 'notes'];

    protected $attributes = ['status' => 'to_start'];

    protected function casts(): array
    {
        return [
            'status' => WorkOrderStatus::class,
            'assigned_on' => 'date',
            'expected_release_on' => 'date',
            'completed_on' => 'date',
        ];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function cost(): HasOne
    {
        return $this->hasOne(CostEntry::class);
    }

    /** Scadenza superata: lavorazione ancora aperta con data presunta di rilascio passata. */
    public function isOverdue(?Carbon $today = null): bool
    {
        $today ??= today();

        return $this->status->isOpen() && $this->expected_release_on !== null && $this->expected_release_on->lt($today);
    }

    /** In corso senza data presunta di rilascio: da completare, mai inventata. */
    public function isMissingReleaseDate(): bool
    {
        return $this->status === WorkOrderStatus::InProgress && $this->expected_release_on === null;
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->whereIn('status', ['to_start', 'in_progress'])
            ->whereNotNull('expected_release_on')
            ->whereDate('expected_release_on', '<', today());
    }
}
