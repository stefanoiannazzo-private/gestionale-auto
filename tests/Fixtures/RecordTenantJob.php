<?php

namespace Tests\Fixtures;

use App\Models\User;
use App\Support\Tenancy\TenantAware;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Job di test: registra il contesto visto durante l'esecuzione. */
class RecordTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    /** @var array<int, array<string, mixed>> */
    public static array $seen = [];

    public function __construct(public string $label)
    {
        $this->captureTenant();
    }

    public function handle(TenantContext $context): void
    {
        self::$seen[] = [
            'label' => $this->label,
            'captured' => $this->tenantId,
            'context' => $context->id(),
            'emails' => User::query()->orderBy('email')->pluck('email')->all(),
        ];
    }
}
