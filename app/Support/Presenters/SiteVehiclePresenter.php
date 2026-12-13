<?php

namespace App\Support\Presenters;

use App\Enums\CommercialStatus;
use App\Enums\VehicleType;
use App\Models\StockEntry;
use App\Models\StockPhoto;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * Dati pubblici di un veicolo: elenco esplicito di campi. Mai acquisto, costi, note interne,
 * telaio, targa, documenti o dati di vendita.
 */
final class SiteVehiclePresenter
{
    public static function url(StockEntry $e): string
    {
        return route('site.vehicles.show', ['vehicle' => $e->id.'-'.Str::slug($e->displayTitle())]);
    }

    public static function photoUrl(StockPhoto $p, string $variant): string
    {
        return route('site.photo', ['photo' => $p->id, 'variant' => $variant]);
    }

    /** @return array<string, mixed> */
    public static function card(StockEntry $e): array
    {
        $v = $e->vehicle;
        $cover = $e->photos->firstWhere('is_cover', true) ?? $e->photos->first();

        return [
            'id' => $e->id,
            'url' => self::url($e),
            'title' => $e->displayTitle(),
            'subtitle' => $v->version,
            'price' => Money::format((int) $e->site_price_cents),
            'price_cents' => (int) $e->site_price_cents,
            'year' => $v->registration_year,
            'mileage' => $e->mileage_km !== null ? number_format($e->mileage_km, 0, ',', '.').' km' : null,
            'fuel' => $v->fuel?->label(),
            'gearbox' => $v->gearbox?->label(),
            'power' => $v->power_kw ? $v->power_kw.' kW ('.$v->powerCv().' CV)' : null,
            'displacement' => $v->displacement_cc ? number_format($v->displacement_cc, 0, ',', '.').' cm³' : null,
            'type' => $v->type === VehicleType::Motorcycle ? 'Moto' : 'Auto',
            'negotiating' => $e->commercial_status === CommercialStatus::Negotiating,
            'cover' => $cover ? ['thumb' => self::photoUrl($cover, 'thumb'), 'medium' => self::photoUrl($cover, 'medium'), 'width' => $cover->width, 'height' => $cover->height] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(StockEntry $e): array
    {
        $v = $e->vehicle;
        $specs = array_filter([
            'Marca' => $v->make?->name,
            'Modello' => $v->model?->name,
            'Versione' => $v->version,
            'Tipo' => $v->type->label(),
            $v->type === VehicleType::Motorcycle ? 'Categoria' : 'Carrozzeria' => $v->bodyLabel(),
            'Immatricolazione' => $v->registration_year ? ($v->registration_month ? sprintf('%02d/%d', $v->registration_month, $v->registration_year) : (string) $v->registration_year) : null,
            'Chilometri' => $e->mileage_km !== null ? number_format($e->mileage_km, 0, ',', '.').' km' : null,
            'Alimentazione' => $v->fuel?->label(),
            'Cambio' => $v->gearbox?->label(),
            'Potenza' => $v->power_kw ? $v->power_kw.' kW ('.$v->powerCv().' CV)' : null,
            'Cilindrata' => $v->displacement_cc ? number_format($v->displacement_cc, 0, ',', '.').' cm³' : null,
            'Classe di emissioni' => $v->emission_class,
            'Colore' => $v->color,
            'Porte' => $v->doors,
            'Posti' => $v->seats,
        ], fn ($x) => $x !== null && $x !== '');

        return [
            ...self::card($e),
            'description' => $e->public_description,
            'features' => array_values(array_filter((array) ($v->features ?? []))),
            'specs' => $specs,
            'photos' => $e->photos->sortBy('position')->values()->map(fn (StockPhoto $p) => [
                'medium' => self::photoUrl($p, 'medium'),
                'large' => self::photoUrl($p, 'large'),
                'thumb' => self::photoUrl($p, 'thumb'),
                'width' => $p->width,
                'height' => $p->height,
            ])->all(),
        ];
    }
}
