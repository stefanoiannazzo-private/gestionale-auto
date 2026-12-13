<?php

namespace App\Services\Publishing\Channels;

use App\Models\Publication;
use App\Models\StockEntry;

/**
 * Adattatore di un canale di pubblicazione. Ogni metodo deve essere idempotente: lo stesso
 * invio ripetuto (stessa versione) non crea doppioni sul canale.
 */
interface Channel
{
    public function key(): string;

    public function name(): string;

    /** configured | not_configured | simulator */
    public function status(): string;

    /** Spiegazione dello stato per l'utente (es. «In attesa di abilitazione dal portale»). */
    public function statusNote(): string;

    /** Requisiti del canale non soddisfatti dalla scheda, in italiano. @return list<string> */
    public function missingRequirements(StockEntry $entry, ?int $priceCents): array;

    public function publish(Publication $publication): ChannelResult;

    public function unpublish(Publication $publication): ChannelResult;
}
