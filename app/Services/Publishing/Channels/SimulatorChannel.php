<?php

namespace App\Services\Publishing\Channels;

use App\Models\Publication;
use App\Models\StockEntry;
use App\Services\Vehicles\Publishability;

/**
 * Simulatore di portale, SOLO in sviluppo e test (mai registrato in produzione): serve a provare
 * stati, errori e nuovi tentativi. Esiti dichiarati come simulati, nessun portale reale coinvolto.
 * Fallisce se il titolo contiene «ERRORE-SIM», per provare la diagnostica.
 */
class SimulatorChannel implements Channel
{
    public function __construct(private readonly Publishability $publishability) {}

    public function key(): string
    {
        return 'simulator';
    }

    public function name(): string
    {
        return 'Portale simulato (solo sviluppo)';
    }

    public function status(): string
    {
        return 'simulator';
    }

    public function statusNote(): string
    {
        return 'Simulatore di sviluppo: nessun portale reale, nessun annuncio pubblicato.';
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
        if (str_contains((string) $publication->stockEntry?->title, 'ERRORE-SIM')) {
            return ChannelResult::failed('[Simulato] Il portale ha rifiutato l\'annuncio (errore di prova).');
        }

        return ChannelResult::ok('[Simulato] Annuncio accettato (versione '.$publication->version.').', 'SIM-'.$publication->id);
    }

    public function unpublish(Publication $publication): ChannelResult
    {
        return ChannelResult::ok('[Simulato] Annuncio rimosso.');
    }
}
