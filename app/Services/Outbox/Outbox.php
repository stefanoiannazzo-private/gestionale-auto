<?php

namespace App\Services\Outbox;

use App\Jobs\ProcessOutbox;
use App\Models\OutboxEvent;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Scrive eventi di outbox nella transazione corrente e chiede una consegna dopo il commit. */
class Outbox
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param  array<string, mixed>  $payload */
    public function record(string $type, Model $aggregate, array $payload = [], ?\DateTimeInterface $availableAt = null): OutboxEvent
    {
        $event = OutboxEvent::query()->create([
            'tenant_id' => $this->context->idOrFail(),
            'type' => $type,
            'aggregate_type' => class_basename($aggregate),
            'aggregate_id' => $aggregate->getKey(),
            'payload' => $payload,
            'available_at' => $availableAt ?? now(),
        ]);

        // Consegna rapida dopo il commit; se il job non parte, lo scheduler (outbox:dispatch) recupera l'evento.
        // Un evento rimandato (nuovo tentativo) lo consegna lo scheduler quando arriva la sua ora.
        if ($availableAt === null) {
            DB::afterCommit(fn () => ProcessOutbox::dispatch());
        }

        return $event;
    }
}
