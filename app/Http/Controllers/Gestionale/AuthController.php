<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\UserStatus;
use App\Http\Controllers\Concerns\ThrottlesLogins;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    use ThrottlesLogins;

    public function create(): Response
    {
        return Inertia::render('Gestionale/Login');
    }

    public function store(Request $request, TenantContext $context, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureNotRateLimited($request, 'tenant');

        // La query dell'utente è limitata dal TenantScope al tenant dell'host:
        // le credenziali di un altro tenant non vengono nemmeno trovate.
        $ok = Auth::guard('web')->attempt([
            'email' => strtolower($credentials['email']),
            'password' => $credentials['password'],
            'status' => UserStatus::Active->value,
        ], $request->boolean('remember'));

        if (! $ok) {
            $this->failedLogin($request, 'tenant');
        }

        $this->clearLoginAttempts($request, 'tenant');
        $request->session()->regenerate();
        $request->session()->put('tenant_id', $context->idOrFail());

        $user = Auth::guard('web')->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $audit->log('user.login', $user, [], $context->id());

        return redirect()->intended(route('gestionale.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('gestionale.login');
    }
}
