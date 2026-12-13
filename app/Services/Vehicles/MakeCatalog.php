<?php

namespace App\Services\Vehicles;

use App\Enums\VehicleType;
use App\Models\VehicleMake;
use App\Models\VehicleModel;

/**
 * Catalogo marche/modelli del tenant corrente. Le voci nuove si creano digitandole nella
 * scheda veicolo; il confronto ignora maiuscole e spazi superflui per evitare doppioni.
 */
class MakeCatalog
{
    /** Carica le marche iniziali (config/vehicles.php) nel tenant corrente, senza duplicare. */
    public function seedDefaults(): void
    {
        foreach (config('vehicles.default_makes') as $category => $names) {
            foreach ($names as $name) {
                VehicleMake::query()->firstOrCreate(['category' => $category, 'name' => $name]);
            }
        }
    }

    /** @return array{0: VehicleMake, 1: ?VehicleModel} */
    public function resolve(VehicleType $category, string $makeName, ?string $modelName): array
    {
        $makeName = self::clean($makeName);
        $make = VehicleMake::query()->where('category', $category->value)->where('name', $makeName)->first()
            ?? VehicleMake::query()->create(['category' => $category->value, 'name' => $makeName]);

        $model = null;
        $modelName = self::clean((string) $modelName);
        if ($modelName !== '') {
            $model = $make->models()->where('name', $modelName)->first()
                ?? $make->models()->create(['name' => $modelName]);
        }

        return [$make, $model];
    }

    /** @return array<string, list<array{name: string, models: list<string>}>> */
    public function forForm(): array
    {
        $out = ['car' => [], 'motorcycle' => []];
        VehicleMake::query()->with(['models' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get()
            ->each(function (VehicleMake $m) use (&$out) {
                $out[$m->category->value][] = ['name' => $m->name, 'models' => $m->models->pluck('name')->all()];
            });

        return $out;
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
