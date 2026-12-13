<?php

namespace App\Http\Middleware;

use App\Enums\TenantStatus;
use App\Models\TenantDomain;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Primo middleware globale. Determina l'area dall'host della richiesta:
 * - host centrale (PLATFORM_CENTRAL_HOSTS) => area "central", nessun tenant, guard "platform";
 * - host registrato e verificato di un tenant non "pending" => area "tenant", contesto impostato;
 * - qualsiasi altro host => 404, senza dettagli.
 *
 * Il tenant non viene mai preso da parametri, header personalizzati o input del browser.
 */
class ResolveTenantFromHost
{
    public const AREA = 'platform.area';

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->clear();
        $host = TenantDomain::normalizeHost($request->getHost());

        if (in_array($host, config('platform.central_hosts'), true)) {
            $request->attributes->set(self::AREA, 'central');
            Auth::shouldUse('platform');

            return $next($request);
        }

        $domain = TenantDomain::query()
            ->with('tenant')
            ->where('host', $host)
            ->whereNotNull('verified_at')
            ->first();

        if ($domain === null || $domain->tenant->status === TenantStatus::Pending) {
            abort(404);
        }

        $this->context->set($domain->tenant);
        $request->attributes->set(self::AREA, 'tenant');
        Auth::shouldUse('web');

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->clear();
    }
}
