<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;

/** Eventi registrati per tracciabilità, senza azioni automatiche (es. annullamento vendita). */
class NoopHandler implements OutboxHandler
{
    public function handle(OutboxEvent $event): string
    {
        return 'Registrato. Nessuna azione automatica: un\'eventuale ripubblicazione resta una scelta manuale.';
    }
}
