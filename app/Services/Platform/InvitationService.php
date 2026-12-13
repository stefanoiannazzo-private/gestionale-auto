<?php

namespace App\Services\Platform;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Link di attivazione monouso per gli utenti dei tenant.
 * Il token in chiaro viene restituito una sola volta al chiamante e non è salvato.
 */
class InvitationService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Crea un nuovo invito (revocando i precedenti ancora validi) e restituisce l'URL di attivazione.
     */
    public function issue(Tenant $tenant, User $user, ?int $platformAdminId = null, ?int $userId = null): string
    {
        return $this->context->run($tenant, function (Tenant $tenant) use ($user, $platformAdminId, $userId) {
            UserInvitation::query()
                ->where('user_id', $user->getKey())
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $token = Str::random(64);

            UserInvitation::query()->create([
                'user_id' => $user->getKey(),
                'token_hash' => UserInvitation::hashToken($token),
                'expires_at' => now()->addHours((int) config('platform.invitation_ttl_hours')),
                'created_by_platform_admin_id' => $platformAdminId,
                'created_by_user_id' => $userId,
            ]);

            return $this->url($tenant, $token);
        });
    }

    /**
     * Cerca un invito valido nel tenant del contesto corrente.
     */
    public function findUsable(string $token): ?UserInvitation
    {
        $invitation = UserInvitation::query()
            ->where('token_hash', UserInvitation::hashToken($token))
            ->first();

        return $invitation?->isUsable() ? $invitation : null;
    }

    public function url(Tenant $tenant, string $token): string
    {
        $host = $tenant->primaryDomain?->host ?? $tenant->domains()->orderByDesc('is_primary')->value('host');
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);

        return $scheme.'://'.$host.($port ? ':'.$port : '').'/'.config('platform.gestionale_path').'/invito/'.$token;
    }
}
