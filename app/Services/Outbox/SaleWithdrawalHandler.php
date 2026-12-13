<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;
use App\Models\Sale;
use App\Services\Publishing\PublicationService;

/**
 * sale.confirmed: ritiro del veicolo da tutti i canali. Ogni ritiro è una richiesta separata
 * (publication.sync) con i propri tentativi; la vendita resta confermata anche se un canale fallisce.
 */
class SaleWithdrawalHandler implements OutboxHandler
{
    public function __construct(private readonly PublicationService $publications) {}

    public function handle(OutboxEvent $event): string
    {
        $sale = Sale::query()->with('stockEntry')->find($event->aggregate_id);
        if ($sale === null) {
            return 'Pratica non trovata.';
        }
        $count = $this->publications->withdrawSold($sale->stockEntry);

        return match ($count) {
            0 => 'Nessuna pubblicazione attiva da ritirare.',
            1 => 'Ritiro richiesto su 1 canale.',
            default => "Ritiro richiesto su {$count} canali.",
        };
    }
}
