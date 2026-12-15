<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\VatMode;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\StockEntry;
use App\Models\Supplier;
use App\Models\WorkOrder;
use App\Services\Costs\CostService;
use App\Services\Costs\VatCalculator;
use App\Support\Money;
use App\Support\Presenters\CostPresenter;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Lavorazioni (permesso costs.manage): elenco generale con ritardi, inserimento, modifica e cancellazione. */
class WorkOrderController extends Controller
{
    public function __construct(private readonly CostService $costs, private readonly TenantContext $context) {}

    public function index(Request $request): Response
    {
        $status = $request->query('stato');
        $overdue = $request->boolean('in_ritardo');
        $supplierId = $request->integer('fornitore') ?: null;
        $q = trim((string) $request->query('q', ''));

        $works = WorkOrder::query()
            ->with(['supplier', 'cost', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])
            ->when($status === 'aperte' || $status === null, fn ($b) => $b->whereIn('status', ['to_start', 'in_progress']))
            ->when(in_array($status, array_column(WorkOrderStatus::cases(), 'value'), true), fn ($b) => $b->where('status', $status))
            ->when($overdue, fn ($b) => $b->overdue())
            ->when($supplierId, fn ($b) => $b->where('supplier_id', $supplierId))
            ->when($q !== '', function ($b) use ($q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $b->where(fn ($w) => $w->where('description', 'like', $like)->orWhereHas('stockEntry', fn ($e) => $e->search($q)));
            })
            // Prima le scadenze superate, poi le date di rilascio più vicine; senza data in fondo.
            ->orderByRaw('expected_release_on IS NULL')
            ->orderBy('expected_release_on')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (WorkOrder $w) => CostPresenter::workOrder($w, withVehicle: true));

        return Inertia::render('Gestionale/WorkOrders/Index', [
            'works' => $works,
            'filters' => ['stato' => $status ?? 'aperte', 'in_ritardo' => $overdue, 'fornitore' => $supplierId, 'q' => $q],
            'statusOptions' => WorkOrderStatus::options(),
            'suppliers' => Supplier::query()->orderBy('company_name')->get(['id', 'company_name'])->map(fn ($s) => ['value' => (string) $s->id, 'label' => $s->company_name]),
            'overdueCount' => WorkOrder::query()->overdue()->count(),
        ]);
    }

    public function create(StockEntry $stockEntry): Response
    {
        return $this->form($stockEntry, null);
    }

    public function store(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $this->costs->saveWorkOrder($stockEntry, null, $this->validated($request, null), $request->user());

        return redirect()->to(route('gestionale.vehicles.show', $stockEntry).'#costi')->with('status', 'Lavorazione registrata.');
    }

    public function edit(StockEntry $stockEntry, WorkOrder $workOrder): Response
    {
        return $this->form($stockEntry, $workOrder->load('cost'));
    }

    public function update(Request $request, StockEntry $stockEntry, WorkOrder $workOrder): RedirectResponse
    {
        $this->costs->saveWorkOrder($stockEntry, $workOrder, $this->validated($request, $workOrder), $request->user());

        return redirect()->to(route('gestionale.vehicles.show', $stockEntry).'#costi')->with('status', 'Lavorazione aggiornata.');
    }

    /** Cancellazione definitiva, in qualunque stato; si torna alla pagina da cui è partita. */
    public function destroy(Request $request, StockEntry $stockEntry, WorkOrder $workOrder): RedirectResponse
    {
        abort_unless($workOrder->stock_entry_id === $stockEntry->id, 404);
        $this->costs->deleteWorkOrder($stockEntry, $workOrder);

        // Dalla pagina di modifica (che non esiste più) si torna alla scheda del veicolo.
        $vehicle = route('gestionale.vehicles.show', $stockEntry).'#costi';
        $previous = (string) $request->headers->get('referer', '');
        $fromForm = $previous === '' || str_contains(parse_url($previous, PHP_URL_PATH) ?? '', '/lavorazioni/'.$workOrder->id.'/');

        return ($fromForm ? redirect()->to($vehicle) : back())->with('status', 'Lavorazione cancellata.');
    }

    private function form(StockEntry $entry, ?WorkOrder $work): Response
    {
        $cost = $work?->cost;

        return Inertia::render('Gestionale/WorkOrders/Form', [
            'vehicle' => ['id' => $entry->id, 'title' => $entry->displayTitle()],
            'work' => $work ? [
                'id' => $work->id,
                'supplier_id' => (string) $work->supplier_id,
                'description' => $work->description,
                'status' => $work->status->value,
                'assigned_on' => $work->assigned_on?->toDateString(),
                'expected_release_on' => $work->expected_release_on?->toDateString(),
                'completed_on' => $work->completed_on?->toDateString(),
                'notes' => $work->notes,
                'price' => $cost ? Money::toInput($cost->amount_entered_cents) : '',
                'vat_mode' => $cost?->vat_mode->value ?? VatMode::PlusVat->value,
                'vat_rate_bp' => (string) ($cost?->vat_rate_bp ?? config('costs.default_vat_rate')),
                'price_final' => $cost ? $cost->kind->value === 'actual' : false,
            ] : null,
            'suppliers' => $this->supplierOptions($work?->supplier_id),
            'statusOptions' => WorkOrderStatus::options(),
            'vatRates' => $this->vatRates(),
            'defaultVatRate' => (string) config('costs.default_vat_rate'),
        ]);
    }

    /** Fornitori attivi più quello già associato (anche se archiviato). @return list<array{value: string, label: string}> */
    private function supplierOptions(?int $currentId): array
    {
        return Supplier::query()
            ->where(fn ($q) => $q->whereNull('archived_at')->when($currentId, fn ($q) => $q->orWhere('id', $currentId)))
            ->orderBy('company_name')->get(['id', 'company_name', 'archived_at'])
            ->map(fn (Supplier $s) => ['value' => (string) $s->id, 'label' => $s->company_name.($s->archived_at ? ' (archiviato)' : '')])
            ->values()->all();
    }

    /** @return list<array{value: string, label: string}> */
    private function vatRates(): array
    {
        return array_map(fn (int $r) => ['value' => (string) $r, 'label' => VatCalculator::rateLabel($r)], config('costs.vat_rates'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?WorkOrder $work): array
    {
        $tenantId = $this->context->idOrFail();
        $money = function (string $attribute, mixed $value, Closure $fail) {
            if ($value !== null && $value !== '' && ! Money::isValid((string) $value)) {
                $fail('Importo non valido: usa per esempio 450 oppure 450,50.');
            }
        };

        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('tenant_id', $tenantId)
                ->where(fn ($q) => $q->whereNull('archived_at')->when($work, fn ($q) => $q->orWhere('id', $work->supplier_id)))],
            'description' => ['required', 'string', 'max:500'],
            'status' => ['required', Rule::enum(WorkOrderStatus::class)],
            'assigned_on' => ['nullable', 'date'],
            'expected_release_on' => ['nullable', 'date', Rule::when($request->filled('assigned_on'), ['after_or_equal:assigned_on'])],
            'completed_on' => ['nullable', 'date', 'before_or_equal:today', Rule::when($request->filled('assigned_on'), ['after_or_equal:assigned_on'])],
            'notes' => ['nullable', 'string', 'max:5000'],
            'price' => ['nullable', 'string', 'max:20', $money],
            'vat_mode' => ['nullable', 'required_with:price', Rule::enum(VatMode::class)],
            'vat_rate_bp' => ['nullable', Rule::requiredIf($request->filled('price') && $request->input('vat_mode') === 'plus_vat'), Rule::in(config('costs.vat_rates'))],
            'price_final' => ['boolean'],
        ], [
            'supplier_id.required' => 'Scegli il fornitore: per una lavorazione è obbligatorio.',
            'supplier_id.exists' => 'Fornitore non valido o archiviato.',
            'expected_release_on.after_or_equal' => 'La data presunta di rilascio non può precedere l\'affidamento.',
            'completed_on.after_or_equal' => 'Il completamento non può precedere l\'affidamento.',
            'completed_on.before_or_equal' => 'La data di completamento non può essere futura.',
            'vat_rate_bp.required' => 'Scegli l\'aliquota IVA.',
        ], ['description' => 'descrizione', 'status' => 'stato']);

        $isPlus = ($data['vat_mode'] ?? null) === VatMode::PlusVat->value;

        return [
            'supplier_id' => (int) $data['supplier_id'],
            'description' => $data['description'],
            'status' => $data['status'],
            'assigned_on' => $data['assigned_on'] ?? null,
            'expected_release_on' => $data['expected_release_on'] ?? null,
            'completed_on' => $data['completed_on'] ?? null,
            'notes' => $data['notes'] ?? null,
            'price_cents' => Money::parse($data['price'] ?? null),
            'vat_mode' => $data['vat_mode'] ?? null,
            'vat_rate_bp' => $isPlus ? (int) $data['vat_rate_bp'] : null,
            'price_final' => $request->boolean('price_final'),
        ];
    }
}
