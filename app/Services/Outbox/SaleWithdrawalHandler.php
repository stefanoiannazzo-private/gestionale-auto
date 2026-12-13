<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;

/**
 * sale.confirmed: ritiro del veicolo da sito e portali.
 * Il sito (Fase 9) mostra solo veicoli non venduti, quindi il mezzo esce dal catalogo appena la
 * vendita è confermata. I canali di pubblicazione arrivano con la Fase 8: finché non esistono
 * non c'è nulla da ritirare e l'esito lo dichiara, senza fingere invii.
 */
class SaleWithdrawalHandler implements OutboxHandler
{
    public function handle(OutboxEvent $event): string
    {
        return 'Nessuna pubblicazione attiva da ritirare (canali disponibili dalla Fase 8).';
    }
}
