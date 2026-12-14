<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\BusinessCost;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\ReportService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Statistiche e bilancio (permesso economics.view: contengono acquisti e margini). */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly AuditLogger $audit) {}

    public function statistics(Request $request): Response
    {
        [$from, $to, $preset] = $this->period($request);
        $type = in_array($request->query('tipo'), ['car', 'motorcycle'], true) ? $request->query('tipo') : null;
        $min = $this->moneyQuery($request->query('prezzo_da'));
        $max = $this->moneyQuery($request->query('prezzo_a'));

        $sales = $this->reports->sales($from, $to, $type, $min, $max);

        return Inertia::render('Gestionale/Reports/Statistics', [
            'filters' => [
                'periodo' => $preset,
                'dal' => $from->toDateString(),
                'al' => $to->toDateString(),
                'tipo' => $type ?? '',
                'prezzo_da' => $min !== null ? Money::toInput($min) : '',
                'prezzo_a' => $max !== null ? Money::toInput($max) : '',
            ],
            'stats' => $this->reports->statistics($sales, $from, $to),
            'sales' => $sales->sortByDesc('date')->values(),
        ]);
    }

    public function balance(Request $request): Response
    {
        [$from, $to, $preset] = $this->period($request, 'anno');
        $b = $this->reports->balance($from, $to);

        return Inertia::render('Gestionale/Reports/Balance', [
            'filters' => ['periodo' => $preset, 'dal' => $from->toDateString(), 'al' => $to->toDateString()],
            'balance' => [...$b, 'cost_list' => null],
            'costs' => $b['cost_list']->map(fn (BusinessCost $c) => $this->costRow($c))->values(),
            'options' => [
                'categories' => collect(BusinessCost::CATEGORIES)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
                'vat_modes' => collect(BusinessCost::VAT_MODES)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
                'vat_rates' => BusinessCost::VAT_RATES,
            ],
        ]);
    }

    public function storeCost(Request $request): RedirectResponse
    {
        $cost = new BusinessCost;
        $this->fillCost($cost, $request);
        $cost->created_by = $request->user()->id;
        $cost->save();
        $this->audit->log('business_cost.created', $cost, ['description' => $cost->description]);

        return back()->with('status', 'Costo registrato.');
    }

    public function updateCost(Request $request, BusinessCost $cost): RedirectResponse
    {
        $this->fillCost($cost, $request);
        $cost->save();
        $this->audit->log('business_cost.updated', $cost, ['description' => $cost->description]);

        return back()->with('status', 'Costo aggiornato.');
    }

    public function destroyCost(BusinessCost $cost): RedirectResponse
    {
        $cost->delete();
        $this->audit->log('business_cost.deleted', null, ['description' => $cost->description]);

        return back()->with('status', 'Costo eliminato.');
    }

    private function fillCost(BusinessCost $cost, Request $request): void
    {
        $recurring = $request->input('kind') === 'recurring';
        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(BusinessCost::CATEGORIES))],
            'kind' => ['required', Rule::in(['one_off', 'recurring'])],
            'amount' => ['required', 'string', 'max:20', $this->moneyRule()],
            'vat_mode' => ['required', Rule::in(array_keys(BusinessCost::VAT_MODES))],
            'vat_rate' => [Rule::requiredIf($request->input('vat_mode') !== 'exempt'), 'nullable', Rule::in(BusinessCost::VAT_RATES)],
            'deductible_percent' => ['required', 'integer', Rule::in(range(0, 100, 10))],
            'frequency' => [Rule::requiredIf($recurring), 'nullable', Rule::in(['monthly', 'annual'])],
            'incurred_on' => [Rule::requiredIf(! $recurring), 'nullable', 'date'],
            'starts_on' => [Rule::requiredIf($recurring), 'nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'ends_on.after_or_equal' => 'La data di fine non può precedere quella di inizio.',
            'incurred_on.required' => 'Indica la data del costo.',
            'starts_on.required' => 'Indica da quando parte il costo.',
            'frequency.required' => 'Scegli se il costo è mensile o annuale.',
        ], ['description' => 'descrizione', 'amount' => 'importo', 'vat_rate' => 'aliquota IVA']);

        $cost->fill([
            'description' => $data['description'],
            'category' => $data['category'],
            'kind' => $data['kind'],
            'frequency' => $recurring ? $data['frequency'] : null,
            'incurred_on' => $recurring ? null : $data['incurred_on'],
            'starts_on' => $recurring ? $data['starts_on'] : null,
            'ends_on' => $recurring ? ($data['ends_on'] ?? null) : null,
            'amount_cents' => (int) Money::parse($data['amount']),
            'vat_mode' => $data['vat_mode'],
            'vat_rate' => $data['vat_mode'] === 'exempt' ? null : (int) $data['vat_rate'],
            'deductible_percent' => (int) $data['deductible_percent'],
            'notes' => $data['notes'] ?? null,
        ]);
        $cost->recompute();
    }

    /** @return array<string, mixed> */
    private function costRow(BusinessCost $c): array
    {
        return [
            'id' => $c->id,
            'description' => $c->description,
            'category' => $c->category,
            'category_label' => BusinessCost::CATEGORIES[$c->category] ?? $c->category,
            'kind' => $c->kind,
            'frequency' => $c->frequency,
            'incurred_on' => $c->incurred_on?->toDateString(),
            'starts_on' => $c->starts_on?->toDateString(),
            'ends_on' => $c->ends_on?->toDateString(),
            'amount' => Money::toInput($c->amount_cents),
            'vat_mode' => $c->vat_mode,
            'vat_rate' => $c->vat_rate,
            'deductible_percent' => $c->deductible_percent,
            'notes' => $c->notes,
            'net' => Money::format($c->net_cents),
            'vat' => Money::format($c->vat_cents),
            'total' => Money::format($c->total_cents),
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    private function period(Request $request, string $default = '12mesi'): array
    {
        $preset = (string) $request->query('periodo', $default);
        $today = CarbonImmutable::today();
        $parse = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::parse($v) : null;

        [$from, $to] = match ($preset) {
            'anno' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            'anno_scorso' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()->startOfDay()],
            'mese' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'personalizzato' => [$parse($request->query('dal')) ?? $today->subMonths(11)->startOfMonth(), $parse($request->query('al')) ?? $today],
            default => [$today->subMonths(11)->startOfMonth(), $today->endOfMonth()->startOfDay()],
        };
        if (! in_array($preset, ['anno', 'anno_scorso', 'mese', 'personalizzato'], true)) {
            $preset = '12mesi';
        }
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        // Al massimo tre anni per richiesta.
        if ($from->diffInMonths($to) > 35) {
            $from = $to->subMonths(35)->startOfMonth();
        }

        return [$from, $to, $preset];
    }

    private function moneyQuery(mixed $value): ?int
    {
        return is_string($value) && $value !== '' && Money::isValid($value) ? Money::parse($value) : null;
    }

    private function moneyRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! Money::isValid((string) $value) || (int) Money::parse((string) $value) <= 0) {
                $fail('Importo non valido: usa per esempio 1.200 oppure 80,50.');
            }
        };
    }
}
