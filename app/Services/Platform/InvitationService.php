<?php

namespace App\Services\Platform;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Link monouso per gli utenti dei tenant: attivazione (invito) e recupero accesso.
 * Il token in chiaro viene restituito una sola volta al chiamante e non è salvato.
 */
class InvitationService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Crea un nuovo link (revocando i precedenti ancora validi dello stesso tipo) e ne restituisce l'URL.
     */
    public function issue(Tenant $tenant, User $user, ?int $platformAdminId = null, ?int $userId = null, string $purpose = UserInvitation::ACTIVATION): string
    {
        return $this->context->run($tenant, function (Tenant $tenant) use ($user, $platformAdminId, $userId, $purpose) {
            $this->revoke($user, $purpose);

            $token = Str::random(64);
            $ttlHours = $purpose === UserInvitation::PASSWORD_RESET ? 2 : (int) config('platform.invitation_ttl_hours');

            UserInvitation::query()->create([
                'user_id' => $user->getKey(),
                'purpose' => $purpose,
                'token_hash' => UserInvitation::hashToken($token),
                'expires_at' => now()->addHours($ttlHours),
                'created_by_platform_admin_id' => $platformAdminId,
                'created_by_user_id' => $userId,
            ]);

            return $this->url($tenant, $token, $purpose);
        });
    }

    /** Revoca i link ancora validi dell'utente (di un tipo o di tutti). Va chiamato nel contesto del tenant. */
    public function revoke(User $user, ?string $purpose = null): void
    {
        UserInvitation::query()
            ->where('user_id', $user->getKey())
            ->when($purpose, fn ($q) => $q->where('purpose', $purpose))
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Cerca un link valido del tipo indicato nel tenant del contesto corrente.
     */
    public function findUsable(string $token, string $purpose = UserInvitation::ACTIVATION): ?UserInvitation
    {
        $invitation = UserInvitation::query()
            ->where('token_hash', UserInvitation::hashToken($token))
            ->where('purpose', $purpose)
            ->first();

        return $invitation?->isUsable() ? $invitation : null;
    }

    public function url(Tenant $tenant, string $token, string $purpose = UserInvitation::ACTIVATION): string
    {
        $host = $tenant->primaryDomain?->host ?? $tenant->domains()->orderByDesc('is_primary')->value('host');
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);
        $segment = $purpose === UserInvitation::PASSWORD_RESET ? 'reimposta-password' : 'invito';

        return $scheme.'://'.$host.($port ? ':'.$port : '').'/'.config('platform.gestionale_path').'/'.$segment.'/'.$token;
    }
}
