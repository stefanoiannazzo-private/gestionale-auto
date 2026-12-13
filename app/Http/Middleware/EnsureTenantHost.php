<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rotte di sito e gestionale: esistono solo sui domini tenant.
 * Un tenant sospeso riceve la pagina di sospensione (503) secondo la politica D-010.
 */
class EnsureTenantHost
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->attributes->get(ResolveTenantFromHost::AREA) === 'tenant' && $this->context->has(), 404);

        if ($this->context->getOrFail()->isSuspended()) {
            if (auth('web')->check()) {
                auth('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()
                ->view('site.suspended', ['tenant' => $this->context->get()], 503)
                ->header('X-Robots-Tag', 'noindex, nofollow')
                ->header('Retry-After', '3600');
        }

        return $next($request);
    }
}
