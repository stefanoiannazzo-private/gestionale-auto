<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\CarBody;
use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Enums\FuelType;
use App\Enums\Gearbox;
use App\Enums\MotorcycleCategory;
use App\Enums\Permission;
use App\Enums\VehicleType;
use App\Http\Controllers\Controller;
use App\Models\CostEntry;
use App\Models\Document;
use App\Models\Sale;
use App\Models\StockEntry;
use App\Models\StockPhoto;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Costs\CostService;
use App\Services\Publishing\ChannelRegistry;
use App\Services\Site\SiteCatalog;
use App\Services\Vehicles\MakeCatalog;
use App\Services\Vehicles\Publishability;
use App\Services\Vehicles\VehicleException;
use App\Services\Vehicles\VehicleService;
use App\Support\Money;
use App\Support\Presenters\CostPresenter;
use App\Support\Presenters\PublicationPresenter;
use App\Support\Presenters\SalePresenter;
use App\Support\Presenters\SiteVehiclePresenter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Veicoli (permesso vehicles.manage). Ogni riga dell'elenco è un ciclo di stock; la scheda
 * mostra veicolo fisico + ciclo. Prezzo e documenti d'acquisto richiedono economics.view.
 */
class VehicleController extends Controller
{
    public function __construct(
        private readonly VehicleService $vehicles,
        private readonly Publishability $publishability,
        private readonly MakeCatalog $catalog,
        private readonly CostService $costs,
    ) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $type = $request->query('tipo');
        $commercial = $request->query('stato');
        $editorial = $request->query('scheda');

        $entries = StockEntry::query()
            ->with(['vehicle.make', 'vehicle.model', 'cover', 'photos'])
            ->when(
                $editorial === EditorialStatus::Archived->value,
                fn ($b) => $b->where('editorial_status', EditorialStatus::Archived->value),
                fn ($b) => $b->where('editorial_status', '<>', EditorialStatus::Archived->value)
                    ->when(in_array($editorial, ['draft', 'ready'], true), fn ($b) => $b->where('editorial_status', $editorial))
            )
            ->when(in_array($type, array_column(VehicleType::cases(), 'value'), true), fn ($b) => $b->whereHas('vehicle', fn ($v) => $v->where('type', $type)))
            ->when(in_array($commercial, array_column(CommercialStatus::cases(), 'value'), true), fn ($b) => $b->where('commercial_status', $commercial))
            ->when($q !== '', fn ($b) => $b->search($q))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (StockEntry $e) => [
                'id' => $e->id,
                'title' => $e->displayTitle(),
                'has_title' => filled($e->title),
                'type_label' => $e->vehicle->type->label(),
                'plate' => $e->vehicle->plate,
                'year' => $e->vehicle->registration_year,
                'mileage_km' => $e->mileage_km,
                'price' => Money::format($e->base_price_cents),
                'commercial_status' => $e->commercial_status->value,
                'commercial_label' => $e->commercial_status->label(),
                'editorial_status' => $e->editorial_status->value,
                'editorial_label' => $e->editorial_status->label(),
                'missing_count' => count($this->publishability->missing($e)['required']),
                'thumb' => $e->cover ? $this->photoUrl($e, $e->cover, 'thumb') : null,
            ]);

        return Inertia::render('Gestionale/Vehicles/Index', [
            'vehicles' => $entries,
            'filters' => ['q' => $q, 'tipo' => $type, 'stato' => $commercial, 'scheda' => $editorial],
            'options' => [
                'types' => VehicleType::options(),
                'commercial' => CommercialStatus::options(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Gestionale/Vehicles/Form', [
            'vehicle' => null,
            ...$this->formOptions($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $data = $this->validated($request, null);
        $result = $this->vehicles->save(null, $data, $user, $this->canEconomics($user));

        // Creazione al volo dal pannello laterale (es. nuova pratica): scheda minima in bozza.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $entry = $result['entry']->load(['vehicle.make', 'vehicle.model']);

            return response()->json(['value' => (string) $entry->id, 'label' => $entry->optionLabel(), 'base_price' => Money::format($entry->base_price_cents)], 201);
        }

        return redirect()->route('gestionale.vehicles.show', $result['entry'])
            ->with('status', 'Veicolo registrato in bozza. Completa i dati e le foto, poi segnalo come pronto.');
    }

    public function show(Request $request, StockEntry $stockEntry): Response
    {
        $user = $request->user();
        $economics = $this->canEconomics($user);
        $e = $stockEntry->load(['vehicle.make', 'vehicle.model', 'photos', 'documents.uploader', 'vehicle.stockEntries', 'confirmedSale.customer', 'conditionReport']);
        $v = $e->vehicle;

        return Inertia::render('Gestionale/Vehicles/Show', [
            'vehicle' => [
                ...$this->detail($e),
                'type_label' => $v->type->label(),
                'fuel_label' => $v->fuel?->label(),
                'gearbox_label' => $v->gearbox?->label(),
                'body_label' => $v->bodyLabel(),
                'power_cv' => $v->powerCv(),
                'base_price' => Money::format($e->base_price_cents),
                'purchase_price' => $economics ? Money::format($e->purchase_price_cents) : null,
                'commercial_status' => $e->commercial_status->value,
                'commercial_label' => $e->commercial_status->label(),
                'editorial_status' => $e->editorial_status->value,
                'editorial_label' => $e->editorial_status->label(),
                'is_open' => $e->isOpen(),
                'sold' => $e->confirmedSale ? [
                    'sale_id' => $e->confirmedSale->id,
                    'date' => $e->confirmedSale->sale_date?->toDateString(),
                    'price' => $user->hasPermission(Permission::SalesManage) || $economics ? Money::format($e->confirmedSale->final_price_cents) : null,
                    'customer' => $e->confirmedSale->customerName(),
                ] : null,
                'created_at' => $e->created_at?->toIso8601String(),
            ],
            'missing' => $this->publishability->missing($e),
            // Link pubblico solo se il veicolo è davvero consultabile sul sito.
            'publicLink' => app(SiteCatalog::class)->find($e->id) ? SiteVehiclePresenter::url($e) : null,
            'photos' => $e->photos->map(fn (StockPhoto $p) => [
                'id' => $p->id,
                'is_cover' => $p->is_cover,
                'thumb' => $this->photoUrl($e, $p, 'thumb'),
                'medium' => $this->photoUrl($e, $p, 'medium'),
                'large' => $this->photoUrl($e, $p, 'large'),
                'width' => $p->width,
                'height' => $p->height,
                'original_name' => $p->original_name,
            ])->values(),
            'documents' => $economics ? $e->documents->map(fn (Document $d) => [
                'id' => $d->id,
                'managed' => $d->category->isManaged(),
                'category_label' => $d->category->label(),
                'description' => $d->description,
                'original_name' => $d->original_name,
                'size' => $d->size,
                'uploaded_by' => $d->uploader?->name,
                'created_at' => $d->created_at?->toIso8601String(),
                'url' => route('gestionale.vehicles.documents.show', [$e, $d], false),
            ])->values() : null,
            'cycles' => $v->stockEntries->sortByDesc('id')->values()->map(fn (StockEntry $c) => [
                'id' => $c->id,
                'current' => $c->id === $e->id,
                'commercial_label' => $c->commercial_status->label(),
                'purchase_date' => $economics ? $c->purchase_date?->toDateString() : null,
                'created_at' => $c->created_at?->toIso8601String(),
            ]),
            'canEconomics' => $economics,
            'canCosts' => $user->hasPermission(Permission::CostsManage),
            'works' => $user->hasPermission(Permission::CostsManage)
                ? $e->workOrders()->with(['supplier', 'cost'])->get()->map(fn (WorkOrder $w) => CostPresenter::workOrder($w))->values()
                : [],
            'costs' => $user->hasPermission(Permission::CostsManage)
                ? $e->costs()->with(['supplier', 'workOrder'])->get()->map(fn (CostEntry $c) => CostPresenter::cost($c))->values()
                : [],
            // Riepilogo economico: solo con economics.view (contiene il prezzo d'acquisto).
            'summary' => $economics ? $this->formatSummary($this->costs->summary($e, $e->confirmedSale?->final_price_cents)) : null,
            // Vendita: data, prezzo e cliente letti dalla pratica (nessuna copia sul veicolo).
            'sales' => $user->hasPermission(Permission::SalesManage)
                ? $e->sales()->with(['documents', 'contract'])->get()->map(fn (Sale $s) => SalePresenter::history($s, true, true))->values()
                : [],
            'canSales' => $user->hasPermission(Permission::SalesManage),
            'conditionReport' => [
                'saved_at' => $e->conditionReport?->updated_at?->toIso8601String(),
                'edit_url' => route('gestionale.vehicles.condition.edit', $e, false),
                'pdf_url' => $e->conditionReport ? route('gestionale.vehicles.condition.pdf', $e, false) : null,
            ],
            'channels' => PublicationPresenter::channelsFor($e, app(ChannelRegistry::class)),
            'canPublish' => $user->hasPermission(Permission::PublicationsManage),
            'canNewCycle' => ! $v->stockEntries->contains(fn (StockEntry $c) => $c->isOpen()),
            'limits' => $this->limits(),
            'commercialOptions' => array_values(array_filter(CommercialStatus::options(), fn ($o) => $o['value'] !== 'sold')),
        ]);
    }

    public function edit(Request $request, StockEntry $stockEntry): Response
    {
        $stockEntry->load(['vehicle.make', 'vehicle.model']);

        return Inertia::render('Gestionale/Vehicles/Form', [
            'vehicle' => $this->detail($stockEntry, forForm: true),
            ...$this->formOptions($request->user()),
        ]);
    }

    public function update(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $user = $request->user();
        $stockEntry->load('vehicle');
        $data = $this->validated($request, $stockEntry);
        $result = $this->vehicles->save($stockEntry, $data, $user, $this->canEconomics($user));

        $redirect = redirect()->route('gestionale.vehicles.show', $stockEntry);

        return $result['demoted']
            ? $redirect->with('error', 'Modifiche salvate. La scheda è tornata in bozza perché ora mancano dati obbligatori per la pubblicazione.')
            : $redirect->with('status', 'Veicolo aggiornato.');
    }

    public function updateStatus(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in([CommercialStatus::ForSale->value, CommercialStatus::Negotiating->value])]]);

        return $this->attempt(fn () => $this->vehicles->setCommercialStatus($stockEntry, CommercialStatus::from($data['status'])), 'Stato commerciale aggiornato.');
    }

    public function markReady(StockEntry $stockEntry): RedirectResponse
    {
        return $this->attempt(fn () => $this->vehicles->markReady($stockEntry), 'Scheda pronta: potrà essere pubblicata quando saranno attivi i canali (Fase 8).');
    }

    public function markDraft(StockEntry $stockEntry): RedirectResponse
    {
        return $this->attempt(fn () => $this->vehicles->markDraft($stockEntry), 'Scheda riportata in bozza.');
    }

    public function archive(StockEntry $stockEntry): RedirectResponse
    {
        return $this->attempt(fn () => $this->vehicles->archive($stockEntry), 'Scheda archiviata: non compare più nell\'elenco, ma dati, foto e documenti restano.');
    }

    public function restore(StockEntry $stockEntry): RedirectResponse
    {
        return $this->attempt(fn () => $this->vehicles->restore($stockEntry), 'Scheda ripristinata in bozza.');
    }

    public function newCycle(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        try {
            $entry = $this->vehicles->newCycle($stockEntry->vehicle, $request->user());
        } catch (VehicleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('gestionale.vehicles.edit', $entry)->with('status', 'Nuovo ingresso in stock creato: inserisci i dati del nuovo acquisto.');
    }

    private function attempt(Closure $action, string $ok): RedirectResponse
    {
        try {
            $action();
        } catch (VehicleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $ok);
    }

    /** @param  array<string, ?int>  $s @return array<string, mixed> */
    private function formatSummary(array $s): array
    {
        return [
            'purchase' => Money::format($s['purchase_cents']),
            'actual_net' => Money::format($s['actual_net_cents']),
            'actual_vat' => Money::format($s['actual_vat_cents']),
            'actual_total' => Money::format($s['actual_total_cents']),
            'estimates_total' => Money::format($s['estimates_total_cents']),
            'estimates_count' => $s['estimates_count'],
            'gross_cost' => Money::format($s['gross_cost_cents']),
            'base_price' => Money::format($s['base_price_cents']),
            'final_price' => Money::format($s['final_price_cents']),
            'gross_difference' => $s['gross_difference_cents'] === null ? null
                : ($s['gross_difference_cents'] < 0 ? '− '.Money::format(-$s['gross_difference_cents']) : Money::format($s['gross_difference_cents'])),
        ];
    }

    private function canEconomics(User $user): bool
    {
        return $user->hasPermission(Permission::EconomicsView);
    }

    private function photoUrl(StockEntry $e, StockPhoto $p, string $variant): string
    {
        return route('gestionale.vehicles.photos.show', [$e, $p, $variant], false).'?v='.substr($p->sha256, 0, 8);
    }

    /** @return array<string, mixed> */
    private function detail(StockEntry $e, bool $forForm = false): array
    {
        $v = $e->vehicle;
        $economics = $this->canEconomics(request()->user());

        return [
            'id' => $e->id,
            'vehicle_id' => $v->id,
            'title' => $forForm ? $e->title : $e->displayTitle(),
            'type' => $v->type->value,
            'make' => $v->make?->name,
            'model' => $v->model?->name,
            'version' => $v->version,
            'plate' => $v->plate,
            'vin' => $v->vin,
            'color' => $v->color,
            'fuel' => $v->fuel?->value,
            'displacement_cc' => $v->displacement_cc,
            'registration_year' => $v->registration_year,
            'registration_month' => $v->registration_month,
            'gearbox' => $v->gearbox?->value,
            'power_kw' => $v->power_kw,
            'body_type' => $v->body_type,
            'doors' => $v->doors,
            'seats' => $v->seats,
            'emission_class' => $v->emission_class,
            'features' => $forForm ? implode("\n", $v->features ?? []) : ($v->features ?? []),
            'mileage_km' => $e->mileage_km,
            'public_description' => $e->public_description,
            'base_price' => Money::toInput($e->base_price_cents),
            'internal_notes' => $e->internal_notes,
            'purchase_date' => $economics ? $e->purchase_date?->toDateString() : null,
            'purchase_price' => $economics ? Money::toInput($e->purchase_price_cents) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function formOptions(User $user): array
    {
        return [
            'catalog' => $this->catalog->forForm(),
            'options' => [
                'types' => VehicleType::options(),
                'fuels' => FuelType::options(),
                'gearboxes' => Gearbox::options(),
                'carBodies' => CarBody::options(),
                'motoCategories' => MotorcycleCategory::options(),
                'emissionClasses' => config('vehicles.emission_classes'),
            ],
            'canEconomics' => $this->canEconomics($user),
        ];
    }

    /** @return array<string, mixed> */
    private function limits(): array
    {
        return [
            'photo_max_mb' => round(config('vehicles.photos.max_kb') / 1024, 1),
            'photo_max_count' => config('vehicles.photos.max_per_vehicle'),
            'photo_formats' => 'JPEG, PNG, WebP',
            'photo_min_side' => config('vehicles.photos.min_side_px'),
            'document_max_mb' => round(config('vehicles.documents.max_kb') / 1024, 1),
            'document_formats' => 'PDF, JPEG, PNG',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?StockEntry $entry): array
    {
        $type = $request->input('type');
        $bodyOptions = $type === VehicleType::Motorcycle->value
            ? array_column(MotorcycleCategory::cases(), 'value')
            : array_column(CarBody::cases(), 'value');
        $identifier = ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 .\-\/]+$/'];
        $money = function (string $attribute, mixed $value, Closure $fail) {
            if ($value !== null && $value !== '' && ! Money::isValid((string) $value)) {
                $fail('Importo non valido: usa per esempio 12.500 oppure 12500,50.');
            }
        };

        $data = $request->validate([
            'type' => ['required', Rule::enum(VehicleType::class)],
            'make' => ['required', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'version' => ['nullable', 'string', 'max:120'],
            'plate' => [...$identifier, 'max:20'],
            'vin' => $identifier,
            'color' => ['nullable', 'string', 'max:60'],
            'fuel' => ['nullable', Rule::enum(FuelType::class)],
            'displacement_cc' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'registration_year' => ['nullable', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'registration_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'gearbox' => ['nullable', Rule::enum(Gearbox::class)],
            'power_kw' => ['nullable', 'integer', 'min:1', 'max:2000'],
            'body_type' => ['nullable', Rule::in($bodyOptions)],
            'doors' => ['nullable', 'integer', 'min:1', 'max:9'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:99'],
            'emission_class' => ['nullable', Rule::in(config('vehicles.emission_classes'))],
            'features' => ['nullable', 'string', 'max:5000'],
            'mileage_km' => ['nullable', 'integer', 'min:0', 'max:3000000'],
            'title' => ['nullable', 'string', 'max:160'],
            'public_description' => ['nullable', 'string', 'max:10000'],
            'base_price' => ['nullable', 'string', 'max:20', $money],
            'internal_notes' => ['nullable', 'string', 'max:10000'],
            'purchase_date' => ['nullable', 'date', 'before_or_equal:today'],
            'purchase_price' => ['nullable', 'string', 'max:20', $money],
            'confirm_duplicates' => ['boolean'],
        ], [
            'plate.regex' => 'La targa può contenere solo lettere, cifre, spazi e trattini.',
            'vin.regex' => 'Il telaio può contenere solo lettere, cifre, spazi e trattini.',
            'purchase_date.before_or_equal' => 'La data di acquisto non può essere futura.',
        ], [
            'make' => 'marca', 'model' => 'modello', 'plate' => 'targa', 'vin' => 'telaio',
            'registration_year' => 'anno di immatricolazione', 'mileage_km' => 'chilometri',
            'displacement_cc' => 'cilindrata', 'power_kw' => 'potenza',
        ]);

        $vehicleId = $entry?->vehicle_id;

        // F4.5: il telaio identifica il veicolo → doppione bloccante, con collegamento alla scheda esistente.
        if ($existing = $this->vehicles->vehicleWithVin($data['vin'] ?? null, $vehicleId)) {
            $existingEntry = $existing->stockEntries()->latest('id')->first();
            throw ValidationException::withMessages([
                'vin' => 'Questo telaio è già registrato su un altro veicolo.',
                'vin_conflict' => (string) ($existingEntry?->id ?? ''),
            ]);
        }
        // La targa invece è solo un avviso con conferma esplicita.
        if (! $request->boolean('confirm_duplicates')) {
            $duplicates = $this->vehicles->possibleDuplicates($data['plate'] ?? null, $vehicleId);
            if ($duplicates !== []) {
                throw ValidationException::withMessages(['duplicates' => json_encode($duplicates)]);
            }
        }

        $data['base_price_cents'] = Money::parse($data['base_price'] ?? null);
        $data['purchase_price_cents'] = Money::parse($data['purchase_price'] ?? null);
        $data['features'] = collect(preg_split('/\R/', (string) ($data['features'] ?? '')))
            ->map(fn ($l) => trim($l))->filter()->unique()->take(100)->values()->all() ?: null;
        $data['plate'] = isset($data['plate']) ? strtoupper(trim($data['plate'])) : null;
        $data['vin'] = isset($data['vin']) ? strtoupper(trim($data['vin'])) : null;
        unset($data['base_price'], $data['purchase_price'], $data['confirm_duplicates']);

        return $data;
    }
}
