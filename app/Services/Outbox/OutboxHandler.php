<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;

interface OutboxHandler
{
    /** Gestisce l'evento (eseguito nel contesto del suo tenant) e restituisce un esito leggibile. Deve essere idempotente. */
    public function handle(OutboxEvent $event): string;
}
