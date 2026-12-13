<?php

use App\Services\Outbox\NoopHandler;
use App\Services\Outbox\SaleWithdrawalHandler;
use App\Services\Publishing\PublicationSyncHandler;

return [
    'handlers' => [
        'sale.confirmed' => SaleWithdrawalHandler::class,
        'sale.cancelled' => NoopHandler::class,
        'publication.sync' => PublicationSyncHandler::class,
    ],
];
