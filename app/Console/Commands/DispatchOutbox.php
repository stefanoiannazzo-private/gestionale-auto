<?php

namespace App\Console\Commands;

use App\Services\Outbox\OutboxDispatcher;
use Illuminate\Console\Command;

class DispatchOutbox extends Command
{
    protected $signature = 'outbox:dispatch {--limit=500}';

    protected $description = 'Consegna gli eventi di outbox in attesa (ritiro annunci dopo una vendita, ecc.).';

    public function handle(OutboxDispatcher $dispatcher): int
    {
        $r = $dispatcher->dispatch((int) $this->option('limit'));
        $this->info("Eventi elaborati: {$r['processed']}, falliti (da ritentare): {$r['failed']}.");

        return self::SUCCESS;
    }
}
