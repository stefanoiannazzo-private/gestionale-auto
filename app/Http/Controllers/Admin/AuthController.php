<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ThrottlesLogins;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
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
        return Inertia::render('Admin/Login');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureNotRateLimited($request, 'platform');

        if (! Auth::guard('platform')->attempt([...$credentials, 'is_active' => true])) {
            $this->failedLogin($request, 'platform');
        }

        $this->clearLoginAttempts($request, 'platform');
        $request->session()->regenerate();

        $admin = Auth::guard('platform')->user();
        $admin->forceFill(['last_login_at' => now()])->save();
        $audit->log('platform.login', $admin);

        return redirect()->intended(route('admin.tenants.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
