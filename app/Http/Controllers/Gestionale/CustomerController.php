<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\AddressType;
use App\Enums\CustomerKind;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Sale;
use App\Services\Customers\CustomerService;
use App\Support\Presenters\SalePresenter;
use App\Support\Validation\ItalianIds;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Anagrafica clienti (permesso customers.manage). Nessun upload sul cliente:
 * i documenti appartengono alle singole pratiche di vendita (D-009, Fase 6).
 */
class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $kind = $request->query('tipo');
        $archived = $request->boolean('archiviati');

        $customers = Customer::query()
            ->with('addresses')
            ->when($archived, fn ($b) => $b->whereNotNull('archived_at'), fn ($b) => $b->whereNull('archived_at'))
            ->when(in_array($kind, array_column(CustomerKind::cases(), 'value'), true), fn ($b) => $b->where('kind', $kind))
            ->when($q !== '', fn ($b) => $b->search($q))
            ->orderByRaw('COALESCE(company_name, last_name)')
            ->orderBy('first_name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->displayName(),
                'kind' => $c->kind->value,
                'kind_label' => $c->kind->label(),
                'vat_or_tax' => $c->vat_number ?? $c->tax_code,
                'phone' => $c->phone,
                'email' => $c->email,
                'city' => $c->address($c->primaryAddressType())?->city,
                'archived' => $c->archived_at !== null,
            ]);

        return Inertia::render('Gestionale/Customers/Index', [
            'customers' => $customers,
            'filters' => ['q' => $q, 'tipo' => $kind, 'archiviati' => $archived],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Gestionale/Customers/Form', ['customer' => null]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request);
        $customer = $this->customers->save(null, $data, $request->user());

        // Creazione al volo dal pannello laterale (es. nuova pratica): risponde con l'opzione da selezionare.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['value' => (string) $customer->id, 'label' => $customer->optionLabel()], 201);
        }

        return redirect()->route('gestionale.customers.show', $customer)->with('status', 'Cliente registrato.');
    }

    public function show(Request $request, Customer $customer): Response
    {
        $user = $request->user();
        $canSales = $user->hasPermission(Permission::SalesManage);
        $customer->load('addresses');

        return Inertia::render('Gestionale/Customers/Show', [
            'customer' => [
                ...$this->detail($customer),
                'addresses' => $customer->addresses->sortBy(fn (CustomerAddress $a) => $a->type === AddressType::Domicile ? 1 : 0)->values()->map(fn (CustomerAddress $a) => [
                    'type_label' => $a->type->label(),
                    'line' => $a->oneLine(),
                ]),
            ],
            // Si popola con la Fase 6: una riga per pratica, con veicolo, data, prezzo (se autorizzato), stato e documenti.
            // Una riga per pratica, con il proprio veicolo e i propri allegati (gli stessi record visti dal veicolo).
            'sales' => $customer->sales()->with(['documents', 'contract', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])->get()
                ->map(fn (Sale $s) => SalePresenter::history($s, $canSales, $canSales || $user->hasPermission(Permission::EconomicsView)))->values(),
            'salesAvailable' => true,
            'canSales' => $canSales,
        ]);
    }

    public function edit(Customer $customer): Response
    {
        $customer->load('addresses');

        return Inertia::render('Gestionale/Customers/Form', ['customer' => [
            ...$this->detail($customer),
            'address' => $customer->address($customer->primaryAddressType())?->toFormArray(),
            'domicile' => $customer->address(AddressType::Domicile)?->toFormArray(),
        ]]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $this->validated($request, $customer);
        $this->customers->save($customer, $data, $request->user());

        return redirect()->route('gestionale.customers.show', $customer)->with('status', 'Cliente aggiornato.');
    }

    public function archive(Customer $customer): RedirectResponse
    {
        $this->customers->archive($customer);

        return back()->with('status', 'Cliente archiviato: non compare più negli elenchi, ma i dati e lo storico restano.');
    }

    public function restore(Customer $customer): RedirectResponse
    {
        $this->customers->restore($customer);

        return back()->with('status', 'Cliente ripristinato.');
    }

    /** @return array<string, mixed> */
    private function detail(Customer $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->displayName(),
            'kind' => $c->kind->value,
            'kind_label' => $c->kind->label(),
            'first_name' => $c->first_name,
            'last_name' => $c->last_name,
            'company_name' => $c->company_name,
            'contact_name' => $c->contact_name,
            'vat_number' => $c->vat_number,
            'tax_code' => $c->tax_code,
            'birth_place' => $c->birth_place,
            'birth_date' => $c->birth_date?->toDateString(),
            'email' => $c->email,
            'phone' => $c->phone,
            'domicile_same_as_residence' => $c->domicile_same_as_residence,
            'notes' => $c->notes,
            'archived_at' => $c->archived_at?->toIso8601String(),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Customer $customer = null): array
    {
        // Normalizza identificativi prima della validazione (spazi, punti, minuscole).
        $request->merge([
            'vat_number' => ItalianIds::normalize($request->input('vat_number')),
            'tax_code' => ItalianIds::normalize($request->input('tax_code')),
        ]);

        $isPrivate = $request->input('kind') === CustomerKind::Private->value;
        $needsDomicile = $isPrivate && ! $request->boolean('domicile_same_as_residence', true);
        $address = fn (string $prefix, bool $required) => [
            "{$prefix}" => [$required ? 'required' : 'nullable', 'array'],
            "{$prefix}.street" => [$required ? 'required' : 'nullable', 'string', 'max:255'],
            "{$prefix}.city" => [$required ? 'required' : 'nullable', 'string', 'max:120'],
            "{$prefix}.postal_code" => ['nullable', 'string', 'max:10', Rule::when(strtoupper((string) $request->input("{$prefix}.country", 'IT')) === 'IT', ['regex:/^\d{5}$/'])],
            "{$prefix}.province" => ['nullable', 'string', 'max:4'],
            "{$prefix}.country" => ['nullable', 'string', 'size:2'],
        ];

        $data = $request->validate([
            'kind' => ['required', Rule::enum(CustomerKind::class)],
            'first_name' => [Rule::requiredIf($isPrivate), 'nullable', 'string', 'max:100'],
            'last_name' => [Rule::requiredIf($isPrivate), 'nullable', 'string', 'max:100'],
            'company_name' => [Rule::requiredIf(! $isPrivate), 'nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'vat_number' => [Rule::requiredIf(! $isPrivate), 'nullable', 'string', 'max:20', $this->rule(fn ($v) => ItalianIds::isValidVat($v), 'La partita IVA non è valida.')],
            'tax_code' => ['nullable', 'string', 'max:16', $this->rule(fn ($v) => ItalianIds::isValidTaxCode($v), 'Il codice fiscale non è valido.')],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'birth_date' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]+$/'],
            'domicile_same_as_residence' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'confirm_duplicates' => ['boolean'],
            ...$address('address', true),
            ...$address('domicile', $needsDomicile),
        ], [
            'address.street.required' => 'Indica via e numero civico.',
            'address.city.required' => 'Indica il comune.',
            'domicile.street.required' => 'Indica via e numero civico del domicilio.',
            'domicile.city.required' => 'Indica il comune del domicilio.',
            'address.postal_code.regex' => 'Il CAP è composto da 5 cifre.',
            'domicile.postal_code.regex' => 'Il CAP è composto da 5 cifre.',
            'phone.regex' => 'Numero di telefono non valido.',
        ], [
            'first_name' => 'nome', 'last_name' => 'cognome', 'company_name' => 'ragione sociale',
            'vat_number' => 'partita IVA', 'tax_code' => 'codice fiscale', 'birth_place' => 'luogo di nascita', 'birth_date' => 'data di nascita',
        ]);
        $data['domicile_same_as_residence'] = $isPrivate ? $request->boolean('domicile_same_as_residence', true) : true;

        // F3.4: segnala possibili doppioni e chiede una conferma esplicita; nessuna fusione automatica.
        if (! $request->boolean('confirm_duplicates')) {
            $duplicates = $this->customers->possibleDuplicates($data, $customer?->id);
            if ($duplicates !== []) {
                throw ValidationException::withMessages(['duplicates' => json_encode($duplicates)]);
            }
        }

        return $data;
    }

    private function rule(Closure $check, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($check, $message) {
            if (is_string($value) && $value !== '' && ! $check($value)) {
                $fail($message);
            }
        };
    }
}
