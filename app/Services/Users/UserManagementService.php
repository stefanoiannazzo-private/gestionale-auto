<?php

namespace App\Services\Users;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Audit\AuditLogger;
use App\Services\Platform\InvitationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Gestione utenti del tenant corrente. Regole:
 * - solo ruoli del catalogo (admin/operator): nessun ruolo o privilegio di piattaforma;
 * - permessi aggiuntivi solo tra quelli concedibili agli operatori;
 * - il tenant non si cambia mai (tenant_id immutabile, contesto dall'host);
 * - deve restare sempre almeno un amministratore attivo;
 * - nessuno può disattivare se stesso o cambiarsi ruolo/permessi.
 */
class UserManagementService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly InvitationService $links,
        private readonly AccessLinkMailer $mailer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, role: UserRole, permissions: list<string>}  $data
     * @return array{user: User, link: string|null, emailed: bool}
     */
    public function invite(array $data, User $actor): array
    {
        $user = DB::transaction(function () use ($data) {
            $user = new User(['name' => $data['name'], 'email' => strtolower($data['email'])]);
            $user->role = $data['role'];
            $user->permissions = $this->sanitizePermissions($data['role'], $data['permissions']);
            $user->status = UserStatus::Invited;
            $user->save();

            return $user;
        });

        $this->audit->log('user.invited', $user, ['email' => $user->email, 'role' => $user->role->value], $this->context->id());

        return ['user' => $user, ...$this->sendLink($user, $actor, UserInvitation::ACTIVATION)];
    }

    /**
     * @param  array{name: string, email: string, role: UserRole, permissions: list<string>}  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        $changesAuthority = $data['role'] !== $user->role
            || $this->sanitizePermissions($data['role'], $data['permissions']) !== ($user->permissions ?? []);

        if ($actor->is($user) && $changesAuthority) {
            throw new UserManagementException('Non puoi modificare il tuo ruolo o i tuoi permessi.');
        }

        return DB::transaction(function () use ($user, $data) {
            $this->lockAdmins();
            $user->refresh();

            if ($user->role === UserRole::Admin && $data['role'] !== UserRole::Admin) {
                $this->assertAnotherActiveAdmin($user);
            }

            $before = ['email' => $user->email, 'role' => $user->role->value, 'permissions' => $user->permissions ?? []];
            $emailChanged = strtolower($data['email']) !== $user->email;

            $user->name = $data['name'];
            $user->email = strtolower($data['email']);
            $user->role = $data['role'];
            $user->permissions = $this->sanitizePermissions($data['role'], $data['permissions']);
            $user->save();

            if ($emailChanged) {
                // I link già emessi erano destinati al vecchio indirizzo.
                $this->links->revoke($user);
            }

            $after = ['email' => $user->email, 'role' => $user->role->value, 'permissions' => $user->permissions ?? []];
            $this->audit->log('user.updated', $user, ['before' => $before, 'after' => $after], $this->context->id());

            return $user;
        });
    }

    public function disable(User $user, User $actor): void
    {
        if ($actor->is($user)) {
            throw new UserManagementException('Non puoi disattivare il tuo account.');
        }

        DB::transaction(function () use ($user) {
            $this->lockAdmins();
            $user->refresh();

            if ($user->role === UserRole::Admin) {
                $this->assertAnotherActiveAdmin($user);
            }

            $user->status = UserStatus::Disabled;
            $user->disabled_at = now();
            $user->save();

            $this->links->revoke($user);
            $this->closeSessions($user);
        });

        $this->audit->log('user.disabled', $user, [], $this->context->id());
    }

    /** Riattiva un utente disattivato: torna attivo se aveva una password, altrimenti invitato. */
    public function enable(User $user): void
    {
        $user->status = $user->password ? UserStatus::Active : UserStatus::Invited;
        $user->disabled_at = null;
        $user->save();

        $this->audit->log('user.enabled', $user, [], $this->context->id());
    }

    /**
     * Nuovo link di attivazione (utente invitato) o di recupero accesso (utente attivo).
     *
     * @return array{link: string|null, emailed: bool}
     */
    public function sendAccessLink(User $user, User $actor): array
    {
        $purpose = match ($user->status) {
            UserStatus::Invited => UserInvitation::ACTIVATION,
            UserStatus::Active => UserInvitation::PASSWORD_RESET,
            UserStatus::Disabled => throw new UserManagementException('Riattiva l\'utente prima di inviargli un link di accesso.'),
        };

        $result = $this->sendLink($user, $actor, $purpose);
        $this->audit->log('user.access_link_issued', $user, ['purpose' => $purpose, 'emailed' => $result['emailed']], $this->context->id());

        return $result;
    }

    /** Elimina le sessioni database dell'utente (EnsureTenantUser blocca comunque le altre). */
    public function closeSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }

    /**
     * @param  list<string>  $requested
     * @return list<string>
     */
    public function sanitizePermissions(UserRole $role, array $requested): array
    {
        if ($role === UserRole::Admin) {
            return [];
        }

        $allowed = array_map(fn (Permission $p) => $p->value, Permission::grantableToOperator());
        $invalid = array_diff($requested, $allowed);
        if ($invalid !== []) {
            throw new UserManagementException('Permessi non concedibili: '.implode(', ', $invalid));
        }

        $clean = array_values(array_unique($requested));
        sort($clean);

        return $clean;
    }

    /**
     * @return array{link: string|null, emailed: bool}
     */
    private function sendLink(User $user, User $actor, string $purpose): array
    {
        $tenant = $this->context->getOrFail();
        $url = $this->links->issue($tenant, $user, null, $actor->id, $purpose);
        $emailed = $this->mailer->send($tenant, $user, $url, $purpose);

        // Senza email reale il link viene mostrato una sola volta all'amministratore.
        return ['link' => $emailed ? null : $url, 'emailed' => $emailed];
    }

    /** Serializza le modifiche concorrenti sugli amministratori del tenant. */
    private function lockAdmins(): void
    {
        User::query()->people()->where('role', UserRole::Admin->value)->lockForUpdate()->get(['id']);
    }

    private function assertAnotherActiveAdmin(User $user): void
    {
        $others = User::query()->people()
            ->where('role', UserRole::Admin->value)
            ->where('status', UserStatus::Active->value)
            ->whereKeyNot($user->id)
            ->count();

        if ($others === 0) {
            throw new UserManagementException('Deve restare almeno un amministratore attivo.');
        }
    }
}
