<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Audit\AuditLogger;
use App\Services\Platform\InvitationService;
use App\Services\Users\AccessLinkMailer;
use App\Services\Users\UserManagementService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recupero accesso in autonomia. La risposta è identica che l'email esista o no
 * (nessuna enumerazione degli utenti); il link vale 2 ore, una sola volta, solo su questo tenant.
 */
class PasswordResetController extends Controller
{
    public const GENERIC = 'Se l\'indirizzo corrisponde a un utente attivo, riceverà a breve un\'email con il link per reimpostare la password.';

    public function create(): Response
    {
        return Inertia::render('Gestionale/ForgotPassword');
    }

    public function store(Request $request, TenantContext $context, InvitationService $links, AccessLinkMailer $mailer, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $email = strtolower($data['email']);

        $key = 'pwd-reset|'.$email.'|'.$request->getHost();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->with('status', self::GENERIC);
        }
        RateLimiter::hit($key, 900);

        $user = User::query()->people()->where('email', $email)->where('status', UserStatus::Active->value)->first();
        if ($user) {
            $tenant = $context->getOrFail();
            $url = $links->issue($tenant, $user, null, null, UserInvitation::PASSWORD_RESET);
            $mailer->send($tenant, $user, $url, UserInvitation::PASSWORD_RESET);
            $audit->log('user.password_reset_requested', $user, [], $context->id());
        }

        return back()->with('status', self::GENERIC);
    }

    public function show(string $token, InvitationService $links): Response
    {
        $link = $links->findUsable($token, UserInvitation::PASSWORD_RESET);

        return Inertia::render('Gestionale/ResetPassword', [
            'token' => $link ? $token : null,
            'email' => $link?->user->email,
        ]);
    }

    public function update(Request $request, string $token, InvitationService $links, UserManagementService $users, TenantContext $context, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
        ]);

        $user = DB::transaction(function () use ($token, $links, $data) {
            $link = $links->findUsable($token, UserInvitation::PASSWORD_RESET);
            abort_if($link === null, 410, 'Link non valido o scaduto.');
            $link = $link->newQuery()->lockForUpdate()->findOrFail($link->id);
            abort_unless($link->isUsable(), 410, 'Link non valido o scaduto.');

            $link->used_at = now();
            $link->save();

            $user = $link->user;
            abort_unless($user->status === UserStatus::Active, 410, 'Utente non attivo.');
            $user->password = $data['password'];
            $user->setRememberToken(null);
            $user->save();

            return $user;
        });

        // Le altre sessioni aperte vengono chiuse.
        $users->closeSessions($user);
        $audit->log('user.password_reset', $user, [], $context->id());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('tenant_id', $context->idOrFail());

        return redirect()->route('gestionale.dashboard')->with('status', 'Password aggiornata.');
    }
}
