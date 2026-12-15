<?php

namespace App\Services\Sales;

use App\Enums\CommercialStatus;
use App\Enums\SaleStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Sale;
use App\Models\SaleRevision;
use App\Models\StockEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Outbox\Outbox;
use App\Support\Money;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Ciclo di vita della pratica di vendita. Le bozze si modificano liberamente; la conferma
 * avviene in un'unica transazione con blocchi di riga, controllo di versione e vincolo unico;
 * le vendite confermate cambiano solo tramite rettifiche o annullamenti motivati e tracciati.
 */
class SaleService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
        private readonly TenantStorage $storage,
    ) {}

    /** @param  array{stock_entry_id: int, customer_id: int, sale_date: ?string, final_price_cents: ?int, notes: ?string}  $data */
    public function saveDraft(?Sale $sale, array $data, User $by, ?int $expectedVersion = null): Sale
    {
        return DB::transaction(function () use ($sale, $data, $by, $expectedVersion) {
            if ($sale !== null) {
                $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
                if ($sale->status !== SaleStatus::Draft) {
                    throw new SaleException('Solo le pratiche in bozza si modificano direttamente. Per una vendita confermata usa la rettifica.');
                }
                if ($expectedVersion !== null && $expectedVersion !== $sale->version) {
                    throw new SaleException('La pratica è stata modificata da qualcun altro nel frattempo: ricarica la pagina.');
                }
            }

            $entry = StockEntry::query()->findOrFail($data['stock_entry_id']);
            if (! $entry->isOpen() && ($sale === null || $sale->stock_entry_id !== $entry->id)) {
                throw new SaleException('Il veicolo scelto risulta già venduto.');
            }

            $isNew = $sale === null;
            $sale ??= new Sale;
            $sale->fill([
                'customer_id' => $data['customer_id'],
                'sale_date' => $data['sale_date'],
                'final_price_cents' => $data['final_price_cents'],
                'notes' => $data['notes'],
            ]);
            $sale->stock_entry_id = $entry->id;
            if ($isNew) {
                $sale->created_by = $by->id;
            } else {
                $sale->version++;
            }
            $sale->save();

            $this->audit->log($isNew ? 'sale.created' : 'sale.updated', $sale, ['stock_entry_id' => $entry->id]);

            return $sale;
        });
    }

    /**
     * Conferma: pratica e ciclo bloccati, nessun'altra vendita confermata, snapshot, ciclo → venduto,
     * evento di ritiro in outbox. Tutto o niente.
     */
    public function confirm(Sale $sale, int $expectedVersion, User $by): Sale
    {
        try {
            return DB::transaction(function () use ($sale, $expectedVersion, $by) {
                $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
                if ($sale->status !== SaleStatus::Draft) {
                    throw new SaleException($sale->status === SaleStatus::Confirmed ? 'La pratica è già confermata.' : 'La pratica è annullata.');
                }
                if ($expectedVersion !== $sale->version) {
                    throw new SaleException('La pratica è stata modificata nel frattempo: controlla i dati aggiornati e conferma di nuovo.');
                }

                $entry = StockEntry::query()->with(['vehicle.make', 'vehicle.model'])->whereKey($sale->stock_entry_id)->lockForUpdate()->firstOrFail();
                if (! $entry->isOpen() || Sale::query()->where('stock_entry_id', $entry->id)->where('status', SaleStatus::Confirmed->value)->exists()) {
                    throw new SaleException('Questo veicolo è già stato venduto con un\'altra pratica.');
                }

                $customer = Customer::query()->with('addresses')->findOrFail($sale->customer_id);
                $missing = array_keys(array_filter([
                    'cliente' => $customer->archived_at !== null,
                    'data di vendita' => $sale->sale_date === null,
                    'prezzo definitivo' => $sale->final_price_cents === null || $sale->final_price_cents <= 0,
                ]));
                if ($missing !== []) {
                    throw new SaleException('Per confermare servono: '.implode(', ', $missing).($customer->archived_at ? ' (il cliente è archiviato)' : '').'.');
                }
                if ($sale->sale_date->isFuture()) {
                    throw new SaleException('La data di vendita non può essere futura.');
                }

                $sale->snapshot = $this->snapshot($customer, $entry);
                $sale->status = SaleStatus::Confirmed;
                $sale->confirmed_at = now();
                $sale->confirmed_by = $by->id;
                $sale->version++;
                $sale->save();

                $entry->commercial_status = CommercialStatus::Sold;
                $entry->save();

                $this->outbox->record('sale.confirmed', $sale, ['stock_entry_id' => $entry->id]);
                $this->audit->log('sale.confirmed', $sale, ['stock_entry_id' => $entry->id]);

                return $sale;
            });
        } catch (QueryException $e) {
            // Ultima difesa: vincolo unico su (tenant, confirmed_stock_entry_id).
            if (str_contains($e->getMessage(), 'confirmed_stock_entry_id') || (int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new SaleException('Questo veicolo è già stato venduto con un\'altra pratica.');
            }
            throw $e;
        }
    }

    public function cancelDraft(Sale $sale, ?string $reason, User $by): void
    {
        DB::transaction(function () use ($sale, $reason, $by) {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== SaleStatus::Draft) {
                throw new SaleException('Solo una bozza si annulla da qui.');
            }
            $sale->status = SaleStatus::Cancelled;
            $sale->cancelled_at = now();
            $sale->cancelled_by = $by->id;
            $sale->cancellation_reason = $reason;
            $sale->version++;
            $sale->save();
            $this->audit->log('sale.draft_cancelled', $sale);
        });
    }

    /**
     * Rettifica di una vendita confermata (permesso sales.correct): motivo obbligatorio,
     * valori precedenti conservati nella revisione.
     *
     * @param  array{sale_date: string, final_price_cents: int, customer_id: int}  $data
     */
    public function correct(Sale $sale, array $data, string $reason, int $expectedVersion, User $by): Sale
    {
        return DB::transaction(function () use ($sale, $data, $reason, $expectedVersion, $by) {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== SaleStatus::Confirmed) {
                throw new SaleException('Si rettificano solo vendite confermate.');
            }
            if ($expectedVersion !== $sale->version) {
                throw new SaleException('La pratica è stata modificata nel frattempo: ricarica la pagina.');
            }

            $before = $this->correctable($sale);
            $sale->sale_date = $data['sale_date'];
            $sale->final_price_cents = $data['final_price_cents'];
            if ($data['customer_id'] !== $sale->customer_id) {
                $customer = Customer::query()->with('addresses')->findOrFail($data['customer_id']);
                $snapshot = $sale->snapshot;
                $snapshot['customer'] = $this->customerSnapshot($customer);
                $sale->customer_id = $customer->id;
                $sale->snapshot = $snapshot;
            }
            $after = $this->correctable($sale);
            if ($before === $after) {
                throw new SaleException('Nessun dato cambiato: niente da rettificare.');
            }
            $sale->version++;
            $sale->save();

            $this->revision($sale, 'correction', $before, $after, $reason, $by);
            $this->audit->log('sale.corrected', $sale, ['fields' => array_keys(array_diff_assoc($after, $before))]);

            return $sale;
        });
    }

    /** Annullamento di una vendita confermata (sales.correct): il ciclo torna in vendita, lo storico resta. */
    public function cancelConfirmed(Sale $sale, string $reason, int $expectedVersion, User $by): void
    {
        try {
            DB::transaction(function () use ($sale, $reason, $expectedVersion, $by) {
                $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
                if ($sale->status !== SaleStatus::Confirmed) {
                    throw new SaleException('Si annullano da qui solo vendite confermate.');
                }
                if ($expectedVersion !== $sale->version) {
                    throw new SaleException('La pratica è stata modificata nel frattempo: ricarica la pagina.');
                }
                $entry = StockEntry::query()->whereKey($sale->stock_entry_id)->lockForUpdate()->firstOrFail();

                $before = ['status' => $sale->status->value, ...$this->correctable($sale)];
                $sale->status = SaleStatus::Cancelled;
                $sale->cancelled_at = now();
                $sale->cancelled_by = $by->id;
                $sale->cancellation_reason = $reason;
                $sale->version++;
                $sale->save();

                $entry->commercial_status = CommercialStatus::ForSale;
                $entry->save();

                $this->revision($sale, 'cancellation', $before, ['status' => 'cancelled'], $reason, $by);
                $this->outbox->record('sale.cancelled', $sale, ['stock_entry_id' => $entry->id]);
                $this->audit->log('sale.cancelled', $sale, ['stock_entry_id' => $entry->id]);
            });
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new SaleException('Il veicolo ha già un nuovo ingresso in stock aperto: non può tornare in vendita con questo ciclo.');
            }
            throw $e;
        }
    }

    /**
     * Cancellazione definitiva di una pratica annullata (permesso sales.correct): spariscono
     * pratica, storico delle rettifiche, contratto e allegati (righe e file). Il veicolo non
     * cambia: annullando la pratica era già tornato in vendita (o non era mai stato venduto).
     * Nel registro attività resta una voce con i dati essenziali della pratica cancellata.
     *
     * @return array{number: int, customer: string, vehicle: string, documents: int}
     */
    public function deleteCancelled(Sale $sale, User $by): array
    {
        return DB::transaction(function () use ($sale) {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== SaleStatus::Cancelled) {
                throw new SaleException('Si cancellano solo le pratiche annullate.');
            }
            $sale->loadMissing(['customer', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model']);

            $documents = Document::query()->where('sale_id', $sale->id)->get();
            $plate = $sale->snapshot['vehicle']['plate'] ?? $sale->stockEntry?->vehicle?->plate;
            $summary = [
                'number' => $sale->id,
                'customer' => $sale->customerName(),
                'vehicle' => $sale->vehicleTitle(),
                'documents' => $documents->count(),
            ];

            // Ordine imposto dalle chiavi esterne: contratto → allegati → rettifiche → pratica.
            Contract::query()->where('sale_id', $sale->id)->delete();
            $paths = $documents->pluck('path')->filter(fn ($p) => is_string($p) && $this->storage->owns($p))->values()->all();
            Document::query()->whereKey($documents->modelKeys())->delete();
            SaleRevision::query()->where('sale_id', $sale->id)->delete();
            $sale->delete();

            // File cancellati solo a transazione riuscita: un errore non lascia record senza file.
            DB::afterCommit(function () use ($paths) {
                if ($paths !== []) {
                    $this->storage->disk()->delete($paths);
                }
            });

            $this->audit->log('sale.deleted', $sale, array_filter([
                'stock_entry_id' => $sale->stock_entry_id,
                'cliente' => $summary['customer'],
                'veicolo' => $summary['vehicle'],
                'targa' => $plate,
                'data_vendita' => $sale->sale_date?->toDateString(),
                'prezzo' => Money::format($sale->final_price_cents),
                'annullata_il' => $sale->cancelled_at?->toDateString(),
                'motivo_annullamento' => $sale->cancellation_reason,
                'era_confermata' => $sale->confirmed_at !== null,
                'allegati' => $documents->map(fn (Document $d) => $d->original_name)->values()->all(),
            ], fn ($v) => $v !== null && $v !== []), $sale->tenant_id);

            return $summary;
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(Customer $customer, StockEntry $entry): array
    {
        $v = $entry->vehicle;

        return [
            'customer' => $this->customerSnapshot($customer),
            'vehicle' => [
                'title' => $entry->displayTitle(),
                'type' => $v->type->value,
                'make' => $v->make?->name,
                'model' => $v->model?->name,
                'version' => $v->version,
                'plate' => $v->plate,
                'vin' => $v->vin,
                'registration_year' => $v->registration_year,
                'mileage_km' => $entry->mileage_km,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function customerSnapshot(Customer $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->displayName(),
            'kind' => $c->kind->value,
            'vat_number' => $c->vat_number,
            'tax_code' => $c->tax_code,
            'address' => $c->address($c->primaryAddressType())?->oneLine(),
        ];
    }

    /** @return array<string, mixed> */
    private function correctable(Sale $sale): array
    {
        return [
            'sale_date' => $sale->sale_date?->toDateString(),
            'final_price' => Money::format($sale->final_price_cents),
            'customer' => $sale->snapshot['customer']['name'] ?? null,
        ];
    }

    /** @param  array<string, mixed>  $before @param  array<string, mixed>  $after */
    private function revision(Sale $sale, string $action, array $before, array $after, string $reason, User $by): void
    {
        $rev = new SaleRevision(['action' => $action, 'before' => $before, 'after' => $after, 'reason' => $reason]);
        $rev->sale_id = $sale->id;
        $rev->user_id = $by->id;
        $rev->save();
    }
}
