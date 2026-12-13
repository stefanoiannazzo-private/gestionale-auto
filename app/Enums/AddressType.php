<?php

namespace App\Enums;

enum AddressType: string
{
    case Residence = 'residence';
    case Domicile = 'domicile';
    case RegisteredOffice = 'registered_office';

    public function label(): string
    {
        return match ($this) {
            self::Residence => 'Residenza',
            self::Domicile => 'Domicilio',
            self::RegisteredOffice => 'Sede',
        };
    }
}
