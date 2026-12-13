<?php

namespace App\Services\Outbox;

use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Consegna gli eventi di outbox non ancora elaborati. Ogni evento è bloccato con
 * SKIP LOCKED (più dispatcher non lo elaborano due volte), gestito nel contesto del suo
 * tenant e, in caso di errore, ritentato con attesa crescente.
 */
class OutboxDispatcher
{
    public function __construct(private readonly TenantContext $context) {}

    /** @return array{processed: int, failed: int} */
    public function dispatch(int $limit = 100): array
    {
        $processed = 0;
        $failed = 0;

        for ($i = 0; $i < $limit; $i++) {
            $outcome = DB::transaction(function () {
                $event = OutboxEvent::query()
                    ->whereNull('processed_at')
                    ->where('available_at', '<=', now())
                    ->orderBy('id')
                    ->lock('for update skip locked')
                    ->first();
                if ($event === null) {
                    return null;
                }

                $tenant = Tenant::query()->find($event->tenant_id);
                $event->attempts++;

                try {
                    $handler = $this->handlerFor($event->type);
                    $result = $this->context->run($tenant, fn () => $handler->handle($event));
                    $event->processed_at = now();
                    $event->result = mb_substr($result, 0, 500);
                    $event->last_error = null;
                    $event->save();

                    return 'ok';
                } catch (Throwable $e) {
                    report($e);
                    $event->last_error = mb_substr($e->getMessage(), 0, 1000);
                    $event->available_at = now()->addMinutes(min(60, 2 ** min($event->attempts, 6)));
                    $event->save();

                    return 'failed';
                }
            });

            if ($outcome === null) {
                break;
            }
            $outcome === 'ok' ? $processed++ : $failed++;
        }

        return ['processed' => $processed, 'failed' => $failed];
    }

    private function handlerFor(string $type): OutboxHandler
    {
        // Le chiavi contengono il punto (sale.confirmed): niente notazione puntata di config().
        $class = config('outbox.handlers', [])[$type] ?? null;
        if ($class === null) {
            throw new \RuntimeException("Nessun gestore per l'evento {$type}.");
        }

        return app($class);
    }
}
