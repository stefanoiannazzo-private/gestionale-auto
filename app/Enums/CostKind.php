<?php

namespace App\Enums;

enum CostKind: string
{
    case Estimate = 'estimate';
    case Actual = 'actual';

    public function label(): string
    {
        return match ($this) {
            self::Estimate => 'Stima',
            self::Actual => 'Consuntivo',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
