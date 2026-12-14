<?php

namespace App\Services\Reports;

use App\Enums\SaleStatus;
use App\Models\BusinessCost;
use App\Models\Sale;
use App\Services\Costs\CostService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiche di vendita e bilancio. Fonte unica: vendite confermate (data di vendita),
 * costi del veicolo dal riepilogo economico del ciclo (acquisto + costi effettivi, D-007)
 * e costi aziendali. Importi in centesimi.
 */
class ReportService
{
    public function __construct(private readonly CostService $costs) {}

    /**
     * Vendite confermate nel periodo con incasso, costi del veicolo e netto.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function sales(CarbonImmutable $from, CarbonImmutable $to, ?string $type = null, ?int $minCents = null, ?int $maxCents = null): Collection
    {
        return Sale::query()
            ->with(['customer', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])
            ->where('status', SaleStatus::Confirmed->value)
            ->whereBetween('sale_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('sale_date')->orderBy('id')
            ->get()
            ->map(function (Sale $s) {
                $entry = $s->stockEntry;
                $summary = $this->costs->summary($entry, $s->final_price_cents);
                $income = $s->listingTotalCents();
                $purchase = (int) ($summary['purchase_cents'] ?? 0);
                $works = (int) $summary['actual_total_cents'];
                $start = $entry->purchase_date ?? $entry->created_at;

                return [
                    'id' => $s->id,
                    'date' => $s->sale_date->toDateString(),
                    'month' => $s->sale_date->format('Y-m'),
                    'type' => $entry->vehicle->type->value,
                    'make' => $entry->vehicle->make?->name ?? 'Senza marca',
                    'model' => $entry->vehicle->model?->name,
                    'fuel' => $entry->vehicle->fuel?->value,
                    'registration_year' => $entry->vehicle->registration_year,
                    'mileage_km' => $entry->mileage_km,
                    'list_price' => $entry->base_price_cents !== null ? (int) $entry->base_price_cents : null,
                    'customer' => ['id' => $s->customer_id, 'name' => $s->customerName()],
                    'vehicle' => ['id' => $s->stock_entry_id, 'title' => $s->vehicleTitle(), 'plate' => $s->snapshot['vehicle']['plate'] ?? $entry->vehicle->plate],
                    'price' => (int) $s->final_price_cents,
                    'income' => $income,
                    'purchase' => $purchase,
                    'works' => $works,
                    'vehicle_costs' => $purchase + $works,
                    'missing_purchase' => $summary['purchase_cents'] === null,
                    'net' => $income - $purchase - $works,
                    'days' => $start ? (int) CarbonImmutable::parse($start)->startOfDay()->diffInDays($s->sale_date, false) : null,
                ];
            })
            ->filter(fn (array $r) => ($type === null || $r['type'] === $type)
                && ($minCents === null || $r['income'] >= $minCents)
                && ($maxCents === null || $r['income'] <= $maxCents))
            ->values();
    }

    /** @return array<string, mixed> */
    public function statistics(Collection $sales, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $n = $sales->count();
        $income = (int) $sales->sum('income');
        $net = (int) $sales->sum('net');
        $days = $sales->pluck('days')->filter(fn ($d) => $d !== null && $d >= 0);

        $months = [];
        foreach ($this->months($from, $to) as $key => $label) {
            $rows = $sales->where('month', $key);
            $months[] = [
                'key' => $key,
                'label' => $label,
                'count' => $rows->count(),
                'income' => (int) $rows->sum('income'),
                'vehicle_costs' => (int) $rows->sum('vehicle_costs'),
                'net' => (int) $rows->sum('net'),
            ];
        }

        $bands = [[0, 500000, 'fino a 5.000'], [500000, 1000000, '5–10.000'], [1000000, 1500000, '10–15.000'], [1500000, 2000000, '15–20.000'], [2000000, 3000000, '20–30.000'], [3000000, null, 'oltre 30.000']];
        $byBand = array_map(fn ($b) => [
            'label' => $b[2],
            'count' => $sales->filter(fn ($r) => $r['income'] >= $b[0] && ($b[1] === null || $r['income'] < $b[1]))->count(),
        ], $bands);

        $byMake = $sales->groupBy('make')->map(fn (Collection $rows, string $make) => [
            'make' => $make,
            'count' => $rows->count(),
            'avg_price' => intdiv((int) $rows->sum('income'), max(1, $rows->count())),
            'margin_pct' => $rows->sum('income') > 0 ? round($rows->sum('net') / $rows->sum('income') * 100, 1) : null,
        ])->sortByDesc('count')->values()->take(8)->all();

        return [
            'count' => $n,
            'count_cars' => $sales->where('type', 'car')->count(),
            'count_motorcycles' => $sales->where('type', 'motorcycle')->count(),
            'income' => $income,
            'avg_price' => $n ? intdiv($income, $n) : null,
            'min_price' => $n ? (int) $sales->min('income') : null,
            'max_price' => $n ? (int) $sales->max('income') : null,
            'net' => $net,
            'avg_net' => $n ? intdiv($net, $n) : null,
            'margin_pct' => $income > 0 ? round($net / $income * 100, 1) : null,
            'avg_days' => $days->isNotEmpty() ? (int) round($days->avg()) : null,
            // Torta: come si divide in media il prezzo incassato.
            'split' => $n ? [
                'purchase' => intdiv((int) $sales->sum('purchase'), $n),
                'works' => intdiv((int) $sales->sum('works'), $n),
                'margin' => intdiv($net, $n),
            ] : null,
            'months' => $months,
            'bands' => $byBand,
            'makes' => $byMake,
        ];
    }

    /** @return array<string, mixed> */
    public function balance(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = $this->sales($from, $to);
        $costs = BusinessCost::query()->orderByDesc('id')->get();
        $months = [];
        foreach ($this->months($from, $to) as $key => $label) {
            $months[$key] = ['key' => $key, 'label' => $label, 'income' => (int) $sales->where('month', $key)->sum('net'), 'costs' => 0];
        }
        $deductible = 0;
        $costsTotal = 0;
        foreach ($costs as $c) {
            foreach ($c->monthlyShares($from, $to) as $key => $share) {
                if (isset($months[$key])) {
                    $months[$key]['costs'] += $share['total'];
                    $costsTotal += $share['total'];
                    $deductible += $c->deductibleCents($share['net']);
                }
            }
        }
        $income = (int) $sales->sum('net');

        return [
            'income' => $income,
            'costs' => $costsTotal,
            'result' => $income - $costsTotal,
            'deductible' => $deductible,
            'months' => array_values($months),
            'sales' => $sales->sortByDesc('date')->values()->all(),
            'cost_list' => $costs,
        ];
    }

    /** @return array<string, string> "AAAA-MM" → "Gen 2026" */
    public function months(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $names = ['Gen', 'Feb', 'Mar', 'Apr', 'Mag', 'Giu', 'Lug', 'Ago', 'Set', 'Ott', 'Nov', 'Dic'];
        $out = [];
        $multiYear = $from->year !== $to->year;
        for ($m = $from->startOfMonth(); $m->lte($to); $m = $m->addMonth()) {
            $out[$m->format('Y-m')] = $names[$m->month - 1].($multiYear ? ' '.$m->format('y') : '');
            if (count($out) >= 36) {
                break;
            }
        }

        return $out;
    }
}
