<?php

namespace App\Enums;

enum CustomerKind: string
{
    case Private = 'private';
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Privato',
            self::Company => 'Azienda',
        };
    }
}
