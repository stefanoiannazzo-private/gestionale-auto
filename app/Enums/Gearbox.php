<?php

namespace App\Enums;

enum Gearbox: string
{
    case Manual = 'manual';
    case Automatic = 'automatic';
    case SemiAutomatic = 'semi_automatic';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manuale',
            self::Automatic => 'Automatico',
            self::SemiAutomatic => 'Semiautomatico / sequenziale',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
