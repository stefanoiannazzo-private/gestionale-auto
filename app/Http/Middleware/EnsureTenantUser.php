<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Area gestionale: l'utente autenticato deve appartenere al tenant dell'host ed essere attivo.
 * Altrimenti la sessione viene chiusa (difesa in profondità oltre al TenantScope).
 */
class EnsureTenantUser
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        $valid = $user instanceof User
            && $user->tenant_id === $this->context->id()
            && $request->session()->get('tenant_id') === $this->context->id()
            && $user->isActive();

        if (! $valid) {
            auth('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('gestionale.login');
        }

        return $next($request);
    }
}
