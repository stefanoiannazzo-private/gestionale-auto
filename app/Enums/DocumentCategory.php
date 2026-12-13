<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case Purchase = 'purchase';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Documento di acquisto',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
