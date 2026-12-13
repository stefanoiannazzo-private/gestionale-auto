<?php

namespace App\Services\Site;

use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Enums\FuelType;
use App\Enums\Gearbox;
use App\Enums\PublicationState;
use App\Enums\VehicleType;
use App\Models\StockEntry;
use App\Models\TenantSetting;
use App\Services\Publishing\Channels\SiteChannel;
use App\Support\Tenancy\TenantCache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stock visibile sul sito: solo cicli pubblicati sul canale «site», non venduti, con scheda
 * pronta (in trattativa solo se il rivenditore lo consente). Unica fonte per home, catalogo,
 * dettaglio, foto e sitemap: ciò che non è qui non è raggiungibile dal pubblico.
 */
class SiteCatalog
{
    public const SORTS = [
        'recenti' => 'Più recenti',
        'prezzo_asc' => 'Prezzo crescente',
        'prezzo_desc' => 'Prezzo decrescente',
        'km_asc' => 'Chilometri crescenti',
        'anno_desc' => 'Anno più recente',
    ];

    public const PER_PAGE = 12;

    public function __construct(private readonly TenantCache $cache) {}

    public function query(): Builder
    {
        $showNegotiating = TenantSetting::current()->show_negotiating_on_site;

        return StockEntry::query()
            ->join('publications as sp', function ($j) {
                $j->on('sp.stock_entry_id', '=', 'stock_entries.id')
                    ->on('sp.tenant_id', '=', 'stock_entries.tenant_id')
                    ->where('sp.channel', 'site')
                    ->where('sp.desired_state', 'published')
                    ->where('sp.state', PublicationState::Published->value);
            })
            ->join('vehicles as v', fn ($j) => $j->on('v.id', '=', 'stock_entries.vehicle_id')->on('v.tenant_id', '=', 'stock_entries.tenant_id'))
            ->where('stock_entries.editorial_status', EditorialStatus::Ready->value)
            ->when($showNegotiating,
                fn ($q) => $q->whereIn('stock_entries.commercial_status', [CommercialStatus::ForSale->value, CommercialStatus::Negotiating->value]),
                fn ($q) => $q->where('stock_entries.commercial_status', CommercialStatus::ForSale->value))
            ->select('stock_entries.*')
            ->selectRaw('sp.first_published_at as site_first_published_at')
            ->selectRaw('coalesce(sp.price_override_cents, stock_entries.base_price_cents) as site_price_cents');
    }

    public function find(int $id): ?StockEntry
    {
        return $this->query()->where('stock_entries.id', $id)->with(['vehicle.make', 'vehicle.model', 'photos'])->first();
    }

    /** @return list<StockEntry> */
    public function latest(int $limit = 8): array
    {
        return $this->query()->with(['vehicle.make', 'vehicle.model', 'photos'])
            ->orderByDesc('sp.first_published_at')->orderByDesc('stock_entries.id')
            ->limit($limit)->get()->all();
    }

    /**
     * Filtri letti dall'URL e validati: valori sconosciuti vengono ignorati (mai errori 500).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string|int>
     */
    public function normalize(array $input): array
    {
        $int = fn ($k, $min, $max) => isset($input[$k]) && is_scalar($input[$k]) && preg_match('/^\d{1,9}$/', (string) $input[$k]) && (int) $input[$k] >= $min && (int) $input[$k] <= $max ? (int) $input[$k] : null;
        $str = fn ($k) => isset($input[$k]) && is_string($input[$k]) && trim($input[$k]) !== '' ? mb_substr(trim($input[$k]), 0, 80) : null;

        $f = array_filter([
            'tipo' => in_array($input['tipo'] ?? null, ['auto', 'moto'], true) ? $input['tipo'] : null,
            'marca' => $str('marca'),
            'modello' => $str('modello'),
            'prezzo_da' => $int('prezzo_da', 0, 10_000_000),
            'prezzo_a' => $int('prezzo_a', 0, 10_000_000),
            'anno_da' => $int('anno_da', 1900, 2100),
            'anno_a' => $int('anno_a', 1900, 2100),
            'km_max' => $int('km_max', 0, 3_000_000),
            'alimentazione' => in_array($input['alimentazione'] ?? null, array_column(FuelType::cases(), 'value'), true) ? $input['alimentazione'] : null,
            'cambio' => in_array($input['cambio'] ?? null, array_column(Gearbox::cases(), 'value'), true) ? $input['cambio'] : null,
            'cc_da' => $int('cc_da', 0, 10000),
            'cc_a' => $int('cc_a', 0, 10000),
            'ordina' => array_key_exists($input['ordina'] ?? '', self::SORTS) && $input['ordina'] !== 'recenti' ? $input['ordina'] : null,
        ], fn ($v) => $v !== null);
        if (! isset($f['marca'])) {
            unset($f['modello']); // il modello dipende dalla marca
        }

        return $f;
    }

    /** @param  array<string, string|int>  $f */
    public function search(array $f, int $page = 1): LengthAwarePaginator
    {
        $q = $this->query()->with(['vehicle.make', 'vehicle.model', 'photos']);
        $this->applyFilters($q, $f);

        match ($f['ordina'] ?? 'recenti') {
            'prezzo_asc' => $q->orderBy('site_price_cents'),
            'prezzo_desc' => $q->orderByDesc('site_price_cents'),
            'km_asc' => $q->orderBy('stock_entries.mileage_km'),
            'anno_desc' => $q->orderByDesc('v.registration_year'),
            default => $q->orderByDesc('sp.first_published_at'),
        };
        $q->orderByDesc('stock_entries.id');

        return $q->paginate(self::PER_PAGE, ['*'], 'pagina', $page);
    }

    /**
     * Valori realmente presenti nello stock pubblicato (per tipo e, per i modelli, per marca).
     *
     * @return array<string, mixed>
     */
    public function facets(?string $type, ?string $make): array
    {
        $key = 'site.facets.'.$this->version().'.'.($type ?? 'all').'.'.md5((string) $make);

        return $this->cache->remember($key, now()->addMinutes(10), function () use ($type, $make) {
            $base = fn () => tap($this->query(), fn ($q) => $type ? $q->where('v.type', $type === 'moto' ? VehicleType::Motorcycle->value : VehicleType::Car->value) : null);

            $makes = $base()->join('vehicle_makes as mk', 'mk.id', '=', 'v.make_id')
                ->reorder()->select([DB::raw('mk.name as name'), DB::raw('count(*) as n')])->groupBy('mk.name')->orderBy('mk.name')
                ->toBase()->get()
                ->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->n])->all();
            $models = $make ? $base()->join('vehicle_makes as mk', 'mk.id', '=', 'v.make_id')->join('vehicle_models as md', 'md.id', '=', 'v.model_id')
                ->where('mk.name', $make)->reorder()->select([DB::raw('md.name as name'), DB::raw('count(*) as n')])->groupBy('md.name')->orderBy('md.name')
                ->toBase()->get()
                ->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->n])->all() : [];
            $fuels = $base()->whereNotNull('v.fuel')->reorder()->select('v.fuel')->distinct()->toBase()->pluck('fuel')->all();
            $gearboxes = $base()->whereNotNull('v.gearbox')->reorder()->select('v.gearbox')->distinct()->toBase()->pluck('gearbox')->all();
            $hasCc = $base()->whereNotNull('v.displacement_cc')->exists();

            return [
                'makes' => $makes,
                'models' => $models,
                'fuels' => array_values(array_map(fn ($v) => ['value' => $v, 'label' => FuelType::from($v)->label()], $fuels)),
                'gearboxes' => array_values(array_map(fn ($v) => ['value' => $v, 'label' => Gearbox::from($v)->label()], $gearboxes)),
                'has_displacement' => $hasCc,
                'types' => [
                    'auto' => $this->query()->where('v.type', VehicleType::Car->value)->count(),
                    'moto' => $this->query()->where('v.type', VehicleType::Motorcycle->value)->count(),
                ],
            ];
        });
    }

    /** Versione della cache del sito: cambia a ogni pubblicazione/ritiro (SiteChannel). */
    public function version(): string
    {
        return (string) $this->cache->get(SiteChannel::CACHE_VERSION_KEY, '0');
    }

    /** @param  array<string, string|int>  $f */
    private function applyFilters(Builder $q, array $f): void
    {
        if (isset($f['tipo'])) {
            $q->where('v.type', $f['tipo'] === 'moto' ? VehicleType::Motorcycle->value : VehicleType::Car->value);
        }
        if (isset($f['marca'])) {
            $q->whereExists(fn ($s) => $s->from('vehicle_makes')->whereColumn('vehicle_makes.id', 'v.make_id')->where('vehicle_makes.name', $f['marca']));
        }
        if (isset($f['modello'])) {
            $q->whereExists(fn ($s) => $s->from('vehicle_models')->whereColumn('vehicle_models.id', 'v.model_id')->where('vehicle_models.name', $f['modello']));
        }
        if (isset($f['prezzo_da'])) {
            $q->whereRaw('coalesce(sp.price_override_cents, stock_entries.base_price_cents) >= ?', [$f['prezzo_da'] * 100]);
        }
        if (isset($f['prezzo_a'])) {
            $q->whereRaw('coalesce(sp.price_override_cents, stock_entries.base_price_cents) <= ?', [$f['prezzo_a'] * 100]);
        }
        isset($f['anno_da']) && $q->where('v.registration_year', '>=', $f['anno_da']);
        isset($f['anno_a']) && $q->where('v.registration_year', '<=', $f['anno_a']);
        isset($f['km_max']) && $q->where('stock_entries.mileage_km', '<=', $f['km_max']);
        isset($f['alimentazione']) && $q->where('v.fuel', $f['alimentazione']);
        isset($f['cambio']) && $q->where('v.gearbox', $f['cambio']);
        isset($f['cc_da']) && $q->where('v.displacement_cc', '>=', $f['cc_da']);
        isset($f['cc_a']) && $q->where('v.displacement_cc', '<=', $f['cc_a']);
    }
}
