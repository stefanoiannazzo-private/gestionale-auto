<?php

namespace App\Enums;

enum MotorcycleCategory: string
{
    case Naked = 'naked';
    case Sport = 'sport';
    case Touring = 'touring';
    case Adventure = 'adventure';
    case Scooter = 'scooter';
    case Custom = 'custom';
    case Offroad = 'offroad';
    case Classic = 'classic';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Naked => 'Naked',
            self::Sport => 'Sportiva',
            self::Touring => 'Turismo',
            self::Adventure => 'Enduro / adventure',
            self::Scooter => 'Scooter',
            self::Custom => 'Custom / cruiser',
            self::Offroad => 'Cross / motard',
            self::Classic => 'Classica / d\'epoca',
            self::Other => 'Altro',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
