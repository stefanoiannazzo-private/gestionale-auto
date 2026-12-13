<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rotte superadmin: esistono solo sugli host centrali; sui domini tenant rispondono 404. */
class EnsureCentralHost
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->attributes->get(ResolveTenantFromHost::AREA) === 'central', 404);

        return $next($request);
    }
}
