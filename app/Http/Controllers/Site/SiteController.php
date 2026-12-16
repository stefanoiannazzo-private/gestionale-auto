<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\StockEntry;
use App\Models\StockPhoto;
use App\Models\TenantSetting;
use App\Services\Agenda\AgendaService;
use App\Services\Site\SiteCatalog;
use App\Services\Site\SiteProfile;
use App\Services\Vehicles\PhotoService;
use App\Support\Presenters\SiteVehiclePresenter;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as BaseResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sito pubblico del rivenditore (Blade, renderizzato dal server per SEO e accessibilità). */
class SiteController extends Controller
{
    public function __construct(private readonly SiteCatalog $catalog, private readonly SiteProfile $profile) {}

    public function home(): View
    {
        $latest = array_map(fn ($e) => SiteVehiclePresenter::card($e), $this->catalog->latest(8));

        return view('site.home', [
            'site' => $this->profile->toArray(),
            'latest' => $latest,
            'facets' => $this->catalog->facets(null, null),
            'meta' => ['title' => null, 'description' => null, 'canonical' => route('root')],
        ]);
    }

    public function catalog(Request $request): View|RedirectResponse
    {
        $filters = $this->catalog->normalize($request->query());
        $page = max(1, min(1000, (int) $request->query('pagina', 1)));
        $results = $this->catalog->search($filters, $page)->withPath(route('site.vehicles.index'))->appends($filters);
        if ($page > 1 && $page > $results->lastPage()) {
            return redirect()->to($results->url(max(1, $results->lastPage())));
        }

        $type = $filters['tipo'] ?? null;
        $heading = match ($type) {
            'auto' => 'Auto usate',
            'moto' => 'Moto usate',
            default => 'Tutti i veicoli',
        };

        return view('site.catalog', [
            'site' => $this->profile->toArray(),
            'results' => $results,
            'cards' => array_map(fn ($e) => SiteVehiclePresenter::card($e), $results->items()),
            'filters' => $filters,
            'facets' => $this->catalog->facets($type, $filters['marca'] ?? null),
            'sorts' => SiteCatalog::SORTS,
            'heading' => $heading,
            'meta' => [
                'title' => $heading,
                'description' => $heading.' disponibili presso '.$this->profile->toArray()['name'].'.',
                // Combinazioni di filtri: non indicizzate, canonical al catalogo (eventualmente per tipo).
                'canonical' => route('site.vehicles.index', array_filter(['tipo' => $type])),
                'noindex' => count(array_diff_key($filters, ['tipo' => 1])) > 0 || $page > 1,
            ],
        ]);
    }

    public function vehicle(string $vehicle): View|RedirectResponse|Response
    {
        abort_unless(preg_match('/^(\d{1,12})(?:-[a-z0-9-]*)?$/', $vehicle, $m) === 1, 404);
        $entry = $this->catalog->find((int) $m[1]);

        if ($entry === null) {
            // Esisteva ma non è più consultabile (venduto, ritirato): 410, non indicizzato.
            abort_unless(StockEntry::query()->whereKey((int) $m[1])->exists(), 404);

            return response()->view('site.gone', ['site' => $this->profile->toArray(), 'meta' => ['title' => 'Veicolo non più disponibile', 'noindex' => true]], 410)
                ->header('X-Robots-Tag', 'noindex');
        }
        $canonical = SiteVehiclePresenter::url($entry);
        if ($vehicle !== $entry->id.'-'.Str::slug($entry->displayTitle())) {
            return redirect()->to($canonical, 301);
        }
        $data = SiteVehiclePresenter::detail($entry);
        $site = $this->profile->toArray();

        return view('site.vehicle', [
            'site' => $site,
            'v' => $data,
            'submissionKey' => (string) Str::uuid(),
            'appointmentKey' => (string) Str::uuid(),
            'startedAt' => encrypt(now()->timestamp),
            'booking' => app(AgendaService::class)->bookingOpen(),
            'slots' => app(AgendaService::class)->freeSlots(),
            'meta' => [
                'title' => $data['title'].' — '.$data['price'],
                'description' => Str::limit(implode('. ', array_filter([implode(' · ', array_filter([$data['year'], $data['mileage'], $data['fuel'], $data['gearbox']])), trim(strip_tags((string) $data['description']))])), 155),
                'canonical' => $canonical,
                'image' => $data['photos'][0]['large'] ?? null,
                'jsonld' => $this->jsonLd($data, $site),
            ],
        ]);
    }

    public function page(string $page): View
    {
        $site = $this->profile->toArray();
        $titles = ['chi-siamo' => 'Chi siamo', 'contatti' => 'Contatti', 'privacy' => 'Informativa privacy', 'cookie' => 'Cookie'];

        return view('site.page', [
            'site' => $site,
            'page' => $page,
            'heading' => $titles[$page],
            'submissionKey' => (string) Str::uuid(),
            'startedAt' => encrypt(now()->timestamp),
            'meta' => [
                'title' => $titles[$page],
                'canonical' => route('site.page.'.$page),
                // Testi legali non ancora forniti: pagina non indicizzata.
                'noindex' => ($page === 'privacy' && ! $site['has_privacy']) || ($page === 'cookie' && ! $site['has_cookie']),
            ],
        ]);
    }

    public function photo(int $photo, string $variant, PhotoService $photos, TenantStorage $storage): StreamedResponse
    {
        $p = StockPhoto::query()->find($photo);
        // Solo foto di veicoli consultabili sul sito: un veicolo venduto o ritirato non espone più le immagini.
        abort_if($p === null || $this->catalog->query()->where('stock_entries.id', $p->stock_entry_id)->doesntExist(), 404);
        $path = $photos->variantPath($p, $variant);
        abort_if($path === null, 404);

        return $storage->disk()->response($path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function logo(TenantStorage $storage): StreamedResponse
    {
        $path = TenantSetting::current()->logo_path;
        abort_unless($path && $storage->owns($path) && $storage->disk()->exists($path), 404);

        return $storage->disk()->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sitemap(): Response
    {
        $entries = $this->catalog->query()->orderByDesc('sp.first_published_at')->with(['vehicle.make', 'vehicle.model'])->limit(5000)->get();
        $site = $this->profile->toArray();
        $urls = [
            ['loc' => route('root'), 'lastmod' => null],
            ['loc' => route('site.vehicles.index'), 'lastmod' => null],
            ['loc' => route('site.page.chi-siamo'), 'lastmod' => null],
            ['loc' => route('site.page.contatti'), 'lastmod' => null],
        ];
        if ($site['has_privacy']) {
            $urls[] = ['loc' => route('site.page.privacy'), 'lastmod' => null];
        }
        foreach ($entries as $e) {
            $urls[] = ['loc' => SiteVehiclePresenter::url($e), 'lastmod' => $e->updated_at?->toAtomString()];
        }

        return response()->view('site.sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): BaseResponse
    {
        $gestionale = '/'.trim(config('platform.gestionale_path'), '/').'/';
        $body = "User-agent: *\nDisallow: {$gestionale}\nDisallow: /richieste\nDisallow: /veicoli?*\nAllow: /veicoli?tipo=\n\nSitemap: ".route('site.sitemap')."\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Dati strutturati coerenti con i soli dati pubblicati. @return array<string, mixed> */
    private function jsonLd(array $v, array $site): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => $v['type'] === 'Moto' ? 'Motorcycle' : 'Car',
            'name' => $v['title'],
            'brand' => isset($v['specs']['Marca']) ? ['@type' => 'Brand', 'name' => $v['specs']['Marca']] : null,
            'model' => $v['specs']['Modello'] ?? null,
            'vehicleModelDate' => $v['year'] ? (string) $v['year'] : null,
            'fuelType' => $v['fuel'],
            'mileageFromOdometer' => isset($v['mileage']) ? ['@type' => 'QuantitativeValue', 'value' => (int) preg_replace('/\D/', '', $v['mileage']), 'unitCode' => 'KMT'] : null,
            'image' => array_column($v['photos'], 'large') ?: null,
            'description' => $v['description'] ? Str::limit(strip_tags($v['description']), 500) : null,
            'offers' => [
                '@type' => 'Offer',
                'price' => number_format($v['price_cents'] / 100, 2, '.', ''),
                'priceCurrency' => 'EUR',
                'availability' => 'https://schema.org/InStock',
                'itemCondition' => 'https://schema.org/UsedCondition',
                'seller' => ['@type' => 'AutoDealer', 'name' => $site['name']],
            ],
        ], fn ($x) => $x !== null);
    }
}
