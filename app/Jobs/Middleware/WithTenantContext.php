<?php

namespace App\Jobs\Middleware;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\Log;

class WithTenantContext
{
    public function handle(object $job, Closure $next): mixed
    {
        $context = app(TenantContext::class);
        // Nessun contesto ereditato: si parte sempre da zero.
        $context->clear();

        $tenantId = $job->tenantId ?? null;
        if (! is_int($tenantId)) {
            throw MissingTenantContextException::make('job '.get_class($job));
        }

        $tenant = Tenant::query()->find($tenantId);
        if ($tenant === null) {
            Log::warning('Job scartato: tenant inesistente', ['job' => get_class($job), 'tenant_id' => $tenantId]);
            if (method_exists($job, 'delete')) {
                $job->delete();
            }

            return null;
        }

        if ($tenant->status === TenantStatus::Suspended && ! ($job->runWhenTenantSuspended ?? false)) {
            // Politica D-010: i job dei tenant sospesi vengono rimandati, non persi.
            if (method_exists($job, 'release')) {
                $job->release((int) config('platform.suspended_job_release_seconds'));
            }

            return null;
        }

        $context->set($tenant);

        try {
            return $next($job);
        } finally {
            $context->clear();
        }
    }
}
