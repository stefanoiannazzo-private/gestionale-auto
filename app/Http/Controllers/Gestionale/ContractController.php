<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Sale;
use App\Services\Audit\AuditLogger;
use App\Services\Contracts\ContractException;
use App\Services\Contracts\ContractService;
use App\Services\Vehicles\DocumentService;
use App\Support\Money;
use App\Support\Tenancy\TenantStorage;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Contratti di vendita (permesso sales.manage): elenco con filtri, voci economiche della
 * pratica, generazione del PDF, visualizzazione e caricamento della copia firmata.
 */
class ContractController extends Controller
{
    public function __construct(
        private readonly ContractService $contracts,
        private readonly DocumentService $documents,
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $from = $this->date($request->query('dal'));
        $to = $this->date($request->query('al'));

        $contracts = Contract::query()
            ->with(['sale.customer', 'sale.stockEntry.vehicle.make', 'sale.stockEntry.vehicle.model'])
            ->join('sales', 'sales.id', '=', 'contracts.sale_id')
            ->select('contracts.*')
            ->when($from, fn (Builder $b) => $b->whereRaw('COALESCE(sales.sale_date, DATE(contracts.generated_at)) >= ?', [$from]))
            ->when($to, fn (Builder $b) => $b->whereRaw('COALESCE(sales.sale_date, DATE(contracts.generated_at)) <= ?', [$to]))
            ->when($q !== '', fn (Builder $b) => $b->whereHas('sale', fn (Builder $s) => $s->where(fn (Builder $w) => $w
                ->whereHas('customer', fn (Builder $c) => $c->search($q))
                ->orWhereHas('stockEntry', fn (Builder $e) => $e->search($q)))))
            ->orderByRaw('COALESCE(sales.sale_date, DATE(contracts.generated_at)) DESC')->orderByDesc('contracts.id')
            ->paginate(25)->withQueryString()
            ->through(fn (Contract $c) => $this->row($c));

        return Inertia::render('Gestionale/Contracts/Index', [
            'contracts' => $contracts,
            'filters' => ['q' => $q, 'dal' => $from, 'al' => $to],
        ]);
    }

    public function updateTerms(Request $request, Sale $sale): RedirectResponse
    {
        $money = ['nullable', 'string', 'max:20', $this->moneyRule()];
        $data = $request->validate([
            'accessories' => ['nullable', 'array', 'max:30'],
            'accessories.*.description' => ['nullable', 'string', 'max:255'],
            'accessories.*.amount' => $money,
            'transfer_fee' => $money,
            'consulting' => $money,
            'trade_in_description' => ['nullable', 'string', 'max:255'],
            'trade_in_value' => $money,
            'deposit' => $money,
        ], [], [
            'accessories' => 'accessori', 'accessories.*.description' => 'descrizione accessorio',
            'accessories.*.amount' => 'importo accessorio', 'transfer_fee' => 'voltura', 'consulting' => 'consulenza',
            'trade_in_value' => 'valore permuta', 'deposit' => 'caparra',
        ]);

        // Righe accessori: quelle lasciate del tutto vuote si scartano; il totale va in accessories_cents.
        $items = [];
        foreach ($data['accessories'] ?? [] as $row) {
            $description = trim((string) ($row['description'] ?? ''));
            $cents = Money::parse(isset($row['amount']) ? (string) $row['amount'] : null);
            if ($description === '' && $cents === null) {
                continue;
            }
            $items[] = ['description' => $description !== '' ? $description : null, 'cents' => $cents];
        }
        $accessoriesCents = $items === [] ? null : array_sum(array_map(fn (array $i) => (int) $i['cents'], $items));

        try {
            $this->contracts->updateTerms($sale, [
                'accessory_items' => $items === [] ? null : $items,
                'accessories_cents' => $accessoriesCents,
                'transfer_fee_cents' => Money::parse($data['transfer_fee'] ?? null),
                'consulting_cents' => Money::parse($data['consulting'] ?? null),
                'trade_in_description' => $data['trade_in_description'] ?? null,
                'trade_in_value_cents' => Money::parse($data['trade_in_value'] ?? null),
                'deposit_cents' => Money::parse($data['deposit'] ?? null),
            ], $request->user());
        } catch (ContractException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Voci del contratto salvate.');
    }

    public function generate(Request $request, Sale $sale): RedirectResponse
    {
        try {
            $contract = $this->contracts->generate($sale, $request->user());
        } catch (ContractException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $contract->wasRecentlyCreated
            ? 'Contratto generato: scaricalo, fallo firmare e carica qui la copia firmata.'
            : 'Contratto rigenerato con i dati aggiornati.');
    }

    public function show(Request $request, Sale $sale, string $kind): StreamedResponse
    {
        $contract = $sale->contract;
        $id = $kind === 'firmato' ? $contract?->signed_document_id : $contract?->document_id;
        $document = $id ? Document::query()->where('sale_id', $sale->id)->find($id) : null;
        $path = $document ? $this->documents->pathFor($document) : null;
        abort_if($path === null, 404);
        $this->audit->log('document.downloaded', $sale, ['document_id' => $document->id]);

        $disposition = $request->boolean('scarica') ? 'attachment' : 'inline';
        $name = str_replace(['"', '\\'], '', $document->original_name);

        return $this->storage->disk()->response($path, $document->original_name, [
            'Content-Type' => $document->mime,
            'Content-Disposition' => $disposition.'; filename="'.$name.'"; filename*=UTF-8\'\''.rawurlencode($document->original_name),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadSigned(Request $request, Sale $sale): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimetypes:'.implode(',', config('vehicles.documents.mimes')), 'max:'.config('vehicles.documents.max_kb')],
        ], [
            'file.required' => 'Scegli il file del contratto firmato.',
            'file.mimetypes' => 'Formato non ammesso: carica PDF, JPEG o PNG.',
            'file.max' => 'Il file supera la dimensione massima consentita.',
        ]);

        try {
            $this->contracts->uploadSigned($sale, $request->file('file'), $request->user());
        } catch (ContractException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Contratto firmato salvato.');
    }

    public function removeSigned(Sale $sale): RedirectResponse
    {
        $this->contracts->removeSigned($sale);

        return back()->with('status', 'Copia firmata rimossa: ora puoi correggere e rigenerare il contratto.');
    }

    /** @return array<string, mixed> */
    private function row(Contract $c): array
    {
        $s = $c->sale;
        $base = route('gestionale.sales.show', $s, false).'/contratto';

        return [
            'id' => $c->id,
            'sale_id' => $s->id,
            'customer' => ['id' => $s->customer_id, 'name' => $s->customerName()],
            'vehicle' => ['id' => $s->stock_entry_id, 'title' => $s->vehicleTitle(), 'plate' => $s->snapshot['vehicle']['plate'] ?? $s->stockEntry?->vehicle?->plate],
            'sale_date' => ($s->sale_date ?? $c->generated_at)?->toDateString(),
            'total' => Money::format($s->listingTotalCents()),
            'signed' => $c->isSigned(),
            'view_url' => $c->signed_document_id ? $base.'/firmato' : ($c->document_id ? $base.'/generato' : null),
        ];
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : null;
    }

    private function moneyRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($value === null || $value === '') {
                return;
            }
            if (! Money::isValid((string) $value) || (int) Money::parse((string) $value) < 0) {
                $fail('Importo non valido: usa per esempio 350 oppure 350,50.');
            }
        };
    }
}
