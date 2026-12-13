<?php

namespace App\Services\Users;

use App\Mail\AccessLinkMail;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Invia i link di accesso. Restituisce true solo se il messaggio è partito su un canale
 * email reale: con mailer "log"/"array" o in caso di errore restituisce false e il chiamante
 * mostra il link all'amministratore, che lo consegna a mano (D-006).
 */
class AccessLinkMailer
{
    public function send(Tenant $tenant, User $user, string $url, string $purpose): bool
    {
        try {
            // Con il mailer "log" (sviluppo) il messaggio finisce nel log locale, come previsto da Laravel.
            Mail::to($user->email)->send(new AccessLinkMail($tenant->name, $user->name, $url, $purpose));

            return $this->hasRealTransport();
        } catch (Throwable $e) {
            // Mai il link nei log: contiene il token.
            Log::warning('Invio email link di accesso non riuscito', ['tenant_id' => $tenant->id, 'user_id' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function hasRealTransport(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }
}
