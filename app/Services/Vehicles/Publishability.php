<?php

namespace App\Services\Vehicles;

use App\Enums\VehicleType;
use App\Models\StockEntry;

/**
 * Requisiti di pubblicabilità, distinti dal salvataggio: una scheda incompleta si salva
 * sempre, ma resta in bozza finché mancano i dati obbligatori. Questi sono i requisiti
 * di base del sito; ogni portale aggiungerà i propri (Fasi 8-12) senza inventare valori.
 */
class Publishability
{
    /**
     * @return array{required: list<array{key: string, label: string}>, recommended: list<array{key: string, label: string}>}
     */
    public function missing(StockEntry $entry): array
    {
        $entry->loadMissing(['vehicle.make', 'vehicle.model', 'photos']);
        $v = $entry->vehicle;
        $isCar = $v->type === VehicleType::Car;

        $required = [
            'title' => ['Titolo dell\'annuncio', filled($entry->title)],
            'model' => ['Modello', $v->model_id !== null],
            'registration_year' => ['Anno di immatricolazione', $v->registration_year !== null],
            'mileage_km' => ['Chilometri', $entry->mileage_km !== null],
            'fuel' => ['Alimentazione', $v->fuel !== null],
            'base_price' => ['Prezzo di pubblicazione', $entry->base_price_cents !== null && $entry->base_price_cents > 0],
            'public_description' => ['Descrizione pubblica', filled($entry->public_description)],
            'photos' => ['Almeno una foto con copertina', $entry->photos->contains('is_cover', true)],
        ];

        $recommended = [
            'version' => ['Versione / allestimento', filled($v->version)],
            'gearbox' => ['Cambio', $v->gearbox !== null],
            'power_kw' => ['Potenza', $v->power_kw !== null],
            'displacement_cc' => ['Cilindrata', $v->displacement_cc !== null || $v->fuel?->value === 'electric'],
            'color' => ['Colore', filled($v->color)],
            'emission_class' => ['Classe di emissioni', filled($v->emission_class)],
            'body_type' => [$isCar ? 'Carrozzeria' : 'Categoria moto', $v->body_type !== null],
            'registration_month' => ['Mese di immatricolazione', $v->registration_month !== null],
            'photos_count' => ['Almeno 5 foto', $entry->photos->count() >= 5],
        ];
        if ($isCar) {
            $recommended['doors'] = ['Porte', $v->doors !== null];
            $recommended['seats'] = ['Posti', $v->seats !== null];
        }

        $pick = fn (array $list) => array_values(array_map(
            fn ($key) => ['key' => $key, 'label' => $list[$key][0]],
            array_keys(array_filter($list, fn ($item) => ! $item[1]))
        ));

        return ['required' => $pick($required), 'recommended' => $pick($recommended)];
    }

    public function isPublishable(StockEntry $entry): bool
    {
        return $this->missing($entry)['required'] === [];
    }
}
