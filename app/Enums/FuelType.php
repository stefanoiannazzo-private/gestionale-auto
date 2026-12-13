<?php

namespace App\Enums;

enum FuelType: string
{
    case Petrol = 'petrol';
    case Diesel = 'diesel';
    case Lpg = 'lpg';
    case Cng = 'cng';
    case HybridPetrol = 'hybrid_petrol';
    case HybridDiesel = 'hybrid_diesel';
    case PluginHybrid = 'plugin_hybrid';
    case Electric = 'electric';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Petrol => 'Benzina',
            self::Diesel => 'Diesel',
            self::Lpg => 'GPL',
            self::Cng => 'Metano',
            self::HybridPetrol => 'Ibrida benzina',
            self::HybridDiesel => 'Ibrida diesel',
            self::PluginHybrid => 'Ibrida plug-in',
            self::Electric => 'Elettrica',
            self::Other => 'Altro',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
