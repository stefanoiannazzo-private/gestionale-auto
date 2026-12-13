<?php

namespace Tests\Fixtures;

use App\Models\User;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Job senza tenant: non deve ereditare il contesto del job precedente. */
class PlainJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    /** @var array<int, array<string, mixed>> */
    public static array $seen = [];

    public function handle(TenantContext $context): void
    {
        try {
            User::query()->count();
            $failedClosed = false;
        } catch (MissingTenantContextException) {
            $failedClosed = true;
        }

        self::$seen[] = ['context' => $context->id(), 'failed_closed' => $failedClosed];
    }
}
