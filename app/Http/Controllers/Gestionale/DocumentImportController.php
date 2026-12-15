<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\ImportStatus;
use App\Enums\Permission;
use App\Enums\VehicleType;
use App\Http\Controllers\Controller;
use App\Models\DocumentImport;
use App\Models\StockEntry;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use App\Services\Imports\DocumentImportService;
use App\Services\Imports\ImportException;
use App\Services\Imports\Ocr\OcrEngine;
use App\Services\Vehicles\MakeCatalog;
use App\Support\Money;
use App\Support\Tenancy\TenantStorage;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentImportController extends Controller
{
    private const LABELS = [
        'type' => 'Tipo', 'make' => 'Marca', 'model' => 'Modello', 'version' => 'Versione', 'plate' => 'Targa', 'vin' => 'Telaio',
        'registration_year' => 'Anno immatricolazione', 'registration_month' => 'Mese immatricolazione', 'mileage_km' => 'Chilometri',
        'purchase_date' => 'Data di acquisto', 'purchase_price_cents' => 'Prezzo di acquisto',
    ];

    public function __construct(
        private readonly DocumentImportService $imports,
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
        private readonly MakeCatalog $catalog,
    ) {}

    public function index(Request $request): Response
    {
        $status = $request->query('stato');
        $imports = DocumentImport::query()->with(['creator', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])
            ->when(in_array($status, array_column(ImportStatus::cases(), 'value'), true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("FIELD(status, 'needs_review', 'failed', 'processing', 'queued', 'confirmed', 'discarded')")
            ->orderByDesc('id')->paginate(25)->withQueryString()
            ->through(fn (DocumentImport $i) => [
                'id' => $i->id,
                'status' => $i->status->value,
                'status_label' => $i->status->label(),
                'original_name' => $i->original_name,
                'created_at' => $i->created_at?->toIso8601String(),
                'created_by' => $i->creator?->name,
                'found' => count($i->fields ?? []),
                'vehicle' => $i->stockEntry ? ['id' => $i->stockEntry->id, 'title' => $i->stockEntry->displayTitle()] : null,
            ]);

        return Inertia::render('Gestionale/Imports/Index', [
            'imports' => $imports,
            'filters' => ['stato' => $status],
            'statusOptions' => ImportStatus::options(),
            'ocrActive' => app(OcrEngine::class)->name() !== 'none',
            'limits' => ['max_mb' => round(config('imports.max_kb') / 1024, 1), 'formats' => 'PDF, JPEG, PNG'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'mimetypes:'.implode(',', config('imports.mimes')), 'max:'.config('imports.max_kb')],
        ], [
            'files.required' => 'Scegli almeno un documento.',
            'files.*.mimetypes' => 'Formato non ammesso: carica PDF, JPEG o PNG.',
            'files.*.max' => 'Il file supera la dimensione massima consentita.',
        ]);

        $created = [];
        foreach ($request->file('files') as $file) {
            $created[] = $this->imports->upload($file, $request->user());
        }

        if (count($created) === 1) {
            return redirect()->route('gestionale.imports.show', $created[0])->with('status', 'Documento caricato: la lettura è in corso.');
        }

        return redirect()->route('gestionale.imports.index')->with('status', count($created).' documenti caricati: la lettura è in corso.');
    }

    public function show(Request $request, DocumentImport $import): Response
    {
        $user = $request->user();
        $economics = $user->hasPermission(Permission::EconomicsView);
        $import->load(['creator', 'confirmer', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model']);

        $fields = [];
        foreach (DocumentImportService::FIELDS as $key) {
            if (! $economics && in_array($key, DocumentImportService::ECONOMIC_FIELDS, true)) {
                continue;
            }
            $raw = $import->fields[$key] ?? null;
            $value = $raw['value'] ?? null;
            $fields[] = [
                'key' => $key === 'purchase_price_cents' ? 'purchase_price' : $key,
                'label' => self::LABELS[$key],
                'value' => $value === null ? '' : ($key === 'purchase_price_cents' ? Money::toInput((int) $value) : (string) $value),
                'from_document' => $raw !== null,
            ];
        }

        $proposed = fn (string $k) => isset($import->fields[$k]['value']) ? (string) $import->fields[$k]['value'] : null;
        $matches = $import->status->isOpen() ? array_map(fn (array $m) => [
            'vehicle_id' => $m['vehicle']->id,
            'by' => $m['by'],
            'title' => $m['open_entry']?->displayTitle() ?? trim($m['vehicle']->name()),
            'open_entry_id' => $m['open_entry']?->id,
            'current' => $this->current($m['vehicle'], $m['open_entry'], $economics),
        ], $this->imports->matches($proposed('vin'), $proposed('plate'))) : [];

        return Inertia::render('Gestionale/Imports/Show', [
            'import' => [
                'id' => $import->id,
                'status' => $import->status->value,
                'status_label' => $import->status->label(),
                'open' => $import->status->isOpen(),
                'original_name' => $import->original_name,
                'mime' => $import->mime,
                'file_url' => route('gestionale.imports.file', $import, false),
                'text_source' => $import->text_source,
                'parser' => $import->parser,
                'extracted_text' => $import->extracted_text,
                'warnings' => $import->warnings ?? [],
                'details' => $this->details($import->details, $economics),
                // Scansione senza OCR sul server: si può leggere nel browser di chi la sta guardando.
                'can_read_in_browser' => $import->status->isOpen() && ! in_array($import->status, [ImportStatus::Queued, ImportStatus::Processing], true)
                    && ! in_array($import->text_source, ['pdf_text', 'ocr_browser'], true) && app(OcrEngine::class)->name() === 'none',
                'error' => $import->error,
                'created_at' => $import->created_at?->toIso8601String(),
                'created_by' => $import->creator?->name,
                'confirmed_at' => $import->confirmed_at?->toIso8601String(),
                'confirmed_by' => $import->confirmer?->name,
                'vehicle' => $import->stockEntry ? ['id' => $import->stockEntry->id, 'title' => $import->stockEntry->displayTitle()] : null,
            ],
            'fields' => $fields,
            'matches' => $matches,
            'types' => VehicleType::options(),
            'catalog' => $this->catalog->forForm(),
            'canEconomics' => $economics,
        ]);
    }

    public function file(DocumentImport $import): StreamedResponse
    {
        abort_unless($this->storage->owns($import->path) && $this->storage->disk()->exists($import->path), 404);
        $this->audit->log('import.viewed', $import);

        return $this->storage->disk()->response($import->path, $import->original_name, [
            'Content-Type' => $import->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public function retry(DocumentImport $import): RedirectResponse
    {
        try {
            $this->imports->retry($import);
        } catch (ImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Nuovo tentativo di lettura avviato.');
    }

    public function confirm(Request $request, DocumentImport $import): RedirectResponse
    {
        $user = $request->user();
        $economics = $user->hasPermission(Permission::EconomicsView);
        $identifier = ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 .\-\/]+$/'];
        $data = $request->validate([
            'mode' => ['required', Rule::in(['new', 'new_cycle', 'update'])],
            'target_id' => ['nullable', 'required_unless:mode,new', 'integer'],
            'apply' => ['array'],
            'apply.*' => ['string', Rule::in([...DocumentImportService::FIELDS, 'purchase_price'])],
            'ignore_plate_match' => ['boolean'],
            'add_fees' => ['boolean'],
            'type' => ['nullable', 'required_if:mode,new', Rule::enum(VehicleType::class)],
            'make' => ['nullable', 'required_if:mode,new', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'version' => ['nullable', 'string', 'max:120'],
            'plate' => [...$identifier, 'max:20'],
            'vin' => $identifier,
            'registration_year' => ['nullable', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'registration_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'mileage_km' => ['nullable', 'integer', 'min:0', 'max:3000000'],
            'purchase_date' => ['nullable', 'date', 'before_or_equal:today'],
            'purchase_price' => ['nullable', 'string', 'max:20', $this->moneyRule()],
        ], [
            'type.required_if' => 'Indica il tipo di veicolo.',
            'make.required_if' => 'Indica la marca.',
            'target_id.required_unless' => 'Scegli la scheda esistente da usare.',
            'purchase_date.before_or_equal' => 'La data di acquisto non può essere futura.',
        ], ['make' => 'marca', 'plate' => 'targa', 'vin' => 'telaio', 'registration_year' => 'anno di immatricolazione', 'mileage_km' => 'chilometri']);

        $values = $data;
        $values['purchase_price_cents'] = isset($data['purchase_price']) && $data['purchase_price'] !== '' ? (int) Money::parse($data['purchase_price']) : null;
        $apply = array_map(fn ($k) => $k === 'purchase_price' ? 'purchase_price_cents' : $k, $data['apply'] ?? []);

        try {
            $entry = $this->imports->confirm($import, $values, $data['mode'], $data['target_id'] ?? null, $apply, (bool) ($data['ignore_plate_match'] ?? false), $user, $economics, (bool) ($data['add_fees'] ?? false));
        } catch (ImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('gestionale.vehicles.show', $entry)
            ->with('status', 'Dati confermati. La scheda resta in bozza: completala e rendila pronta quando vuoi. Il documento è tra i documenti d\'acquisto.');
    }

    /** Testo ricavato nel browser da una scansione (il server non ha l'OCR). */
    public function readText(Request $request, DocumentImport $import): RedirectResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:100000']], ['text.required' => 'Dalla scansione non è uscito testo.']);
        try {
            $this->imports->processBrowserText($import, $data['text']);
        } catch (ImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Scansione letta: controlla i dati proposti.');
    }

    public function discard(DocumentImport $import): RedirectResponse
    {
        try {
            $this->imports->discard($import);
        } catch (ImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('gestionale.imports.index')->with('status', 'Importazione scartata: il file è stato eliminato.');
    }

    /**
     * Riepilogo del contratto (fornitore, ordine, righe). Gli importi solo a chi vede i dati economici.
     *
     * @param  array<string, mixed>|null  $d
     * @return array<string, mixed>|null
     */
    private function details(?array $d, bool $economics): ?array
    {
        if ($d === null) {
            return null;
        }
        $money = fn ($c) => $economics && $c !== null ? number_format(((int) $c) / 100, 2, ',', '.') : null;

        return [
            'title' => (string) ($d['title'] ?? 'Contratto di acquisto'),
            'supplier' => $d['supplier']['name'] ?? null,
            'supplier_vat' => $d['supplier']['vat_number'] ?? null,
            'order_number' => $d['order_number'] ?? null,
            'stock_id' => $d['stock_id'] ?? null,
            'margin_scheme' => ($d['vehicle_vat_key'] ?? null) === 'M',
            'vehicle' => $money($d['vehicle_cents'] ?? null),
            'fees' => $economics ? array_map(fn ($f) => ['description' => (string) $f['description'], 'amount' => $money($f['amount_cents'] ?? null), 'reverse_charge' => ($f['vat_key'] ?? null) === 'I'], $d['fees'] ?? []) : [],
            'fees_total' => $money($d['fees_cents'] ?? null),
            'total' => $money($d['total_cents'] ?? null),
            'fees_addable' => $economics && array_filter($d['fees'] ?? [], fn ($f) => ($f['amount_cents'] ?? 0) > 0) !== [],
        ];
    }

    /** @return array<string, string> valori attuali della scheda esistente, per il confronto */
    private function current(Vehicle $v, ?StockEntry $entry, bool $economics): array
    {
        $out = [
            'type' => $v->type->value,
            'make' => (string) $v->make?->name,
            'model' => (string) $v->model?->name,
            'version' => (string) $v->version,
            'plate' => (string) $v->plate,
            'vin' => (string) $v->vin,
            'registration_year' => (string) $v->registration_year,
            'registration_month' => (string) $v->registration_month,
            'mileage_km' => (string) $entry?->mileage_km,
        ];
        if ($economics) {
            $out['purchase_date'] = (string) $entry?->purchase_date?->toDateString();
            $out['purchase_price'] = $entry?->purchase_price_cents !== null ? Money::toInput($entry->purchase_price_cents) : '';
        }

        return $out;
    }

    private function moneyRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($value !== null && $value !== '' && ! Money::isValid((string) $value)) {
                $fail('Importo non valido: usa per esempio 12.500 oppure 12500,50.');
            }
        };
    }
}
