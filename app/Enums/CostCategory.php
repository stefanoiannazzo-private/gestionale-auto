<?php

namespace App\Enums;

enum CostCategory: string
{
    case Work = 'work';
    case Transfer = 'transfer';
    case Transport = 'transport';
    case Parts = 'parts';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Work => 'Lavorazione',
            self::Transfer => 'Voltura',
            self::Transport => 'Trasporto',
            self::Parts => 'Ricambi',
            self::Other => 'Altro',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
