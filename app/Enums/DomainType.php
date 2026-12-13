<?php

namespace App\Enums;

enum DomainType: string
{
    case PlatformSubdomain = 'platform_subdomain';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::PlatformSubdomain => 'Sottodominio piattaforma',
            self::Custom => 'Dominio personalizzato',
        };
    }
}
