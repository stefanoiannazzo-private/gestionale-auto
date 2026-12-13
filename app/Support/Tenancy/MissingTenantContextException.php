<?php

namespace App\Support\Tenancy;

use RuntimeException;

/**
 * Sollevata quando si accede a dati di tenant senza un contesto esplicito.
 * Il sistema "fallisce chiuso": nessun tenant implicito o ereditato.
 */
class MissingTenantContextException extends RuntimeException
{
    public static function make(string $what = 'dati di tenant'): self
    {
        return new self("Contesto tenant assente: impossibile accedere a {$what}.");
    }
}
