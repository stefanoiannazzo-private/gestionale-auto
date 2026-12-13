<?php

use App\Services\Outbox\NoopHandler;
use App\Services\Outbox\SaleWithdrawalHandler;

return [
    'handlers' => [
        'sale.confirmed' => SaleWithdrawalHandler::class,
        'sale.cancelled' => NoopHandler::class,
    ],
];
