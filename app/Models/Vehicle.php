<?php

namespace App\Models;

use App\Enums\CarBody;
use App\Enums\FuelType;
use App\Enums\Gearbox;
use App\Enums\MotorcycleCategory;
use App\Enums\VehicleType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Veicolo fisico. I dati d'acquisto, i costi e le vendite stanno nei cicli di stock:
 * un riacquisto futuro apre un nuovo ciclo senza toccare lo storico del precedente.
 *
 * @property VehicleType $type
 */
class Vehicle extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'type', 'make_id', 'model_id', 'version', 'plate', 'vin', 'color', 'fuel', 'displacement_cc',
        'registration_year', 'registration_month', 'gearbox', 'power_kw', 'body_type', 'doors', 'seats',
        'emission_class', 'features',
    ];

    protected function casts(): array
    {
        return [
            'type' => VehicleType::class,
            'fuel' => FuelType::class,
            'gearbox' => Gearbox::class,
            'features' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Le forme normalizzate seguono sempre il valore inserito, che resta conservato com'è.
        static::saving(function (Vehicle $v) {
            $v->plate_normalized = self::normalizeIdentifier($v->plate);
            $v->vin_normalized = self::normalizeIdentifier($v->vin);
        });
    }

    /** Maiuscole, solo lettere e cifre: "ab-123 cd" → "AB123CD". */
    public static function normalizeIdentifier(?string $value): ?string
    {
        $n = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $value));

        return $n === '' ? null : $n;
    }

    public function make(): BelongsTo
    {
        return $this->belongsTo(VehicleMake::class, 'make_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_id');
    }

    public function stockEntries(): HasMany
    {
        return $this->hasMany(StockEntry::class);
    }

    public function bodyLabel(): ?string
    {
        if ($this->body_type === null) {
            return null;
        }

        return $this->type === VehicleType::Motorcycle
            ? MotorcycleCategory::tryFrom($this->body_type)?->label()
            : CarBody::tryFrom($this->body_type)?->label();
    }

    public function powerCv(): ?int
    {
        return $this->power_kw === null ? null : (int) round($this->power_kw * 1.35962);
    }

    /** Marca, modello e versione: titolo di ripiego quando il titolo editoriale manca. */
    public function name(): string
    {
        return trim(implode(' ', array_filter([$this->make?->name, $this->model?->name, $this->version])));
    }
}
