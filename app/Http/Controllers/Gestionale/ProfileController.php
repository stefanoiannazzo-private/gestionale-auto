<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Gestionale/Profile', [
            'permissions' => collect($user->effectivePermissions())->map(fn ($p) => $p->label()),
        ]);
    }

    public function updatePassword(Request $request, AuditLogger $audit, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(12)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'La password attuale non è corretta.',
            'password.different' => 'La nuova password deve essere diversa da quella attuale.',
        ]);

        $user = $request->user();
        $user->password = $data['password'];
        $user->save();

        // Chiude le altre sessioni dell'utente, mantenendo quella corrente.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $audit->log('user.password_changed', $user, [], $context->id());

        return back()->with('status', 'Password cambiata. Le altre sessioni sono state chiuse.');
    }
}
