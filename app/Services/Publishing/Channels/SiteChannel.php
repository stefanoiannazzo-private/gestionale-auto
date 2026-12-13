<?php

namespace App\Services\Publishing\Channels;

use App\Models\Publication;
use App\Models\StockEntry;
use App\Services\Vehicles\Publishability;
use App\Support\Tenancy\TenantCache;

/**
 * Canale interno: il sito del rivenditore. Non c'è un sistema esterno da chiamare: la
 * pubblicazione è lo stato stesso, letto dal sito (Fase 9). A ogni cambio si invalida la cache.
 */
class SiteChannel implements Channel
{
    public const CACHE_VERSION_KEY = 'site.catalog.version';

    public function __construct(private readonly Publishability $publishability, private readonly TenantCache $cache) {}

    public function key(): string
    {
        return 'site';
    }

    public function name(): string
    {
        return 'Sito del rivenditore';
    }

    public function status(): string
    {
        return 'configured';
    }

    public function statusNote(): string
    {
        return 'Canale interno, sempre disponibile.';
    }

    public function missingRequirements(StockEntry $entry, ?int $priceCents): array
    {
        $missing = array_column($this->publishability->missing($entry)['required'], 'label');
        if ($priceCents === null || $priceCents <= 0) {
            $missing[] = 'Prezzo sul canale';
        }

        return array_values(array_unique($missing));
    }

    public function publish(Publication $publication): ChannelResult
    {
        $this->invalidate();

        return ChannelResult::ok('Visibile sul sito.');
    }

    public function unpublish(Publication $publication): ChannelResult
    {
        $this->invalidate();

        return ChannelResult::ok('Rimosso dal sito.');
    }

    private function invalidate(): void
    {
        // La cache del sito include questa versione nelle chiavi: cambiarla rende obsoleto tutto.
        $this->cache->put(self::CACHE_VERSION_KEY, (string) microtime(true), now()->addYear());
    }
}
