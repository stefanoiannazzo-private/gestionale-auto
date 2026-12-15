<?php

namespace App\Services\Costs;

use App\Enums\CostCategory;
use App\Enums\CostKind;
use App\Enums\VatMode;
use App\Enums\WorkOrderStatus;
use App\Models\CostEntry;
use App\Models\StockEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Lavorazioni e voci di costo del ciclo di stock. Il prezzo di una lavorazione è la sua unica
 * voce di costo; le voci di categoria «lavorazione» non si creano a mano.
 */
class CostService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{supplier_id: int, description: string, status: string, assigned_on: ?string, expected_release_on: ?string, completed_on: ?string, notes: ?string, price_cents: ?int, vat_mode: ?string, vat_rate_bp: ?int, price_final: bool}  $data
     */
    public function saveWorkOrder(StockEntry $entry, ?WorkOrder $work, array $data, User $by): WorkOrder
    {
        return DB::transaction(function () use ($entry, $work, $data, $by) {
            $isNew = $work === null;
            $work ??= new WorkOrder;
            $previousStatus = $work->status ?? null;
            $work->fill([
                'supplier_id' => $data['supplier_id'],
                'description' => $data['description'],
                'status' => $data['status'],
                'assigned_on' => $data['assigned_on'],
                'expected_release_on' => $data['expected_release_on'],
                'completed_on' => $data['completed_on'],
                'notes' => $data['notes'],
            ]);
            if ($isNew) {
                $work->stock_entry_id = $entry->id;
                $work->created_by = $by->id;
            }
            $work->save();

            $cost = $work->cost()->first();
            if ($data['price_cents'] === null) {
                $cost?->delete();
            } else {
                $cost ??= new CostEntry;
                $cost->fill([
                    'category' => CostCategory::Work,
                    'supplier_id' => $work->supplier_id,
                    'description' => $work->description,
                    'incurred_on' => $work->completed_on ?? $work->assigned_on,
                    'kind' => $data['price_final'] ? CostKind::Actual : CostKind::Estimate,
                ]);
                $this->applyAmounts($cost, $data['price_cents'], VatMode::from((string) $data['vat_mode']), $data['vat_rate_bp']);
                if (! $cost->exists) {
                    $cost->stock_entry_id = $entry->id;
                    $cost->work_order_id = $work->id;
                    $cost->created_by = $by->id;
                }
                $cost->save();
            }

            $this->audit->log($isNew ? 'work_order.created' : 'work_order.updated', $entry, array_filter([
                'work_order_id' => $work->id,
                'status' => $previousStatus !== $work->status ? $work->status->value : null,
            ]));

            return $work;
        });
    }

    /**
     * Cancella definitivamente una lavorazione, in qualunque stato, con la sua voce di costo:
     * i totali del riepilogo si ricalcolano da soli. Nel registro resta una traccia leggibile.
     */
    public function deleteWorkOrder(StockEntry $entry, WorkOrder $work): void
    {
        DB::transaction(function () use ($entry, $work) {
            $work = WorkOrder::query()->with(['cost', 'supplier'])->whereKey($work->id)->lockForUpdate()->firstOrFail();
            $cost = $work->cost;

            // Ordine imposto dalle chiavi esterne: prima la voce di costo, poi la lavorazione.
            $cost?->delete();
            $work->delete();

            $this->audit->log('work_order.deleted', $entry, array_filter([
                'work_order_id' => $work->id,
                'descrizione' => $work->description,
                'fornitore' => $work->supplier?->company_name,
                'stato' => $work->status->label(),
                'prezzo' => $cost ? Money::format($cost->total_cents) : null,
            ]), $entry->tenant_id);
        });
    }

    /**
     * @param  array{category: string, supplier_id: ?int, description: ?string, incurred_on: ?string, kind: string, amount_cents: int, vat_mode: string, vat_rate_bp: ?int, document_import_id?: ?int}  $data
     */
    public function saveCost(StockEntry $entry, ?CostEntry $cost, array $data, User $by): CostEntry
    {
        if ($data['category'] === CostCategory::Work->value || $cost?->category === CostCategory::Work) {
            throw new \DomainException('I costi di lavorazione si gestiscono dalla lavorazione.');
        }

        return DB::transaction(function () use ($entry, $cost, $data, $by) {
            $isNew = $cost === null;
            $cost ??= new CostEntry;
            $cost->fill([
                'category' => $data['category'],
                'supplier_id' => $data['supplier_id'],
                'description' => $data['description'],
                'incurred_on' => $data['incurred_on'],
                'kind' => $data['kind'],
            ]);
            $this->applyAmounts($cost, $data['amount_cents'], VatMode::from($data['vat_mode']), $data['vat_rate_bp']);
            if ($isNew) {
                $cost->stock_entry_id = $entry->id;
                $cost->created_by = $by->id;
                $cost->document_import_id = $data['document_import_id'] ?? null; // spesa nata da una fattura importata
            }
            $cost->save();
            $this->audit->log($isNew ? 'cost.created' : 'cost.updated', $entry, array_filter(['cost_id' => $cost->id, 'category' => $cost->category->value, 'document_import_id' => $cost->document_import_id]));

            return $cost;
        });
    }

    public function deleteCost(StockEntry $entry, CostEntry $cost): void
    {
        if ($cost->category === CostCategory::Work) {
            throw new \DomainException('Il costo di una lavorazione si toglie dalla lavorazione.');
        }
        $cost->delete();
        $this->audit->log('cost.deleted', $entry, ['cost_id' => $cost->id, 'category' => $cost->category->value]);
    }

    /**
     * Riepilogo economico del ciclo. Le voci di lavorazioni annullate restano visibili ma non
     * entrano nei totali. La differenza gestionale lorda esiste solo con un prezzo definitivo.
     *
     * @return array<string, ?int>
     */
    public function summary(StockEntry $entry, ?int $finalPriceCents = null): array
    {
        $costs = CostEntry::query()->with('workOrder')->where('stock_entry_id', $entry->id)->get()
            ->reject(fn (CostEntry $c) => $c->workOrder?->status === WorkOrderStatus::Cancelled);

        $actual = $costs->where('kind', CostKind::Actual);
        $estimates = $costs->where('kind', CostKind::Estimate);
        $actualTotal = (int) $actual->sum('total_cents');
        $purchase = $entry->purchase_price_cents;

        return [
            'purchase_cents' => $purchase,
            'actual_net_cents' => (int) $actual->sum('net_cents'),
            'actual_vat_cents' => (int) $actual->sum('vat_cents'),
            'actual_total_cents' => $actualTotal,
            'estimates_total_cents' => (int) $estimates->sum('total_cents'),
            'estimates_count' => $estimates->count(),
            'gross_cost_cents' => ($purchase ?? 0) + $actualTotal,
            'base_price_cents' => $entry->base_price_cents,
            'final_price_cents' => $finalPriceCents,
            'gross_difference_cents' => $finalPriceCents === null ? null : $finalPriceCents - ($purchase ?? 0) - $actualTotal,
        ];
    }

    private function applyAmounts(CostEntry $cost, int $amountCents, VatMode $mode, ?int $rateBp): void
    {
        $calc = VatCalculator::compute($amountCents, $mode, $mode === VatMode::PlusVat ? $rateBp : null);
        $cost->vat_mode = $mode;
        $cost->vat_rate_bp = $calc['vat_rate_bp'];
        $cost->amount_entered_cents = $amountCents;
        $cost->net_cents = $calc['net_cents'];
        $cost->vat_cents = $calc['vat_cents'];
        $cost->total_cents = $calc['total_cents'];
    }
}
