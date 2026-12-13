<?php

namespace App\Jobs;

use App\Services\Outbox\OutboxDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Job di piattaforma (non di tenant): consegna gli eventi di outbox in attesa. */
class ProcessOutbox implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(OutboxDispatcher $dispatcher): void
    {
        $dispatcher->dispatch();
    }
}
