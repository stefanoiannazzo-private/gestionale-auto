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
 * - /admin su un host di PLATFORM_ADMIN_PATH_HOSTS => area "central" anche se l'host è di un tenant;
 * - host registrato e verificato di un tenant non "pending" => area "tenant", contesto impostato;
 * - host secondario verificato => 301 verso il dominio principale del tenant (solo GET/HEAD);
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

        // Operazioni di sistema (routes/system.php): protette da chiave, nessun tenant.
        if ($request->is('_sistema/*')) {
            $request->attributes->set(self::AREA, 'system');

            return $next($request);
        }

        $adminPath = $request->is('admin', 'admin/*') && in_array($host, config('platform.admin_path_hosts'), true);
        if ($adminPath || in_array($host, config('platform.central_hosts'), true)) {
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

        // Un dominio secondario (es. www.) porta a quello principale: un solo indirizzo per pagina.
        if (! $domain->is_primary && $request->isMethodSafe()) {
            $primary = TenantDomain::query()->where('tenant_id', $domain->tenant_id)
                ->where('is_primary', true)->whereNotNull('verified_at')->value('host');
            if ($primary !== null && $primary !== $host) {
                $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

                $scheme = str_starts_with((string) config('app.url'), 'https://') ? 'https' : $request->getScheme();

                return redirect()->away($scheme.'://'.$primary.$port.$request->getRequestUri(), 301);
            }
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
