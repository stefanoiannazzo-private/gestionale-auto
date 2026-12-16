<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\CostCategory;
use App\Enums\CostKind;
use App\Enums\VatMode;
use App\Http\Controllers\Controller;
use App\Models\CostEntry;
use App\Models\StockEntry;
use App\Models\Supplier;
use App\Services\Costs\CostService;
use App\Services\Costs\VatCalculator;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Spese del ciclo di stock diverse dalle lavorazioni: voltura, trasporto, altro (costs.manage). */
class CostController extends Controller
{
    public function __construct(private readonly CostService $costs, private readonly TenantContext $context) {}

    public function create(StockEntry $stockEntry, Request $request): Response
    {
        return $this->form($stockEntry, null, $request->query('categoria'));
    }

    public function store(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $this->costs->saveCost($stockEntry, null, $this->validated($request), $request->user());

        return redirect()->to(route('gestionale.vehicles.show', $stockEntry).'#costi')->with('status', 'Spesa registrata.');
    }

    public function edit(StockEntry $stockEntry, CostEntry $cost): Response
    {
        abort_if($cost->category === CostCategory::Work, 404);

        return $this->form($stockEntry, $cost, null);
    }

    public function update(Request $request, StockEntry $stockEntry, CostEntry $cost): RedirectResponse
    {
        abort_if($cost->category === CostCategory::Work, 404);
        $this->costs->saveCost($stockEntry, $cost, $this->validated($request), $request->user());

        return redirect()->to(route('gestionale.vehicles.show', $stockEntry).'#costi')->with('status', 'Spesa aggiornata.');
    }

    public function destroy(StockEntry $stockEntry, CostEntry $cost): RedirectResponse
    {
        abort_if($cost->category === CostCategory::Work, 404);
        $this->costs->deleteCost($stockEntry, $cost);

        return redirect()->to(route('gestionale.vehicles.show', $stockEntry).'#costi')->with('status', 'Spesa eliminata.');
    }

    private function form(StockEntry $entry, ?CostEntry $cost, ?string $category): Response
    {
        $categories = array_values(array_filter(CostCategory::options(), fn ($o) => $o['value'] !== CostCategory::Work->value));

        return Inertia::render('Gestionale/Costs/Form', [
            'vehicle' => ['id' => $entry->id, 'title' => $entry->displayTitle()],
            'cost' => $cost ? [
                'id' => $cost->id,
                'category' => $cost->category->value,
                'supplier_id' => $cost->supplier_id ? (string) $cost->supplier_id : '',
                'description' => $cost->description,
                'incurred_on' => $cost->incurred_on?->toDateString(),
                'kind' => $cost->kind->value,
                'amount' => Money::toInput($cost->amount_entered_cents),
                'vat_mode' => $cost->vat_mode->value,
                'vat_rate_bp' => (string) ($cost->vat_rate_bp ?? config('costs.default_vat_rate')),
            ] : null,
            'initialCategory' => in_array($category, array_column($categories, 'value'), true) ? $category : 'transfer',
            'categories' => $categories,
            'kinds' => CostKind::options(),
            'suppliers' => Supplier::query()
                ->where(fn ($q) => $q->whereNull('archived_at')->when($cost?->supplier_id, fn ($q) => $q->orWhere('id', $cost->supplier_id)))
                ->orderBy('company_name')->get(['id', 'company_name'])
                ->map(fn ($s) => ['value' => (string) $s->id, 'label' => $s->company_name])->values(),
            'vatRates' => array_map(fn (int $r) => ['value' => (string) $r, 'label' => VatCalculator::rateLabel($r)], config('costs.vat_rates')),
            'defaultVatRate' => (string) config('costs.default_vat_rate'),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $money = function (string $attribute, mixed $value, Closure $fail) {
            if (! Money::isValid((string) $value) || Money::parse((string) $value) === null) {
                $fail('Importo non valido: usa per esempio 100 oppure 100,50.');
            }
        };

        $data = $request->validate([
            'category' => ['required', Rule::in([CostCategory::Transfer->value, CostCategory::Transport->value, CostCategory::Parts->value, CostCategory::Other->value])],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('tenant_id', $this->context->idOrFail())],
            'description' => [Rule::requiredIf($request->input('category') === CostCategory::Other->value), 'nullable', 'string', 'max:500'],
            'incurred_on' => ['nullable', 'date', 'before_or_equal:today'],
            'kind' => ['required', Rule::enum(CostKind::class)],
            'amount' => ['required', 'string', 'max:20', $money],
            'vat_mode' => ['required', Rule::enum(VatMode::class)],
            'vat_rate_bp' => ['nullable', Rule::requiredIf($request->input('vat_mode') === 'plus_vat'), Rule::in(config('costs.vat_rates'))],
        ], [
            'category.in' => 'Le lavorazioni si registrano dalla sezione lavorazioni.',
            'description.required' => 'Per la categoria «Altro» descrivi la spesa.',
            'incurred_on.before_or_equal' => 'La data non può essere futura.',
            'vat_rate_bp.required' => 'Scegli l\'aliquota IVA.',
        ], ['amount' => 'importo']);

        return [
            'category' => $data['category'],
            'supplier_id' => isset($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            'description' => $data['description'] ?? null,
            'incurred_on' => $data['incurred_on'] ?? null,
            'kind' => $data['kind'],
            'amount_cents' => (int) Money::parse($data['amount']),
            'vat_mode' => $data['vat_mode'],
            'vat_rate_bp' => $data['vat_mode'] === 'plus_vat' ? (int) $data['vat_rate_bp'] : null,
        ];
    }
}
