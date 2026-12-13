<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveTenantFromHost;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "/" ha due significati: sull'host centrale porta all'area superadmin,
 * su un dominio tenant è la home del sito pubblico (realizzata nella Fase 9).
 */
class RootController extends Controller
{
    public function __invoke(Request $request, TenantContext $context): Response
    {
        if ($request->attributes->get(ResolveTenantFromHost::AREA) === 'central') {
            return redirect()->route('admin.tenants.index');
        }

        $tenant = $context->getOrFail();

        if ($tenant->isSuspended()) {
            return response()->view('site.suspended', ['tenant' => $tenant], 503)
                ->header('X-Robots-Tag', 'noindex, nofollow')
                ->header('Retry-After', '3600');
        }

        // Segnaposto fino alla Fase 9: non indicizzabile, nessun dato veicolo.
        return response()->view('site.placeholder', ['tenant' => $tenant])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
