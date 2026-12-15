<?php

namespace App\Services\Imports;

use App\Enums\CostCategory;
use App\Enums\CostKind;
use App\Enums\ImportStatus;
use App\Enums\VatMode;
use App\Jobs\ProcessDocumentImport;
use App\Models\CostEntry;
use App\Models\DocumentImport;
use App\Models\StockEntry;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use App\Services\Costs\CostService;
use App\Services\Imports\Parsers\PurchaseDocumentParser;
use App\Services\Vehicles\DocumentService;
use App\Services\Vehicles\VehicleService;
use App\Support\Tenancy\TenantStorage;
use App\Support\Validation\ItalianIds;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Importazione assistita: caricamento privato → lettura in coda → revisione → conferma esplicita.
 * Nessuna scheda viene creata o modificata prima della conferma; nessun valore viene inventato.
 */
class DocumentImportService
{
    /** Campi proponibili, nell'ordine della revisione. */
    public const FIELDS = ['type', 'make', 'model', 'version', 'plate', 'vin', 'registration_year', 'registration_month', 'mileage_km', 'purchase_date', 'purchase_price_cents'];

    public const ECONOMIC_FIELDS = ['purchase_date', 'purchase_price_cents'];

    public function __construct(
        private readonly TenantStorage $storage,
        private readonly TextExtractor $extractor,
        private readonly VehicleService $vehicles,
        private readonly DocumentService $documents,
        private readonly AuditLogger $audit,
        private readonly CostService $costs,
    ) {}

    public function upload(UploadedFile $file, User $by): DocumentImport
    {
        $mime = (string) $file->getMimeType(); // tipo rilevato dal contenuto
        $ext = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
        $path = $this->storage->put('imports/'.Str::uuid()->toString().'.'.$ext, file_get_contents($file->getRealPath()));

        try {
            $import = DB::transaction(function () use ($file, $by, $path, $mime) {
                $import = new DocumentImport;
                $import->forceFill([
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $mime,
                    'size' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'created_by' => $by->id,
                ])->save();
                $this->audit->log('import.uploaded', $import);

                return $import;
            });
        } catch (Throwable $e) {
            $this->storage->disk()->delete($path);
            throw $e;
        }

        ProcessDocumentImport::dispatch($import->id);

        return $import;
    }

    /** Lettura del documento (dal job). Un errore spiegabile lascia l'importazione compilabile a mano. */
    public function process(DocumentImport $import): void
    {
        $import = DB::transaction(function () use ($import) {
            $locked = DocumentImport::query()->whereKey($import->id)->lockForUpdate()->first();
            if ($locked === null || ! in_array($locked->status, [ImportStatus::Queued, ImportStatus::Failed], true)) {
                return null; // già letta, confermata o scartata: nessuna doppia elaborazione
            }
            $locked->status = ImportStatus::Processing;
            $locked->attempts++;
            $locked->save();

            return $locked;
        });
        if ($import === null) {
            return;
        }

        $warnings = [];
        $same = DocumentImport::query()->where('sha256', $import->sha256)->whereKeyNot($import->id)
            ->where('status', '<>', ImportStatus::Discarded->value)->orderBy('id')->first();
        if ($same) {
            $warnings[] = "Lo stesso file è già stato caricato (importazione n. {$same->id}).";
        }

        try {
            $this->store($import, $this->extractor->extract($this->storage->disk()->path($import->path), $import->mime), $warnings);
        } catch (ImportException $e) {
            $this->fail($import, $e->getMessage(), $warnings);
        } catch (Throwable $e) {
            report($e);
            $this->fail($import, 'Errore imprevisto durante la lettura. Puoi riprovare o inserire i dati a mano.', $warnings);
        }
    }

    /**
     * Testo ricavato dalla scansione nel browser di chi carica (il server non ha l'OCR): il
     * documento non lascia il gestionale, al server arriva solo il testo, interpretato come gli altri.
     */
    public function processBrowserText(DocumentImport $import, string $text): void
    {
        DB::transaction(function () use ($import, $text) {
            $locked = DocumentImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [ImportStatus::Failed, ImportStatus::NeedsReview], true)) {
                throw new ImportException('Questa importazione non si può più rileggere.');
            }
            $clean = trim(preg_replace('/[ \t\x{00A0}]{2,}/u', ' ', str_replace(["\r\n", "\r"], "\n", $text)) ?? $text);
            if (mb_strlen($clean) < config('imports.min_text_chars')) {
                throw new ImportException('Dalla scansione non si legge abbastanza testo: inserisci i dati a mano.');
            }
            $this->store($locked, new ExtractedText($clean, 'ocr_browser', ['Testo ottenuto dalla scansione: controlla con attenzione ogni valore.']), []);
            $this->audit->log('import.read_in_browser', $locked);
        });
    }

    /** @param  list<string>  $warnings */
    private function store(DocumentImport $import, ExtractedText $text, array $warnings): void
    {
        $parser = $this->parserFor($text->text);
        $parsed = $parser->parse($text->text);
        $fields = [];
        foreach ($parsed->fields as $key => $value) {
            if (in_array($key, self::FIELDS, true)) {
                $fields[$key] = ['value' => $value, 'source' => 'document'];
            }
        }

        $import->forceFill([
            'status' => ImportStatus::NeedsReview,
            'text_source' => $text->source,
            'extracted_text' => $text->text,
            'parser' => $parser->name(),
            'fields' => $fields,
            'details' => $parsed->details,
            'warnings' => [...$warnings, ...$text->warnings, ...$parsed->warnings],
            'error' => null,
            'processed_at' => now(),
        ])->save();
    }

    public function retry(DocumentImport $import): void
    {
        if ($import->status !== ImportStatus::Failed) {
            throw new ImportException('Si può ritentare solo una lettura non riuscita.');
        }
        ProcessDocumentImport::dispatch($import->id);
    }

    /**
     * Veicoli già presenti con lo stesso telaio (certo) o la stessa targa (possibile).
     *
     * @return list<array{vehicle: Vehicle, open_entry: ?StockEntry, by: string}>
     */
    public function matches(?string $vin, ?string $plate): array
    {
        $found = [];
        if ($vin && ($v = $this->vehicles->vehicleWithVin($vin, null))) {
            $found[$v->id] = ['vehicle' => $v, 'by' => 'telaio'];
        }
        $plateN = Vehicle::normalizeIdentifier($plate);
        if ($plateN !== null) {
            foreach (Vehicle::query()->where('plate_normalized', $plateN)->limit(5)->get() as $v) {
                $found[$v->id] ??= ['vehicle' => $v, 'by' => 'targa'];
            }
        }

        return array_values(array_map(fn ($m) => [
            ...$m,
            'open_entry' => $m['vehicle']->stockEntries()->where('commercial_status', '<>', 'sold')->orderByDesc('id')->first(),
        ], $found));
    }

    /**
     * Conferma esplicita. Modalità:
     * - new: nuovo veicolo e nuovo ingresso (bozza);
     * - new_cycle: nuovo ingresso di un veicolo già noto e venduto;
     * - update: completa l'ingresso aperto di un veicolo già noto, solo con i campi scelti.
     *
     * @param  array<string, mixed>  $values  valori rivisti dall'utente
     * @param  list<string>  $apply  per new_cycle/update: i campi da scrivere sulla scheda esistente
     */
    public function confirm(DocumentImport $import, array $values, string $mode, ?int $targetId, array $apply, bool $ignorePlateMatch, User $by, bool $withEconomics, bool $addFees = false): StockEntry
    {
        if (! $withEconomics) {
            $values = array_diff_key($values, array_flip(self::ECONOMIC_FIELDS));
            $apply = array_values(array_diff($apply, self::ECONOMIC_FIELDS));
        }
        $values = array_filter(array_intersect_key($values, array_flip(self::FIELDS)), fn ($v) => $v !== null && $v !== '');

        $result = DB::transaction(function () use ($import, $values, $mode, $targetId, $apply, $ignorePlateMatch, $by, $withEconomics, $addFees) {
            $locked = DocumentImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->isOpen()) {
                throw new ImportException('Questa importazione è già stata confermata o scartata.');
            }

            $entry = match ($mode) {
                'new' => $this->createNew($values, $ignorePlateMatch, $by, $withEconomics),
                'new_cycle' => $this->newCycle($targetId, $values, $apply, $by, $withEconomics),
                'update' => $this->updateOpen($targetId, $values, $apply, $by, $withEconomics),
                default => throw new ImportException('Scegli come usare i dati del documento.'),
            };
            $fees = $addFees && $withEconomics ? $this->addFees($entry, $locked, $values['purchase_date'] ?? null, $by) : 0;

            $locked->forceFill([
                'status' => ImportStatus::Confirmed,
                'stock_entry_id' => $entry->id,
                'confirmed_at' => now(),
                'confirmed_by' => $by->id,
            ])->save();
            $this->audit->log('import.confirmed', $locked, ['mode' => $mode, 'stock_entry_id' => $entry->id, 'fields' => array_keys($mode === 'new' ? $values : array_intersect_key($values, array_flip($apply))), 'fees_added' => $fees]);

            return [$locked, $entry];
        });

        [$locked, $entry] = $result;
        // Il file diventa documento d'acquisto dell'ingresso (copia separata: l'importazione resta consultabile).
        $doc = $this->documents->attachStored($entry, $locked->path, $locked->original_name, $locked->mime, 'Importato dal documento di acquisto', $by);
        $locked->forceFill(['document_id' => $doc->id])->save();

        return $entry;
    }

    /** Commissioni del contratto (es. AUTO1) come spese del veicolo; una commissione già registrata non si duplica. */
    private function addFees(StockEntry $entry, DocumentImport $import, ?string $date, User $by): int
    {
        $details = $import->details ?? [];
        $fees = array_values(array_filter($details['fees'] ?? [], fn ($f) => ($f['amount_cents'] ?? null) !== null && $f['amount_cents'] > 0));
        if ($fees === []) {
            return 0;
        }
        $supplier = $this->supplierFor($details['supplier'] ?? null, $by);
        $order = $details['order_number'] ?? null;
        $added = 0;
        foreach ($fees as $fee) {
            $description = mb_substr('AUTO1 – '.$fee['description'].($order ? " (ordine {$order})" : ''), 0, 500);
            $exists = CostEntry::query()->where('stock_entry_id', $entry->id)->where('description', $description)
                ->where('amount_entered_cents', $fee['amount_cents'])->exists();
            if ($exists) {
                continue;
            }
            // Codice IVA «I»: inversione contabile, l'IVA si integra e si detrae; costo senza IVA.
            $this->costs->saveCost($entry, null, [
                'category' => CostCategory::Other->value,
                'supplier_id' => $supplier?->id,
                'description' => $description,
                'incurred_on' => $date,
                'kind' => CostKind::Actual->value,
                'amount_cents' => (int) $fee['amount_cents'],
                'vat_mode' => VatMode::NoVat->value,
                'vat_rate_bp' => null,
            ], $by);
            $added++;
        }

        return $added;
    }

    /** @param  array{name?: string, vat_number?: string}|null  $data */
    private function supplierFor(?array $data, User $by): ?Supplier
    {
        if (empty($data['name'])) {
            return null;
        }
        $vat = ItalianIds::normalize($data['vat_number'] ?? null);
        $bare = $vat !== null ? preg_replace('/^IT/', '', $vat) : null;
        $found = Supplier::query()
            ->where(fn ($q) => $q->when($vat, fn ($w) => $w->whereIn('vat_number', [$vat, $bare]))
                ->orWhere('company_name', $data['name']))
            ->orderBy('id')->first();
        if ($found) {
            return $found;
        }
        $supplier = new Supplier(['company_name' => $data['name'], 'vat_number' => $vat, 'country' => 'IT', 'notes' => 'Creato dall\'importazione del contratto di acquisto.']);
        $supplier->created_by = $by->id;
        $supplier->save();
        $this->audit->log('supplier.created', $supplier);

        return $supplier;
    }

    public function discard(DocumentImport $import): void
    {
        DB::transaction(function () use ($import) {
            $locked = DocumentImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [ImportStatus::NeedsReview, ImportStatus::Failed, ImportStatus::Queued], true)) {
                throw new ImportException('Questa importazione non si può più scartare.');
            }
            $locked->forceFill(['status' => ImportStatus::Discarded, 'extracted_text' => null, 'fields' => null, 'details' => null])->save();
            $this->audit->log('import.discarded', $locked);
        });
        // Scartata: il file non serve più e non si conservano dati personali inutili.
        if ($this->storage->owns($import->path)) {
            $this->storage->disk()->delete($import->path);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function createNew(array $values, bool $ignorePlateMatch, User $by, bool $withEconomics): StockEntry
    {
        if (empty($values['type']) || empty($values['make'])) {
            throw new ImportException('Per creare la scheda servono almeno tipo di veicolo e marca.');
        }
        if (! empty($values['vin']) && $this->vehicles->vehicleWithVin($values['vin'], null)) {
            throw new ImportException('Esiste già un veicolo con questo telaio: scegli di aggiornare quella scheda o di aprire un nuovo ingresso.');
        }
        if (! empty($values['plate']) && $this->vehicles->possibleDuplicates($values['plate'], null) !== [] && ! $ignorePlateMatch) {
            throw new ImportException('Esiste già un veicolo con questa targa: conferma che è un veicolo diverso oppure usa la scheda esistente.');
        }

        return $this->vehicles->save(null, $values, $by, $withEconomics)['entry'];
    }

    /** @param  array<string, mixed>  $values @param  list<string>  $apply */
    private function newCycle(?int $vehicleId, array $values, array $apply, User $by, bool $withEconomics): StockEntry
    {
        $vehicle = Vehicle::query()->findOrFail($vehicleId);
        $entry = $this->vehicles->newCycle($vehicle, $by);

        return $this->applyTo($entry->refresh(), $values, $apply, $by, $withEconomics);
    }

    /** @param  array<string, mixed>  $values @param  list<string>  $apply */
    private function updateOpen(?int $entryId, array $values, array $apply, User $by, bool $withEconomics): StockEntry
    {
        $entry = StockEntry::query()->findOrFail($entryId);
        if (! $entry->isOpen()) {
            throw new ImportException('Questo ingresso è chiuso (veicolo venduto): apri un nuovo ingresso.');
        }

        return $this->applyTo($entry, $values, $apply, $by, $withEconomics);
    }

    /** Scrive sulla scheda esistente solo i campi scelti; gli altri restano come sono. */
    private function applyTo(StockEntry $entry, array $values, array $apply, User $by, bool $withEconomics): StockEntry
    {
        $vehicle = $entry->vehicle;
        $chosen = array_intersect_key($values, array_flip($apply));
        if (! empty($chosen['vin']) && $this->vehicles->vehicleWithVin($chosen['vin'], $vehicle->id)) {
            throw new ImportException('Il telaio indicato appartiene a un altro veicolo.');
        }
        $data = [
            'type' => $vehicle->type->value,
            'make' => $vehicle->make?->name,
            'model' => $vehicle->model?->name,
            ...$chosen,
        ];

        return $this->vehicles->save($entry, $data, $by, $withEconomics)['entry'];
    }

    private function parserFor(string $text): PurchaseDocumentParser
    {
        foreach (config('imports.parsers') as $class) {
            $parser = app($class);
            if ($parser->supports($text)) {
                return $parser;
            }
        }
        throw new ImportException('Nessun interprete disponibile per questo documento.');
    }

    /** @param  list<string>  $warnings */
    private function fail(DocumentImport $import, string $message, array $warnings): void
    {
        $import->forceFill([
            'status' => ImportStatus::Failed,
            'error' => $message,
            'fields' => $import->fields ?? [],
            'warnings' => $warnings,
            'processed_at' => now(),
        ])->save();
    }
}
