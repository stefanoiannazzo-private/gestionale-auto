<?php

namespace App\Services\Reports;

use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Enums\FuelType;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistiche di mercato per il superadmin, su tutti i rivenditori o su uno solo.
 *
 * Le vendite si calcolano con lo stesso ReportService del rivenditore, eseguito nel contesto di
 * ciascun tenant (TenantContext::run): margini e costi coincidono con «Statistiche e bilancio».
 * Ingressi, stock e richieste si leggono con query dirette, sempre con la colonna del rivenditore.
 * Importi in centesimi.
 */
class PlatformStatsService
{
    public function __construct(private readonly ReportService $reports, private readonly TenantContext $context) {}

    /** @return array<string, mixed> */
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?int $tenantId = null, ?string $type = null): array
    {
        $tenants = Tenant::query()->orderBy('name')->when($tenantId, fn ($q) => $q->whereKey($tenantId))->get();

        $sales = $tenants->flatMap(fn (Tenant $t) => $this->context->run($t, fn () => $this->reports->sales($from, $to, $type))
            ->map(fn (array $r) => [...$r, 'tenant_id' => $t->id, 'tenant' => $t->name]))->values();

        $base = $this->reports->statistics($sales, $from, $to);
        $inserted = $this->inserted($from, $to, $tenantId, $type);
        $stock = $this->stock($tenantId, $type);
        $n = $sales->count();

        $months = array_map(fn (array $m) => [...$m, 'inserted' => $inserted->where('month', $m['key'])->count()], $base['months']);

        $withList = $sales->filter(fn ($r) => $r['list_price'] > 0);
        $withYear = $sales->filter(fn ($r) => $r['registration_year'] !== null);
        $withKm = $sales->filter(fn ($r) => $r['mileage_km'] !== null);
        $saleYear = fn (array $r) => (int) substr($r['date'], 0, 4);

        return [
            ...$base,
            'months' => $months,
            'inserted' => $inserted->count(),
            'inserted_cars' => $inserted->where('type', 'car')->count(),
            'inserted_motorcycles' => $inserted->where('type', 'motorcycle')->count(),
            'avg_purchase_inserted' => $this->avg($inserted->pluck('purchase')->filter(fn ($v) => $v !== null)),
            'sell_through' => $inserted->count() > 0 ? round($n / $inserted->count() * 100, 1) : null,
            'avg_purchase' => $n ? intdiv((int) $sales->sum('purchase'), $n) : null,
            'avg_works' => $n ? intdiv((int) $sales->sum('works'), $n) : null,
            'avg_vehicle_costs' => $n ? intdiv((int) $sales->sum('vehicle_costs'), $n) : null,
            'missing_purchase' => $sales->where('missing_purchase', true)->count(),
            'loss_count' => $sales->filter(fn ($r) => $r['net'] < 0)->count(),
            'avg_discount_pct' => $withList->isNotEmpty()
                ? round($withList->avg(fn ($r) => ($r['list_price'] - $r['price']) / $r['list_price'] * 100), 1) : null,
            'avg_km' => $withKm->isNotEmpty() ? (int) round($withKm->avg('mileage_km')) : null,
            'avg_age_years' => $withYear->isNotEmpty() ? round($withYear->avg(fn ($r) => max(0, $saleYear($r) - $r['registration_year'])), 1) : null,
            'stock' => $stock['summary'],
            'inquiries' => $this->inquiries($from, $to, $tenantId),
            'speed' => $this->speed($sales),
            'ages' => $this->ages($withYear, $saleYear),
            'fuels' => $this->fuels($sales),
            'makes' => $this->makes($sales, $stock['rows']),
            'models' => $this->models($sales),
            'tenants' => $this->perTenant($tenants, $sales, $inserted, $stock['rows']),
        ];
    }

    /** Veicoli entrati nel periodo (data d'acquisto, o di inserimento se manca). */
    private function inserted(CarbonImmutable $from, CarbonImmutable $to, ?int $tenantId, ?string $type): Collection
    {
        return $this->entries($tenantId, $type)
            ->whereRaw('COALESCE(se.purchase_date, DATE(se.created_at)) BETWEEN ? AND ?', [$from->toDateString(), $to->toDateString()])
            ->get(['se.tenant_id', 'v.type', 'se.purchase_price_cents', DB::raw("DATE_FORMAT(COALESCE(se.purchase_date, se.created_at), '%Y-%m') as month")])
            ->map(fn ($r) => ['tenant_id' => (int) $r->tenant_id, 'type' => $r->type, 'month' => $r->month, 'purchase' => $r->purchase_price_cents !== null ? (int) $r->purchase_price_cents : null]);
    }

    /** Stock attuale (in vendita o in trattativa, non archiviato). @return array{summary: array<string, mixed>, rows: Collection} */
    private function stock(?int $tenantId, ?string $type): array
    {
        $today = CarbonImmutable::today();
        $rows = $this->entries($tenantId, $type)
            ->leftJoin('vehicle_makes as mk', 'mk.id', '=', 'v.make_id')
            ->whereIn('se.commercial_status', [CommercialStatus::ForSale->value, CommercialStatus::Negotiating->value])
            ->where('se.editorial_status', '!=', EditorialStatus::Archived->value)
            ->get(['se.tenant_id', 'se.base_price_cents', 'mk.name as make', DB::raw('COALESCE(se.purchase_date, DATE(se.created_at)) as since')])
            ->map(fn ($r) => [
                'tenant_id' => (int) $r->tenant_id,
                'make' => $r->make ?? 'Senza marca',
                'price' => $r->base_price_cents !== null ? (int) $r->base_price_cents : null,
                'days' => max(0, (int) CarbonImmutable::parse($r->since)->diffInDays($today)),
            ]);

        return [
            'rows' => $rows,
            'summary' => [
                'count' => $rows->count(),
                'value' => (int) $rows->sum('price'),
                'avg_price' => $this->avg($rows->pluck('price')->filter(fn ($v) => $v !== null)),
                'avg_days' => $rows->isNotEmpty() ? (int) round($rows->avg('days')) : null,
                'over_90' => $rows->where('days', '>', 90)->count(),
            ],
        ];
    }

    private function entries(?int $tenantId, ?string $type): Builder
    {
        return DB::table('stock_entries as se')
            ->join('vehicles as v', fn ($j) => $j->on('v.id', '=', 'se.vehicle_id')->on('v.tenant_id', '=', 'se.tenant_id'))
            ->when($tenantId, fn ($q) => $q->where('se.tenant_id', $tenantId))
            ->when($type, fn ($q) => $q->where('v.type', $type));
    }

    private function inquiries(CarbonImmutable $from, CarbonImmutable $to, ?int $tenantId): int
    {
        return DB::table('inquiries')
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->count();
    }

    /** Quanto ci mettono i veicoli a vendersi. */
    private function speed(Collection $sales): array
    {
        $bands = [[0, 30, 'entro 30 giorni'], [31, 60, '31–60 giorni'], [61, 90, '61–90 giorni'], [91, 180, '91–180 giorni'], [181, null, 'oltre 180 giorni']];
        $days = $sales->pluck('days')->filter(fn ($d) => $d !== null && $d >= 0);

        return array_map(fn ($b) => ['label' => $b[2], 'count' => $days->filter(fn ($d) => $d >= $b[0] && ($b[1] === null || $d <= $b[1]))->count()], $bands);
    }

    /** Età dei veicoli venduti (anni dall'immatricolazione alla vendita). */
    private function ages(Collection $sales, callable $saleYear): array
    {
        $bands = [[0, 3, 'fino a 3 anni'], [4, 7, '4–7 anni'], [8, 12, '8–12 anni'], [13, 20, '13–20 anni'], [21, null, 'oltre 20 anni']];

        return array_map(fn ($b) => [
            'label' => $b[2],
            'count' => $sales->filter(function ($r) use ($b, $saleYear) {
                $age = max(0, $saleYear($r) - $r['registration_year']);

                return $age >= $b[0] && ($b[1] === null || $age <= $b[1]);
            })->count(),
        ], $bands);
    }

    private function fuels(Collection $sales): array
    {
        return $sales->groupBy(fn ($r) => $r['fuel'] ?? '')->map(fn (Collection $rows, string $fuel) => [
            'label' => $fuel === '' ? 'Non indicata' : (FuelType::tryFrom($fuel)?->label() ?? $fuel),
            'count' => $rows->count(),
            'avg_price' => intdiv((int) $rows->sum('income'), max(1, $rows->count())),
        ])->sortByDesc('count')->values()->all();
    }

    private function makes(Collection $sales, Collection $stock): array
    {
        $stockByMake = $stock->countBy('make');

        return $sales->groupBy('make')->map(fn (Collection $rows, string $make) => [
            'make' => $make,
            ...$this->group($rows),
            'in_stock' => (int) ($stockByMake[$make] ?? 0),
        ])->sortByDesc('count')->values()->take(10)->all();
    }

    private function models(Collection $sales): array
    {
        return $sales->groupBy(fn ($r) => trim($r['make'].' '.($r['model'] ?? '')))->map(fn (Collection $rows, string $name) => [
            'name' => $name,
            ...$this->group($rows),
        ])->sortByDesc('count')->values()->take(10)->all();
    }

    private function perTenant(Collection $tenants, Collection $sales, Collection $inserted, Collection $stock): array
    {
        return $tenants->map(function (Tenant $t) use ($sales, $inserted, $stock) {
            $rows = $sales->where('tenant_id', $t->id);
            $own = $stock->where('tenant_id', $t->id);

            return [
                'id' => $t->id,
                'name' => $t->name,
                'inserted' => $inserted->where('tenant_id', $t->id)->count(),
                ...$this->group($rows),
                'income' => (int) $rows->sum('income'),
                'net' => (int) $rows->sum('net'),
                'avg_net' => $rows->isNotEmpty() ? intdiv((int) $rows->sum('net'), $rows->count()) : null,
                'in_stock' => $own->count(),
                'stock_value' => (int) $own->sum('price'),
            ];
        })->values()->all();
    }

    /** Numero, prezzo medio, margine % e giorni medi di un gruppo di vendite. @return array<string, mixed> */
    private function group(Collection $rows): array
    {
        $income = (int) $rows->sum('income');
        $days = $rows->pluck('days')->filter(fn ($d) => $d !== null && $d >= 0);

        return [
            'count' => $rows->count(),
            'avg_price' => $rows->isNotEmpty() ? intdiv($income, $rows->count()) : null,
            'margin_pct' => $income > 0 ? round($rows->sum('net') / $income * 100, 1) : null,
            'avg_days' => $days->isNotEmpty() ? (int) round($days->avg()) : null,
        ];
    }

    private function avg(Collection $values): ?int
    {
        return $values->isNotEmpty() ? (int) round($values->avg()) : null;
    }
}
