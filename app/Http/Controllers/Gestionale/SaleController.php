<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Enums\Permission;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Sale;
use App\Models\SaleRevision;
use App\Models\StockEntry;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Costs\CostService;
use App\Services\Sales\SaleException;
use App\Services\Sales\SaleService;
use App\Services\Vehicles\DocumentService;
use App\Services\Vehicles\MakeCatalog;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pratiche di vendita (permesso sales.manage). Rettifiche e annullamenti di vendite
 * confermate richiedono sales.correct (solo amministratori).
 */
class SaleController extends Controller
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly DocumentService $documents,
        private readonly CostService $costs,
        private readonly TenantContext $context,
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $status = $request->query('stato');
        $q = trim((string) $request->query('q', ''));

        $sales = Sale::query()
            ->with(['customer', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])
            ->withCount('documents')
            ->when(in_array($status, array_column(SaleStatus::cases(), 'value'), true), fn ($b) => $b->where('status', $status))
            ->when($q !== '', function ($b) use ($q) {
                $b->where(fn ($w) => $w->whereHas('customer', fn ($c) => $c->search($q))->orWhereHas('stockEntry', fn ($e) => $e->search($q)));
            })
            ->orderByRaw("FIELD(status, 'draft', 'confirmed', 'cancelled')")
            ->orderByDesc('sale_date')->orderByDesc('id')
            ->paginate(25)->withQueryString()
            ->through(fn (Sale $s) => $this->row($s));

        return Inertia::render('Gestionale/Sales/Index', [
            'sales' => $sales,
            'filters' => ['stato' => $status, 'q' => $q],
            'statusOptions' => SaleStatus::options(),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, [
            'stock_entry_id' => $request->integer('veicolo') ?: null,
            'customer_id' => $request->integer('cliente') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $sale = $this->sales->saveDraft(null, $this->validated($request), $request->user());
        } catch (SaleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('gestionale.sales.show', $sale)->with('status', 'Pratica creata in bozza. Carica gli allegati e conferma la vendita quando è definita.');
    }

    public function show(Request $request, Sale $sale): Response
    {
        $user = $request->user();
        $sale->load(['customer.addresses', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model', 'stockEntry.conditionReport', 'documents.uploader', 'revisions.user', 'confirmer', 'contract.generator']);
        $economics = $user->hasPermission(Permission::EconomicsView);
        $summary = null;
        if ($economics && $sale->status === SaleStatus::Confirmed) {
            $s = $this->costs->summary($sale->stockEntry, $sale->final_price_cents);
            $summary = [
                'purchase' => Money::format($s['purchase_cents']),
                'actual_total' => Money::format($s['actual_total_cents']),
                'final_price' => Money::format($s['final_price_cents']),
                'gross_difference' => $this->signed($s['gross_difference_cents']),
                'estimates_count' => $s['estimates_count'],
            ];
        }

        return Inertia::render('Gestionale/Sales/Show', [
            'sale' => [
                ...$this->row($sale),
                'notes' => $sale->notes,
                'version' => $sale->version,
                'snapshot' => $sale->snapshot,
                'confirmed_at' => $sale->confirmed_at?->toIso8601String(),
                'confirmed_by' => $sale->confirmer?->name,
                'cancelled_at' => $sale->cancelled_at?->toIso8601String(),
                'cancellation_reason' => $sale->cancellation_reason,
                'final_price_input' => Money::toInput($sale->final_price_cents),
                'customer_current' => $sale->customer ? ['id' => $sale->customer->id, 'name' => $sale->customer->displayName()] : null,
                'missing' => $sale->status === SaleStatus::Draft ? array_keys(array_filter([
                    'Data di vendita' => $sale->sale_date === null,
                    'Prezzo definitivo' => $sale->final_price_cents === null,
                    'Cliente attivo (non archiviato)' => $sale->customer?->archived_at !== null,
                    'Veicolo non ancora venduto' => ! $sale->stockEntry->isOpen(),
                ])) : [],
            ],
            'documents' => $sale->documents->reject(fn (Document $d) => $d->category->isManaged())->map(fn (Document $d) => $this->documentRow($sale, $d))->values(),
            'contract' => $this->contractPanel($sale),
            'revisions' => $sale->revisions->map(fn (SaleRevision $r) => [
                'id' => $r->id,
                'action' => $r->action,
                'before' => $r->before,
                'after' => $r->after,
                'reason' => $r->reason,
                'user' => $r->user?->name,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
            'summary' => $summary,
            'canCorrect' => $user->hasPermission(Permission::SalesCorrect),
            'customers' => $user->hasPermission(Permission::SalesCorrect) && $sale->status === SaleStatus::Confirmed ? $this->customerOptions($sale->customer_id) : [],
            'limits' => ['max_mb' => round(config('vehicles.documents.max_kb') / 1024, 1), 'formats' => 'PDF, JPEG, PNG'],
        ]);
    }

    public function edit(Sale $sale): Response|RedirectResponse
    {
        if ($sale->status !== SaleStatus::Draft) {
            return redirect()->route('gestionale.sales.show', $sale)->with('error', 'Solo le bozze si modificano direttamente.');
        }

        return $this->form($sale, []);
    }

    public function update(Request $request, Sale $sale): RedirectResponse
    {
        try {
            $this->sales->saveDraft($sale, $this->validated($request), $request->user(), $request->integer('version') ?: null);
        } catch (SaleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('gestionale.sales.show', $sale)->with('status', 'Pratica aggiornata.');
    }

    public function confirm(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'integer']]);

        try {
            $this->sales->confirm($sale, (int) $data['version'], $request->user());
        } catch (SaleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Vendita confermata: il veicolo risulta venduto e verrà ritirato dai canali attivi.');
    }

    public function cancelDraft(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        try {
            $this->sales->cancelDraft($sale, $data['reason'] ?? null, $request->user());
        } catch (SaleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Bozza annullata. Resta nello storico come pratica annullata.');
    }

    public function correct(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'sale_date' => ['required', 'date', 'before_or_equal:today'],
            'final_price' => ['required', 'string', 'max:20', $this->moneyRule(true)],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('tenant_id', $this->context->idOrFail())],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['reason.required' => 'Indica il motivo della rettifica.', 'reason.min' => 'Descrivi il motivo in modo comprensibile.'], ['sale_date' => 'data di vendita', 'final_price' => 'prezzo definitivo']);

        try {
            $this->sales->correct($sale, [
                'sale_date' => $data['sale_date'],
                'final_price_cents' => (int) Money::parse($data['final_price']),
                'customer_id' => (int) $data['customer_id'],
            ], $data['reason'], (int) $data['version'], $request->user());
        } catch (SaleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Rettifica registrata. I valori precedenti restano nello storico della pratica.');
    }

    public function cancelConfirmed(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['reason.required' => 'Indica il motivo dell\'annullamento.', 'reason.min' => 'Descrivi il motivo in modo comprensibile.']);

        try {
            $this->sales->cancelConfirmed($sale, $data['reason'], (int) $data['version'], $request->user());
        } catch (SaleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Vendita annullata: il veicolo è tornato in vendita. La ripubblicazione sui canali resta una scelta manuale.');
    }

    /** Cancellazione definitiva di una pratica annullata, dal cestino dell'elenco (sales.correct). */
    public function destroy(Request $request, Sale $sale): RedirectResponse
    {
        try {
            $deleted = $this->sales->deleteCancelled($sale, $request->user());
        } catch (SaleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('gestionale.sales.index', array_filter($request->only(['stato', 'q'])))
            ->with('status', "Pratica n. {$deleted['number']} cancellata definitivamente".match (true) {
                $deleted['documents'] === 1 => ', con il suo allegato.',
                $deleted['documents'] > 1 => ", con i suoi {$deleted['documents']} allegati.",
                default => '.',
            });
    }

    public function storeDocuments(Request $request, Sale $sale): RedirectResponse
    {
        if ($sale->status === SaleStatus::Cancelled) {
            return back()->with('error', 'La pratica è annullata: non si aggiungono allegati.');
        }
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'mimetypes:'.implode(',', config('vehicles.documents.mimes')), 'max:'.config('vehicles.documents.max_kb')],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'files.required' => 'Scegli almeno un file.',
            'files.*.mimetypes' => 'Formato non ammesso: carica PDF, JPEG o PNG.',
            'files.*.max' => 'Il file supera la dimensione massima consentita.',
        ]);

        foreach ($request->file('files') as $file) {
            $this->documents->uploadToSale($sale, $file, $data['description'] ?? null, $request->user());
        }

        return back()->with('status', count($data['files']) === 1 ? 'Allegato caricato.' : 'Allegati caricati.');
    }

    public function downloadDocument(Sale $sale, Document $document): StreamedResponse
    {
        $path = $this->documents->pathFor($document);
        abort_if($path === null, 404);
        $this->audit->log('document.downloaded', $sale, ['document_id' => $document->id]);

        return $this->storage->disk()->download($path, $document->original_name, [
            'Content-Type' => $document->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyDocument(Request $request, Sale $sale, Document $document): RedirectResponse
    {
        // Su una vendita confermata gli allegati fanno parte dello storico: li toglie solo chi può rettificare.
        if ($document->category->isManaged()) {
            return back()->with('error', 'Il contratto si gestisce dalla sezione Contratto della pratica.');
        }
        if ($sale->status !== SaleStatus::Draft && ! $request->user()->hasPermission(Permission::SalesCorrect)) {
            return back()->with('error', 'Gli allegati di una vendita confermata si eliminano solo con il permesso di rettifica.');
        }
        $this->documents->delete($sale, $document);

        return back()->with('status', 'Allegato eliminato.');
    }

    /** Sezione Contratto della pratica: voci economiche, dati mancanti, PDF generato e firmato. @return array<string, mixed> */
    private function contractPanel(Sale $sale): array
    {
        $c = $sale->contract;
        $customer = $sale->customer;
        $isCompany = $customer?->kind?->value === 'company';
        $address = $customer?->address($customer->primaryAddressType());
        $base = route('gestionale.sales.show', $sale, false).'/contratto';

        return [
            'terms' => [
                'accessories' => array_map(fn (array $i) => [
                    'description' => $i['description'] ?? '',
                    'amount' => Money::toInput($i['cents']),
                ], $sale->accessoryItems()),
                'transfer_fee' => Money::toInput($sale->transfer_fee_cents),
                'consulting' => Money::toInput($sale->consulting_cents),
                'trade_in_description' => $sale->trade_in_description,
                'trade_in_value' => Money::toInput($sale->trade_in_value_cents),
                'deposit' => Money::toInput($sale->deposit_cents),
            ],
            'totals' => [
                'price' => Money::format($sale->final_price_cents),
                'total' => Money::format($sale->contractTotalCents()),
                'balance' => Money::format($sale->balanceDueCents()),
                'listing_total' => Money::format($sale->listingTotalCents()),
            ],
            'blocking' => array_keys(array_filter([
                'Prezzo definitivo della pratica' => ! $sale->final_price_cents,
                'Stato d\'uso del veicolo' => $sale->stockEntry->conditionReport === null,
            ])),
            // Dati che restano vuoti nel contratto: non bloccano la generazione.
            'warnings' => array_keys(array_filter([
                'Luogo di nascita del cliente' => ! $isCompany && ! $customer?->birth_place,
                'Data di nascita del cliente' => ! $isCompany && ! $customer?->birth_date,
                'Telefono del cliente' => ! $customer?->phone,
                $isCompany ? 'Sede del cliente' : 'Residenza del cliente' => $address === null,
                'Data di vendita (verrà usata la data di oggi)' => $sale->sale_date === null,
                'Targa del veicolo' => ! $sale->stockEntry->vehicle->plate,
                'IBAN nelle impostazioni' => ! TenantSetting::current()->iban,
            ])),
            'condition_report_url' => route('gestionale.vehicles.condition.edit', $sale->stock_entry_id, false),
            'customer_url' => $customer ? route('gestionale.customers.edit', $customer, false) : null,
            'contract' => $c ? [
                'generated_at' => $c->generated_at?->toIso8601String(),
                'generated_by' => $c->generator?->name,
                'total' => Money::format($c->total_cents),
                'view_url' => $c->document_id ? $base.'/generato' : null,
                'download_url' => $c->document_id ? $base.'/generato?scarica=1' : null,
                'signed' => $c->isSigned(),
                'signed_at' => $c->signed_at?->toIso8601String(),
                'signed_view_url' => $c->signed_document_id ? $base.'/firmato' : null,
                'signed_download_url' => $c->signed_document_id ? $base.'/firmato?scarica=1' : null,
            ] : null,
            'editable' => $sale->status !== SaleStatus::Cancelled && ! ($c?->isSigned() ?? false),
            'can_upload' => $c !== null && $sale->status !== SaleStatus::Cancelled,
        ];
    }

    /** @param  array{stock_entry_id?: ?int, customer_id?: ?int}  $preset */
    private function form(?Sale $sale, array $preset): Response
    {
        $entryId = $sale?->stock_entry_id ?? $preset['stock_entry_id'] ?? null;

        return Inertia::render('Gestionale/Sales/Form', [
            'sale' => $sale ? [
                'id' => $sale->id,
                'version' => $sale->version,
                'stock_entry_id' => (string) $sale->stock_entry_id,
                'customer_id' => (string) $sale->customer_id,
                'sale_date' => $sale->sale_date?->toDateString(),
                'final_price' => Money::toInput($sale->final_price_cents),
                'notes' => $sale->notes,
            ] : null,
            'preset' => [
                'stock_entry_id' => $entryId ? (string) $entryId : '',
                'customer_id' => isset($preset['customer_id']) ? (string) $preset['customer_id'] : '',
            ],
            'vehicles' => StockEntry::query()->with(['vehicle.make', 'vehicle.model'])
                ->where(fn ($q) => $q->where('commercial_status', '<>', CommercialStatus::Sold->value)
                    ->where('editorial_status', '<>', EditorialStatus::Archived->value)
                    ->when($entryId, fn ($q) => $q->orWhere('id', $entryId)))
                ->orderByDesc('id')->limit(500)->get()
                ->map(fn (StockEntry $e) => ['value' => (string) $e->id, 'label' => $e->optionLabel(), 'base_price' => Money::format($e->base_price_cents)])
                ->values(),
            'customers' => $this->customerOptions($sale?->customer_id ?? ($preset['customer_id'] ?? null)),
            // Marche e modelli per la creazione al volo del veicolo (solo con vehicles.manage).
            'catalog' => request()->user()?->hasPermission(Permission::VehiclesManage) ? app(MakeCatalog::class)->forForm() : null,
        ]);
    }

    /** @return list<array{value: string, label: string}> */
    private function customerOptions(?int $includeId): array
    {
        return Customer::query()
            ->where(fn ($q) => $q->whereNull('archived_at')->when($includeId, fn ($q) => $q->orWhere('id', $includeId)))
            ->orderByRaw('COALESCE(company_name, last_name)')->orderBy('first_name')->limit(2000)->get()
            ->map(fn (Customer $c) => ['value' => (string) $c->id, 'label' => $c->optionLabel()])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $tenantId = $this->context->idOrFail();
        $data = $request->validate([
            'stock_entry_id' => ['required', 'integer', Rule::exists('stock_entries', 'id')->where('tenant_id', $tenantId)],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('tenant_id', $tenantId)],
            'sale_date' => ['nullable', 'date', 'before_or_equal:today'],
            'final_price' => ['nullable', 'string', 'max:20', $this->moneyRule(false)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'stock_entry_id.required' => 'Scegli il veicolo.',
            'customer_id.required' => 'Scegli il cliente.',
            'sale_date.before_or_equal' => 'La data di vendita non può essere futura.',
        ]);

        return [
            'stock_entry_id' => (int) $data['stock_entry_id'],
            'customer_id' => (int) $data['customer_id'],
            'sale_date' => $data['sale_date'] ?? null,
            'final_price_cents' => Money::parse($data['final_price'] ?? null),
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function moneyRule(bool $required): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($required) {
            if (($value === null || $value === '') && ! $required) {
                return;
            }
            if (! Money::isValid((string) $value) || (int) Money::parse((string) $value) <= 0) {
                $fail('Importo non valido: usa per esempio 12.500 oppure 12500,50.');
            }
        };
    }

    private function signed(?int $cents): ?string
    {
        return $cents === null ? null : ($cents < 0 ? '− '.Money::format(-$cents) : Money::format($cents));
    }

    /** @return array<string, mixed> */
    private function row(Sale $s): array
    {
        $user = request()->user();

        return [
            'id' => $s->id,
            'status' => $s->status->value,
            'status_label' => $s->status->label(),
            'sale_date' => $s->sale_date?->toDateString(),
            'final_price' => Money::format($s->final_price_cents),
            'customer' => ['id' => $s->customer_id, 'name' => $s->customerName()],
            'vehicle' => ['id' => $s->stock_entry_id, 'title' => $s->vehicleTitle(), 'plate' => $s->snapshot['vehicle']['plate'] ?? $s->stockEntry?->vehicle?->plate],
            'documents_count' => $s->documents_count ?? $s->documents()->count(),
            'can_edit' => $s->status === SaleStatus::Draft && $user instanceof User,
            'can_delete' => $s->status === SaleStatus::Cancelled && $user instanceof User && $user->hasPermission(Permission::SalesCorrect),
        ];
    }

    /** @return array<string, mixed> */
    private function documentRow(Sale $sale, Document $d): array
    {
        return [
            'id' => $d->id,
            'description' => $d->description,
            'original_name' => $d->original_name,
            'size' => $d->size,
            'uploaded_by' => $d->uploader?->name,
            'created_at' => $d->created_at?->toIso8601String(),
            'url' => route('gestionale.sales.documents.show', [$sale, $d], false),
        ];
    }
}
