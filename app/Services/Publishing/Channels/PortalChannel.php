<?php

namespace App\Services\Publishing\Channels;

use App\Models\Publication;
use App\Models\StockEntry;

/**
 * Portale esterno non ancora integrabile: mancano specifica tecnica e abilitazione (vedi
 * docs/INTEGRATIONS.md). Non invia nulla e non finge esiti: ogni tentativo fallisce dichiarandolo.
 */
class PortalChannel implements Channel
{
    public function __construct(private readonly string $key, private readonly string $name, private readonly string $note) {}

    public function key(): string
    {
        return $this->key;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function status(): string
    {
        return 'not_configured';
    }

    public function statusNote(): string
    {
        return $this->note;
    }

    public function missingRequirements(StockEntry $entry, ?int $priceCents): array
    {
        return ['Canale non configurato: '.$this->note];
    }

    public function publish(Publication $publication): ChannelResult
    {
        return ChannelResult::failed('Canale non configurato: nessun invio effettuato.', retryable: false);
    }

    public function unpublish(Publication $publication): ChannelResult
    {
        return ChannelResult::failed('Canale non configurato: nessun invio effettuato.', retryable: false);
    }
}
