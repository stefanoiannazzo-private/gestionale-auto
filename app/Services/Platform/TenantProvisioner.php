<?php

namespace App\Services\Platform;

use App\Enums\DomainType;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Publishing\PublicationService;
use App\Services\Vehicles\MakeCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Provisioning dei tenant: unico punto in cui si creano tenant e primo amministratore.
 * Invocato solo dall'area superadmin o dal seed dimostrativo locale.
 */
class TenantProvisioner
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly InvitationService $invitations,
        private readonly AuditLogger $audit,
        private readonly MakeCatalog $catalog,
    ) {}

    /**
     * @param  array{name: string, slug: string, host: string, domain_type: DomainType, admin_name: string, admin_email: string}  $data
     * @return array{tenant: Tenant, admin: User, invitation_url: string}
     */
    public function create(array $data, ?PlatformAdmin $by = null): array
    {
        return DB::transaction(function () use ($data, $by) {
            $tenant = new Tenant(['name' => $data['name'], 'slug' => $data['slug']]);
            $tenant->status = TenantStatus::Pending;
            $tenant->save();

            $domain = new TenantDomain([
                'host' => TenantDomain::normalizeHost($data['host']),
                'type' => $data['domain_type'],
                'is_primary' => true,
            ]);
            // I sottodomini della piattaforma sono controllati da COMETOWEB: verificati alla creazione.
            // I domini personalizzati restano da verificare (D-005).
            if ($data['domain_type'] === DomainType::PlatformSubdomain) {
                $domain->verified_at = now();
            }
            $tenant->domains()->save($domain);

            $admin = $this->context->run($tenant, function () use ($data) {
                $user = new User(['name' => $data['admin_name'], 'email' => strtolower($data['admin_email'])]);
                $user->role = UserRole::Admin;
                $user->status = UserStatus::Invited;
                $user->save();
                $this->catalog->seedDefaults();

                return $user;
            });

            $url = $this->invitations->issue($tenant->fresh(), $admin, $by?->getKey());

            $this->audit->log('tenant.created', $tenant, [
                'slug' => $tenant->slug,
                'host' => $domain->host,
                'first_admin_email' => $admin->email,
            ], $tenant->getKey());

            return ['tenant' => $tenant, 'admin' => $admin, 'invitation_url' => $url];
        });
    }

    public function activate(Tenant $tenant): void
    {
        if (! $tenant->domains()->whereNotNull('verified_at')->exists()) {
            throw new \DomainException('Il tenant deve avere almeno un dominio verificato per essere attivato.');
        }

        $tenant->status = TenantStatus::Active;
        $tenant->activated_at ??= now();
        $tenant->suspended_at = null;
        $tenant->suspension_reason = null;
        $tenant->save();

        $this->audit->log('tenant.activated', $tenant, [], $tenant->getKey());
    }

    public function suspend(Tenant $tenant, string $reason): int
    {
        return DB::transaction(function () use ($tenant, $reason) {
            $tenant->status = TenantStatus::Suspended;
            $tenant->suspended_at = now();
            $tenant->suspension_reason = $reason;
            $tenant->save();

            // Invalida subito le sessioni database degli utenti del tenant.
            // In ogni caso il middleware EnsureTenantUser rifiuta le richieste di un tenant sospeso.
            $userIds = User::query()->withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->pluck('id');
            if (config('session.driver') === 'database' && $userIds->isNotEmpty()) {
                DB::table(config('session.table', 'sessions'))->whereIn('user_id', $userIds)->delete();
            }

            $this->audit->log('tenant.suspended', $tenant, ['reason' => $reason], $tenant->getKey());

            // D-010: annunci ritirati dai portali esterni nella stessa transazione (eventi outbox).
            return $this->context->run($tenant, fn () => app(PublicationService::class)->withdrawForSuspension());
        });
    }
}
