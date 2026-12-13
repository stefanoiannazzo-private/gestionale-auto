<?php

namespace App\Enums;

enum CarBody: string
{
    case CityCar = 'city_car';
    case Hatchback = 'hatchback';
    case Sedan = 'sedan';
    case StationWagon = 'station_wagon';
    case Suv = 'suv';
    case Mpv = 'mpv';
    case Coupe = 'coupe';
    case Convertible = 'convertible';
    case Van = 'van';
    case Pickup = 'pickup';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::CityCar => 'City car',
            self::Hatchback => 'Berlina compatta',
            self::Sedan => 'Berlina',
            self::StationWagon => 'Station wagon',
            self::Suv => 'SUV / fuoristrada',
            self::Mpv => 'Monovolume',
            self::Coupe => 'Coupé',
            self::Convertible => 'Cabrio',
            self::Van => 'Furgone / van',
            self::Pickup => 'Pick-up',
            self::Other => 'Altro',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
