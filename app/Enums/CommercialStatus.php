<?php

namespace App\Enums;

enum CommercialStatus: string
{
    case ForSale = 'for_sale';
    case Negotiating = 'negotiating';
    case Sold = 'sold';

    public function label(): string
    {
        return match ($this) {
            self::ForSale => 'In vendita',
            self::Negotiating => 'In trattativa',
            self::Sold => 'Venduta',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
