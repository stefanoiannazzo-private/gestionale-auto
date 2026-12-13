<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Proxy fidati da configurazione (TRUSTED_PROXIES): dietro il reverse proxy HTTPS (Caddy/nginx)
 * l'applicazione riconosce protocollo e IP reali. Vuoto in sviluppo: nessun header inoltrato è creduto.
 */
class TrustProxies extends Middleware
{
    protected function proxies()
    {
        $value = trim((string) config('app.trusted_proxies'));

        return static::$alwaysTrustProxies ?: match ($value) {
            '' => null,
            '*' => '*',
            default => array_map('trim', explode(',', $value)),
        };
    }
}
