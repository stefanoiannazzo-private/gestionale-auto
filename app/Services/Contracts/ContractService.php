<?php

namespace App\Services\Contracts;

use App\Enums\DocumentCategory;
use App\Enums\SaleStatus;
use App\Models\ConditionReport;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Sale;
use App\Models\StockEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Vehicles\DocumentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stato d'uso (scheda veicolo) e contratto (pratica). Ogni salvataggio dello stato d'uso
 * rigenera il suo PDF tra i documenti del veicolo; il contratto unisce proposta d'acquisto e
 * stato d'uso e, una volta caricata la copia firmata, non si rigenera più.
 */
class ContractService
{
    public function __construct(
        private readonly ContractDocuments $pdf,
        private readonly DocumentService $documents,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function saveConditionReport(StockEntry $entry, array $data, User $by): ConditionReport
    {
        $report = ConditionReport::query()->where('stock_entry_id', $entry->id)->first() ?? new ConditionReport;
        $report->stock_entry_id = $entry->id;
        $report->fill($data);
        $report->updated_by = $by->id;
        $report->save();

        $bytes = $this->pdf->conditionReportPdf($entry, $report);
        $old = Document::query()->where('stock_entry_id', $entry->id)->where('category', DocumentCategory::ConditionReport->value)->get();
        $this->documents->storeGenerated($entry, $bytes, 'Stato d\'uso '.$this->slug($entry).'.pdf', DocumentCategory::ConditionReport, 'Stato d\'uso del veicolo', $by);
        foreach ($old as $doc) {
            $this->documents->delete($entry, $doc);
        }
        $this->audit->log('condition_report.saved', $entry, ['report_id' => $report->id]);

        return $report;
    }

    public function conditionReportDocument(StockEntry $entry): ?Document
    {
        return Document::query()->where('stock_entry_id', $entry->id)->where('category', DocumentCategory::ConditionReport->value)->latest('id')->first();
    }

    /** @param array<string, mixed> $terms */
    public function updateTerms(Sale $sale, array $terms, User $by): void
    {
        $this->assertEditable($sale);
        $sale->forceFill(array_intersect_key($terms, array_flip(Sale::CONTRACT_TERMS)));
        if (! $sale->isDirty()) {
            return;
        }
        $fields = array_keys($sale->getDirty());
        $sale->save();
        $this->audit->log('contract.terms_updated', $sale, ['fields' => $fields]);
    }

    public function generate(Sale $sale, User $by): Contract
    {
        $this->assertEditable($sale);
        $sale->loadMissing(['customer.addresses', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model']);
        $missing = array_keys(array_filter([
            'prezzo di vendita' => ! $sale->final_price_cents,
            'stato d\'uso del veicolo (da compilare nella scheda veicolo)' => ! $sale->stockEntry->conditionReport,
        ]));
        if ($missing !== []) {
            throw new ContractException('Per generare il contratto serve: '.implode(', ', $missing).'.');
        }
        if ($sale->contractTotalCents() < 0) {
            throw new ContractException('Il valore della permuta supera il totale: controlla gli importi.');
        }

        $bytes = $this->pdf->contractPdf($sale, $sale->stockEntry->conditionReport);

        return DB::transaction(function () use ($sale, $bytes, $by) {
            $contract = Contract::query()->where('sale_id', $sale->id)->lockForUpdate()->first() ?? new Contract;
            $previous = $contract->document_id ? Document::query()->find($contract->document_id) : null;
            $doc = $this->documents->storeGenerated($sale, $bytes, 'Contratto '.$this->slug($sale->stockEntry).' '.Str::slug($sale->customer->displayName()).'.pdf', DocumentCategory::Contract, 'Contratto da firmare', $by);

            $contract->sale_id = $sale->id;
            $contract->total_cents = $sale->contractTotalCents();
            $contract->listing_total_cents = $sale->listingTotalCents();
            $contract->document_id = $doc->id;
            $contract->generated_at = now();
            $contract->generated_by = $by->id;
            $contract->save();

            if ($previous) {
                $this->documents->delete($sale, $previous);
            }
            $this->audit->log('contract.generated', $sale, ['contract_id' => $contract->id]);

            return $contract;
        });
    }

    public function uploadSigned(Sale $sale, UploadedFile $file, User $by): Contract
    {
        $contract = Contract::query()->where('sale_id', $sale->id)->first();
        if ($contract === null) {
            throw new ContractException('Genera prima il contratto, poi carica la copia firmata.');
        }
        if ($sale->status === SaleStatus::Cancelled) {
            throw new ContractException('La pratica è annullata.');
        }

        return DB::transaction(function () use ($sale, $contract, $file, $by) {
            $previous = $contract->signed_document_id ? Document::query()->find($contract->signed_document_id) : null;
            $doc = $this->documents->uploadToSale($sale, $file, 'Contratto firmato', $by, DocumentCategory::ContractSigned);
            $contract->signed_document_id = $doc->id;
            $contract->signed_at = now();
            $contract->signed_by = $by->id;
            $contract->save();
            if ($previous) {
                $this->documents->delete($sale, $previous);
            }
            $this->audit->log('contract.signed_uploaded', $sale, ['contract_id' => $contract->id]);

            return $contract;
        });
    }

    public function removeSigned(Sale $sale): void
    {
        $contract = Contract::query()->where('sale_id', $sale->id)->first();
        if ($contract?->signed_document_id === null) {
            return;
        }
        DB::transaction(function () use ($sale, $contract) {
            $doc = Document::query()->find($contract->signed_document_id);
            $contract->signed_document_id = null;
            $contract->signed_at = null;
            $contract->signed_by = null;
            $contract->save();
            if ($doc) {
                $this->documents->delete($sale, $doc);
            }
            $this->audit->log('contract.signed_removed', $sale, ['contract_id' => $contract->id]);
        });
    }

    private function assertEditable(Sale $sale): void
    {
        if ($sale->status === SaleStatus::Cancelled) {
            throw new ContractException('La pratica è annullata: il contratto non si modifica.');
        }
        if (Contract::query()->where('sale_id', $sale->id)->whereNotNull('signed_document_id')->exists()) {
            throw new ContractException('Il contratto firmato è già caricato: per cambiarlo rimuovi prima la copia firmata.');
        }
    }

    private function slug(StockEntry $entry): string
    {
        $entry->loadMissing('vehicle');

        return $entry->vehicle->plate ? strtoupper((string) $entry->vehicle->plate) : 'veicolo-'.$entry->id;
    }
}
