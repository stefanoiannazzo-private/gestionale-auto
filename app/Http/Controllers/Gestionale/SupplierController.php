<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\WorkOrder;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use App\Support\Presenters\CostPresenter;
use App\Support\Tenancy\TenantContext;
use App\Support\Validation\ItalianIds;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Anagrafica fornitori (permesso suppliers.manage). */
class SupplierController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $archived = $request->boolean('archiviati');

        $suppliers = Supplier::query()
            ->when($archived, fn ($b) => $b->whereNotNull('archived_at'), fn ($b) => $b->whereNull('archived_at'))
            ->when($q !== '', fn ($b) => $b->search($q))
            ->orderBy('company_name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Supplier $s) => [
                'id' => $s->id,
                'company_name' => $s->company_name,
                'city' => $s->city,
                'vat_number' => $s->vat_number,
                'phone' => $s->phone,
                'email' => $s->email,
                'archived' => $s->archived_at !== null,
            ]);

        return Inertia::render('Gestionale/Suppliers/Index', ['suppliers' => $suppliers, 'filters' => ['q' => $q, 'archiviati' => $archived]]);
    }

    public function create(): Response
    {
        return Inertia::render('Gestionale/Suppliers/Form', ['supplier' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = new Supplier($this->validated($request));
        $supplier->created_by = $request->user()->id;
        $supplier->save();
        $this->audit->log('supplier.created', $supplier, [], $this->context->id());

        return redirect()->route('gestionale.suppliers.show', $supplier)->with('status', 'Fornitore registrato.');
    }

    public function show(Supplier $supplier): Response
    {
        return Inertia::render('Gestionale/Suppliers/Show', [
            'supplier' => [...$this->detail($supplier), 'address_line' => $supplier->addressLine()],
            // Lavorazioni affidate a questo fornitore, con ritardi evidenziati (F5.3).
            'works' => $supplier->workOrders()->with(['cost', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])
                ->orderByRaw("FIELD(status, 'in_progress', 'to_start', 'completed', 'cancelled')")->orderByDesc('id')->limit(200)->get()
                ->map(fn (WorkOrder $w) => CostPresenter::workOrder($w, withVehicle: true, withSupplier: false)),
            'worksAvailable' => true,
            'canCosts' => request()->user()->hasPermission(Permission::CostsManage),
            // Lista prodotti del fornitore (a mano o dalle fatture importate); prezzi solo con i dati economici.
            'products' => $this->products($supplier, $economics = request()->user()->hasPermission(Permission::EconomicsView)),
            'canEconomics' => $economics,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function products(Supplier $supplier, bool $economics): array
    {
        return $supplier->products()->orderBy('description')->limit(2000)->get()->map(fn (SupplierProduct $p) => [
            'id' => $p->id,
            'code' => $p->code,
            'description' => $p->description,
            'unit' => $p->unit,
            'price' => $economics && $p->last_price_cents !== null ? Money::toInput($p->last_price_cents) : null,
            'vat_rate' => $economics && $p->last_vat_rate_bp !== null ? (int) ($p->last_vat_rate_bp / 100) : null,
            'last_purchased_on' => $p->last_purchased_on?->toDateString(),
            'times_purchased' => $p->times_purchased,
            'source' => $p->source,
            'notes' => $p->notes,
        ])->values()->all();
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('Gestionale/Suppliers/Form', ['supplier' => $this->detail($supplier)]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->fill($this->validated($request, $supplier));
        $dirty = array_keys($supplier->getDirty());
        $supplier->save();
        $this->audit->log('supplier.updated', $supplier, ['fields' => $dirty], $this->context->id());

        return redirect()->route('gestionale.suppliers.show', $supplier)->with('status', 'Fornitore aggiornato.');
    }

    public function archive(Supplier $supplier): RedirectResponse
    {
        $supplier->archived_at = now();
        $supplier->save();
        $this->audit->log('supplier.archived', $supplier, [], $this->context->id());

        return back()->with('status', 'Fornitore archiviato: non compare più negli elenchi, ma i dati e lo storico restano.');
    }

    public function restore(Supplier $supplier): RedirectResponse
    {
        $supplier->archived_at = null;
        $supplier->save();
        $this->audit->log('supplier.restored', $supplier, [], $this->context->id());

        return back()->with('status', 'Fornitore ripristinato.');
    }

    /** @return array<string, mixed> */
    private function detail(Supplier $s): array
    {
        return [
            ...$s->only(['id', 'company_name', 'street', 'postal_code', 'city', 'province', 'country', 'vat_number', 'email', 'phone', 'notes']),
            'archived_at' => $s->archived_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $request->merge(['vat_number' => ItalianIds::normalize($request->input('vat_number'))]);
        $isItaly = strtoupper((string) $request->input('country', 'IT')) === 'IT';

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'street' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:10', Rule::when($isItaly, ['regex:/^\d{5}$/'])],
            'city' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:4'],
            'country' => ['nullable', 'string', 'size:2'],
            'vat_number' => ['nullable', 'string', 'max:20', function (string $a, mixed $v, Closure $fail) {
                if (is_string($v) && $v !== '' && ! ItalianIds::isValidVat($v)) {
                    $fail('La partita IVA non è valida.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]+$/'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'confirm_duplicates' => ['boolean'],
        ], ['postal_code.regex' => 'Il CAP è composto da 5 cifre.', 'phone.regex' => 'Numero di telefono non valido.'],
            ['company_name' => 'ragione sociale', 'vat_number' => 'partita IVA']);

        $data['country'] = strtoupper($data['country'] ?? 'IT');
        $data['province'] = isset($data['province']) ? strtoupper($data['province']) : null;
        $data['email'] = isset($data['email']) ? strtolower($data['email']) : null;
        unset($data['confirm_duplicates']);

        if (! $request->boolean('confirm_duplicates')) {
            $dups = Supplier::query()
                ->when($supplier, fn ($q) => $q->whereKeyNot($supplier->id))
                ->where(fn ($q) => $q->where('company_name', $data['company_name'])
                    ->when($data['vat_number'] ?? null, fn ($w, $vat) => $w->orWhere('vat_number', $vat)))
                ->limit(5)->get()
                ->map(fn (Supplier $s) => [
                    'id' => $s->id,
                    'name' => $s->company_name,
                    'reason' => $s->vat_number && $s->vat_number === ($data['vat_number'] ?? null) ? 'stessa partita IVA' : 'stessa ragione sociale',
                    'archived' => $s->archived_at !== null,
                ])->all();
            if ($dups !== []) {
                throw ValidationException::withMessages(['duplicates' => json_encode($dups)]);
            }
        }

        return $data;
    }
}
