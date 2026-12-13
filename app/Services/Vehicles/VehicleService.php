<?php

namespace App\Services\Vehicles;

use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Enums\VehicleType;
use App\Models\StockEntry;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use App\Services\Publishing\PublicationService;
use Illuminate\Support\Facades\DB;

/**
 * Inserimento e modifica di veicolo + ciclo di stock corrente, stati e nuovi ingressi.
 * Lo stato «venduta» non si imposta qui: arriva solo dalla conferma della pratica (Fase 6).
 */
class VehicleService
{
    private const VEHICLE_FIELDS = [
        'type', 'version', 'plate', 'vin', 'color', 'fuel', 'displacement_cc', 'registration_year',
        'registration_month', 'gearbox', 'power_kw', 'body_type', 'doors', 'seats', 'emission_class', 'features',
    ];

    private const ENTRY_FIELDS = ['mileage_km', 'title', 'public_description', 'base_price_cents', 'internal_notes'];

    private const ECONOMIC_FIELDS = ['purchase_date', 'purchase_price_cents'];

    public function __construct(
        private readonly MakeCatalog $catalog,
        private readonly Publishability $publishability,
        private readonly AuditLogger $audit,
        private readonly PublicationService $publications,
    ) {}

    /**
     * @param  array<string, mixed>  $data  dati validati (importi già in centesimi)
     * @return array{entry: StockEntry, demoted: bool}
     */
    public function save(?StockEntry $entry, array $data, User $by, bool $withEconomics): array
    {
        return DB::transaction(function () use ($entry, $data, $by, $withEconomics) {
            $type = VehicleType::from($data['type']);
            [$make, $model] = $this->catalog->resolve($type, $data['make'], $data['model'] ?? null);

            if ($type === VehicleType::Motorcycle) {
                $data['doors'] = null;
                $data['seats'] = null;
            }

            $isNew = $entry === null;
            $vehicle = $isNew ? new Vehicle : $entry->vehicle;
            $vehicle->fill(array_intersect_key($data, array_flip(self::VEHICLE_FIELDS)));
            $vehicle->make_id = $make->id;
            $vehicle->model_id = $model?->id;
            if ($isNew) {
                $vehicle->created_by = $by->id;
            }
            $vehicleChanges = array_keys($vehicle->getDirty());
            $vehicle->save();

            $entry ??= new StockEntry;
            $fields = $withEconomics ? [...self::ENTRY_FIELDS, ...self::ECONOMIC_FIELDS] : self::ENTRY_FIELDS;
            $entry->fill(array_intersect_key($data, array_flip($fields)));
            if ($isNew) {
                $entry->vehicle_id = $vehicle->id;
                $entry->created_by = $by->id;
            }
            $entryChanges = array_keys($entry->getDirty());
            $entry->save();

            // Una scheda «pronta» che perde un requisito torna in bozza: niente pubblicazioni incomplete.
            $demoted = false;
            if ($entry->editorial_status === EditorialStatus::Ready && ! $this->publishability->isPublishable($entry->refresh())) {
                $entry->editorial_status = EditorialStatus::Draft;
                $entry->save();
                $demoted = true;
            }

            // Nel registro solo i nomi dei campi cambiati, mai i valori (prezzi compresi).
            $this->audit->log($isNew ? 'vehicle.created' : 'vehicle.updated', $entry, array_filter([
                'fields' => array_values(array_diff([...$vehicleChanges, ...$entryChanges], ['plate_normalized', 'vin_normalized', 'updated_at', 'created_at', 'created_by', 'vehicle_id'])),
                'back_to_draft' => $demoted ?: null,
            ]));

            // Pubblicazioni attive: aggiornate, o ritirate se la scheda non è più pronta.
            if (! $isNew) {
                $this->publications->entryChanged($entry);
            }

            return ['entry' => $entry, 'demoted' => $demoted];
        });
    }

    /** Veicolo esistente con lo stesso telaio (vincolo forte), escluso quello in modifica. */
    public function vehicleWithVin(?string $vin, ?int $exceptVehicleId): ?Vehicle
    {
        $n = Vehicle::normalizeIdentifier($vin);
        if ($n === null) {
            return null;
        }

        return Vehicle::query()->where('vin_normalized', $n)->when($exceptVehicleId, fn ($q) => $q->whereKeyNot($exceptVehicleId))->first();
    }

    /**
     * Veicoli con la stessa targa: solo avviso, perché la targa non è un'identità immutabile.
     *
     * @return list<array{id: int, name: string, reason: string, archived: bool}>
     */
    public function possibleDuplicates(?string $plate, ?int $exceptVehicleId): array
    {
        $n = Vehicle::normalizeIdentifier($plate);
        if ($n === null) {
            return [];
        }

        return Vehicle::query()->with(['make', 'model', 'stockEntries' => fn ($q) => $q->latest('id')])
            ->where('plate_normalized', $n)
            ->when($exceptVehicleId, fn ($q) => $q->whereKeyNot($exceptVehicleId))
            ->limit(5)->get()
            ->filter(fn (Vehicle $v) => $v->stockEntries->isNotEmpty())
            ->map(fn (Vehicle $v) => [
                'id' => $v->stockEntries->first()->id,
                'name' => $v->stockEntries->first()->displayTitle(),
                'reason' => 'stessa targa',
                'archived' => $v->stockEntries->first()->editorial_status === EditorialStatus::Archived,
            ])->values()->all();
    }

    public function setCommercialStatus(StockEntry $entry, CommercialStatus $status): void
    {
        if ($status === CommercialStatus::Sold) {
            throw new VehicleException('Un veicolo risulta venduto solo confermando la pratica di vendita.');
        }
        if (! $entry->isOpen()) {
            throw new VehicleException('Il veicolo è già venduto: lo stato non si cambia da qui.');
        }
        if ($entry->commercial_status === $status) {
            return;
        }

        $from = $entry->commercial_status;
        $entry->commercial_status = $status;
        $entry->save();
        $this->audit->log('vehicle.status_changed', $entry, ['from' => $from->value, 'to' => $status->value]);
        $this->publications->entryChanged($entry);
    }

    public function markReady(StockEntry $entry): void
    {
        if ($entry->editorial_status === EditorialStatus::Archived) {
            throw new VehicleException('Ripristina la scheda prima di segnarla come pronta.');
        }
        $missing = $this->publishability->missing($entry)['required'];
        if ($missing !== []) {
            throw new VehicleException('Per segnarla come pronta mancano: '.implode(', ', array_column($missing, 'label')).'.');
        }
        $this->setEditorial($entry, EditorialStatus::Ready, 'vehicle.marked_ready');
    }

    public function markDraft(StockEntry $entry): void
    {
        $this->setEditorial($entry, EditorialStatus::Draft, 'vehicle.marked_draft');
    }

    public function archive(StockEntry $entry): void
    {
        $this->setEditorial($entry, EditorialStatus::Archived, 'vehicle.archived');
    }

    public function restore(StockEntry $entry): void
    {
        $this->setEditorial($entry, EditorialStatus::Draft, 'vehicle.restored');
    }

    /** Nuovo ingresso in stock dello stesso veicolo, possibile solo se il ciclo precedente è chiuso. */
    public function newCycle(Vehicle $vehicle, User $by): StockEntry
    {
        return DB::transaction(function () use ($vehicle, $by) {
            Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->first();
            if ($vehicle->stockEntries()->where('commercial_status', '<>', CommercialStatus::Sold->value)->exists()) {
                throw new VehicleException('Il veicolo ha già un ingresso in stock aperto.');
            }

            $entry = new StockEntry;
            $entry->vehicle_id = $vehicle->id;
            $entry->created_by = $by->id;
            $entry->save();
            $this->audit->log('vehicle.cycle_created', $entry);

            return $entry;
        });
    }

    private function setEditorial(StockEntry $entry, EditorialStatus $status, string $action): void
    {
        if ($entry->editorial_status === $status) {
            return;
        }
        $entry->editorial_status = $status;
        $entry->save();
        $this->audit->log($action, $entry);
        $this->publications->entryChanged($entry);
    }
}
