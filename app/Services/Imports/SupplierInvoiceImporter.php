<?php

namespace App\Services\Imports;

use App\Enums\CostCategory;
use App\Enums\CostKind;
use App\Enums\DocumentKind;
use App\Enums\ImportStatus;
use App\Enums\VatMode;
use App\Models\CostEntry;
use App\Models\DocumentImport;
use App\Models\StockEntry;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use App\Services\Costs\CostService;
use App\Services\Suppliers\SupplierProductService;
use App\Support\Validation\ItalianIds;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conferma di una fattura fornitore: ogni riga scelta diventa una spesa «Ricambi» sul veicolo
 * della sua targa (con fornitore, data e IVA della fattura); le righe aggiornano la lista
 * prodotti del fornitore. Nulla viene registrato prima della conferma.
 */
class SupplierInvoiceImporter
{
    public function __construct(
        private readonly CostService $costs,
        private readonly SupplierProductService $products,
        private readonly AuditLogger $audit,
    ) {}

    /** Fornitore già in anagrafica con la stessa partita IVA o, in mancanza, la stessa ragione sociale. */
    public function supplierFor(?array $details): ?Supplier
    {
        $vat = ItalianIds::normalize($details['supplier']['vat_number'] ?? null);
        if ($vat !== null) {
            $bare = preg_replace('/^IT/', '', $vat);
            $found = Supplier::query()->whereIn('vat_number', [$bare, 'IT'.$bare])->orderBy('archived_at')->orderBy('id')->first();
            if ($found) {
                return $found;
            }
        }
        $name = trim((string) ($details['supplier']['name'] ?? ''));

        return $name === '' ? null : Supplier::query()->where('company_name', $name)->orderBy('id')->first();
    }

    /**
     * Veicolo di ogni targa della fattura: l'ingresso aperto se c'è, altrimenti l'ultimo (venduto).
     *
     * @return array<string, ?StockEntry> targa => ingresso
     */
    public function entriesForPlates(?array $details): array
    {
        $out = [];
        foreach (array_unique(array_filter(array_column($details['lines'] ?? [], 'plate'))) as $plate) {
            $vehicle = Vehicle::query()->where('plate_normalized', Vehicle::normalizeIdentifier($plate))->orderByDesc('id')->first();
            $out[$plate] = $vehicle?->stockEntries()->with('vehicle.make', 'vehicle.model')
                ->orderByRaw("commercial_status = 'sold'")->orderByDesc('id')->first();
        }

        return $out;
    }

    /** Altra fattura dello stesso fornitore, con lo stesso numero e la stessa data, già confermata. */
    public function alreadyConfirmed(DocumentImport $import): ?DocumentImport
    {
        $d = $import->details ?? [];
        if (empty($d['number']) || empty($d['date'])) {
            return null;
        }

        return DocumentImport::query()->where('kind', DocumentKind::SupplierInvoice->value)
            ->where('status', ImportStatus::Confirmed->value)->whereKeyNot($import->id)->get()
            ->first(fn (DocumentImport $o) => ($o->details['number'] ?? null) === $d['number'] && ($o->details['date'] ?? null) === $d['date']
                && ($o->details['supplier']['vat_number'] ?? null) === ($d['supplier']['vat_number'] ?? null));
    }

    /**
     * @param  array<int, int>  $assign  indice della riga => id dell'ingresso su cui registrarla (righe non presenti: nessuna spesa)
     * @return array{costs: int, vehicles: int, products_new: int, products_updated: int}
     */
    public function confirm(DocumentImport $import, ?int $supplierId, bool $createSupplier, array $assign, bool $saveProducts, User $by): array
    {
        return DB::transaction(function () use ($import, $supplierId, $createSupplier, $assign, $saveProducts, $by) {
            $locked = DocumentImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->kind !== DocumentKind::SupplierInvoice->value || $locked->status !== ImportStatus::NeedsReview) {
                throw new ImportException('Questa fattura non si può più confermare.');
            }
            $d = $locked->details ?? [];
            $lines = $d['lines'] ?? [];
            if ($lines === []) {
                throw new ImportException('Nella fattura non ci sono righe da registrare.');
            }

            $supplier = $supplierId ? Supplier::query()->findOrFail($supplierId) : null;
            if ($supplier === null) {
                if (! $createSupplier || empty($d['supplier']['name'])) {
                    throw new ImportException('Scegli il fornitore della fattura.');
                }
                $supplier = new Supplier;
                $supplier->fill(['company_name' => mb_substr($d['supplier']['name'], 0, 255), 'vat_number' => $d['supplier']['vat_number'] ?? null, 'country' => 'IT'])->save();
                $this->audit->log('supplier.created', $supplier, ['from_import' => $locked->id]);
            }

            $entries = StockEntry::query()->whereIn('id', array_unique(array_values($assign)))->get()->keyBy('id');
            $costs = 0;
            $touched = [];
            foreach ($assign as $index => $entryId) {
                $line = $lines[$index] ?? null;
                $entry = $entries[$entryId] ?? null;
                if ($line === null || $entry === null || (int) $line['amount_cents'] <= 0) {
                    continue;
                }
                $rate = (int) ($line['vat_rate_bp'] ?? 0);
                $this->costs->saveCost($entry, null, [
                    'category' => CostCategory::Parts->value,
                    'supplier_id' => $supplier->id,
                    'description' => $this->description($line, $d),
                    'incurred_on' => $d['date'] ?? null,
                    'kind' => CostKind::Actual->value,
                    'amount_cents' => (int) $line['amount_cents'],
                    'vat_mode' => $rate > 0 ? VatMode::PlusVat->value : VatMode::NoVat->value,
                    'vat_rate_bp' => $rate > 0 ? $rate : null,
                    'document_import_id' => $locked->id,
                ], $by);
                $costs++;
                $touched[$entry->id] = true;
            }

            $new = $updated = 0;
            if ($saveProducts) {
                foreach ($lines as $line) {
                    $this->products->recordPurchase($supplier, $line, $d['date'] ?? null, $by) ? $new++ : $updated++;
                }
            }

            $result = ['costs' => $costs, 'vehicles' => count($touched), 'products_new' => $new, 'products_updated' => $updated];
            $locked->forceFill([
                'status' => ImportStatus::Confirmed,
                'details' => [...$d, 'result' => [...$result, 'supplier_id' => $supplier->id, 'stock_entry_ids' => array_keys($touched)]],
                'confirmed_at' => now(),
                'confirmed_by' => $by->id,
            ])->save();
            $this->audit->log('import.invoice_confirmed', $locked, [...$result, 'supplier_id' => $supplier->id, 'number' => $d['number'] ?? null]);

            return $result;
        });
    }

    /** «ILFR5T11 · CANDELA NGK IRIDIO · 3 pz · fatt. 335 del 10/11/2026» */
    private function description(array $line, array $d): string
    {
        $qty = (string) ($line['quantity'] ?? '1');
        $parts = array_filter([
            $line['code'] ?? null,
            $line['description'] ?? null,
            $qty !== '1' ? trim($qty.' '.($line['unit'] ?? '')) : null,
            ! empty($d['number']) ? 'fatt. '.$d['number'].(! empty($d['date']) ? ' del '.date('d/m/Y', strtotime($d['date'])) : '') : null,
        ]);

        return mb_substr(implode(' · ', $parts), 0, 500);
    }

    /** Spese già registrate da questa fattura (per la pagina della fattura confermata). */
    public function registeredCosts(DocumentImport $import): Collection
    {
        return CostEntry::query()->with('stockEntry.vehicle.make', 'stockEntry.vehicle.model')->where('document_import_id', $import->id)->orderBy('id')->get();
    }
}
