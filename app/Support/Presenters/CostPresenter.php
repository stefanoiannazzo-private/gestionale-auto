<?php

namespace App\Support\Presenters;

use App\Models\CostEntry;
use App\Models\WorkOrder;
use App\Services\Costs\VatCalculator;
use App\Support\Money;

/** Righe di lavorazioni e costi per le pagine Inertia (campi espliciti). */
final class CostPresenter
{
    /** @return array<string, mixed> */
    public static function workOrder(WorkOrder $w, bool $withVehicle = false, bool $withSupplier = true): array
    {
        $row = [
            'id' => $w->id,
            'stock_entry_id' => $w->stock_entry_id,
            'description' => $w->description,
            'status' => $w->status->value,
            'status_label' => $w->status->label(),
            'assigned_on' => $w->assigned_on?->toDateString(),
            'expected_release_on' => $w->expected_release_on?->toDateString(),
            'completed_on' => $w->completed_on?->toDateString(),
            'overdue' => $w->isOverdue(),
            'overdue_days' => $w->isOverdue() ? (int) $w->expected_release_on->diffInDays(today()) : null,
            'missing_release_date' => $w->isMissingReleaseDate(),
            'cost' => $w->relationLoaded('cost') && $w->cost ? self::amounts($w->cost) : null,
        ];
        if ($withSupplier) {
            $row['supplier'] = $w->supplier ? ['id' => $w->supplier->id, 'name' => $w->supplier->company_name] : null;
        }
        if ($withVehicle) {
            $row['vehicle'] = $w->stockEntry ? ['id' => $w->stockEntry->id, 'title' => $w->stockEntry->displayTitle(), 'plate' => $w->stockEntry->vehicle?->plate] : null;
        }

        return $row;
    }

    /** @return array<string, mixed> */
    public static function cost(CostEntry $c): array
    {
        return [
            'id' => $c->id,
            'category' => $c->category->value,
            'category_label' => $c->category->label(),
            'description' => $c->description,
            'incurred_on' => $c->incurred_on?->toDateString(),
            'supplier' => $c->supplier ? ['id' => $c->supplier->id, 'name' => $c->supplier->company_name] : null,
            'work_order_id' => $c->work_order_id,
            'excluded' => $c->workOrder?->status?->value === 'cancelled',
            ...self::amounts($c),
        ];
    }

    /** @return array<string, mixed> */
    public static function amounts(CostEntry $c): array
    {
        return [
            'kind' => $c->kind->value,
            'kind_label' => $c->kind->label(),
            'vat_mode' => $c->vat_mode->value,
            'vat_mode_label' => $c->vat_mode->label(),
            'vat_rate' => VatCalculator::rateLabel($c->vat_rate_bp),
            'net' => Money::format($c->net_cents),
            'vat' => Money::format($c->vat_cents),
            'total' => Money::format($c->total_cents),
        ];
    }
}
