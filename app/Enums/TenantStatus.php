<?php

namespace App\Enums;

enum TenantStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Da attivare',
            self::Active => 'Attivo',
            self::Suspended => 'Sospeso',
        };
    }
}
