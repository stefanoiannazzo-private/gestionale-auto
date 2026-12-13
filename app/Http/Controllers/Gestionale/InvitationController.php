<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Platform\InvitationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Attivazione dell'account tramite link monouso. Il link vale solo sull'host del proprio tenant:
 * la ricerca dell'invito è limitata dal TenantScope.
 */
class InvitationController extends Controller
{
    public function show(string $token, InvitationService $invitations): Response
    {
        $invitation = $invitations->findUsable($token);

        return Inertia::render('Gestionale/AcceptInvitation', [
            'token' => $invitation ? $token : null,
            'email' => $invitation?->user->email,
            'name' => $invitation?->user->name,
        ]);
    }

    public function store(Request $request, string $token, InvitationService $invitations, TenantContext $context, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
        ]);

        $user = DB::transaction(function () use ($token, $invitations, $data) {
            $invitation = $invitations->findUsable($token);
            abort_if($invitation === null, 410, 'Link non valido o scaduto.');

            // Blocca la riga per impedire un doppio utilizzo concorrente.
            $invitation = $invitation->newQuery()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless($invitation->isUsable(), 410, 'Link non valido o scaduto.');

            $invitation->used_at = now();
            $invitation->save();

            $user = $invitation->user;
            abort_if($user->status === UserStatus::Disabled, 410, 'Utente disattivato.');
            $user->password = $data['password'];
            $user->status = UserStatus::Active;
            $user->email_verified_at ??= now();
            $user->save();

            return $user;
        });

        $audit->log('user.invitation_accepted', $user, [], $context->id());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('tenant_id', $context->idOrFail());

        return redirect()->route('gestionale.dashboard')->with('status', 'Account attivato.');
    }
}
