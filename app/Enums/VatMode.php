<?php

namespace App\Enums;

enum VatMode: string
{
    case PlusVat = 'plus_vat';
    case NoVat = 'no_vat';

    public function label(): string
    {
        return match ($this) {
            self::PlusVat => 'Costo + IVA',
            self::NoVat => 'Costo senza IVA',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
