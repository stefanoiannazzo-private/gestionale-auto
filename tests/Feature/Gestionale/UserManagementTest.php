<?php

namespace Tests\Feature\Gestionale;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Mail\AccessLinkMail;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Users\UserManagementException;
use App\Services\Users\UserManagementService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Criteri di accettazione Fase 2: l'admin crea un operatore nel proprio tenant; l'operatore
 * non crea tenant o superadmin e non aggira i permessi con richieste dirette.
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function find(string $tenantSlug, string $email): ?User
    {
        $tenant = Tenant::query()->where('slug', $tenantSlug)->firstOrFail();

        return app(TenantContext::class)->run($tenant, fn () => User::query()->where('email', $email)->first());
    }

    public function test_admin_invites_an_operator_in_own_tenant_and_link_is_shown_without_real_email(): void
    {
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');

        $response = $this->loginTenantUser($admin)->post($this->tenantUrl($alfa, '/gestionale/utenti'), [
            'name' => 'Oscar Operatore',
            'email' => 'Oscar@Alfa.test',
            'role' => 'operator',
            'permissions' => ['audit.view'],
        ]);

        $operator = $this->find('alfa', 'oscar@alfa.test');
        $this->assertNotNull($operator);
        $response->assertRedirect($this->tenantUrl($alfa, '/gestionale/utenti/'.$operator->id));
        $response->assertSessionHas('access_link');
        $this->assertSame($alfa->id, $operator->tenant_id);
        $this->assertSame(UserRole::Operator, $operator->role);
        $this->assertSame(UserStatus::Invited, $operator->status);
        $this->assertSame(['audit.view'], $operator->permissions);

        // Il link porta all'attivazione sul dominio del tenant.
        $this->assertStringStartsWith('http://alfa.piattaforma.test/gestionale/invito/', session('access_link'));
    }

    public function test_with_a_real_mail_transport_the_link_is_emailed_and_not_shown(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');

        $this->loginTenantUser($admin)->post($this->tenantUrl($alfa, '/gestionale/utenti'), [
            'name' => 'Oscar', 'email' => 'oscar@alfa.test', 'role' => 'operator', 'permissions' => [],
        ])->assertSessionMissing('access_link');

        Mail::assertSent(AccessLinkMail::class, fn (AccessLinkMail $m) => $m->hasTo('oscar@alfa.test') && $m->purpose === UserInvitation::ACTIVATION);
    }

    public function test_operator_cannot_manage_users_or_escalate_with_direct_requests(): void
    {
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');
        $operator = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');

        $as = fn () => $this->loginTenantUser($operator);

        $as()->get($this->tenantUrl($alfa, '/gestionale/utenti'))->assertForbidden();
        $as()->post($this->tenantUrl($alfa, '/gestionale/utenti'), ['name' => 'X', 'email' => 'x@alfa.test', 'role' => 'admin'])->assertForbidden();
        $as()->put($this->tenantUrl($alfa, "/gestionale/utenti/{$operator->id}"), ['name' => 'Op', 'email' => 'op@alfa.test', 'role' => 'admin'])->assertForbidden();
        $as()->post($this->tenantUrl($alfa, "/gestionale/utenti/{$admin->id}/disattiva"))->assertForbidden();
        $as()->get($this->tenantUrl($alfa, '/gestionale/impostazioni'))->assertForbidden();
        $as()->get($this->tenantUrl($alfa, '/gestionale/attivita'))->assertForbidden();

        $this->assertSame(UserRole::Operator, $operator->fresh()->role);
        $this->assertSame(UserStatus::Active, $admin->fresh()->status);
        $this->assertSame(1, User::query()->withoutGlobalScopes()->where('role', 'admin')->count());
    }

    public function test_operator_cannot_reach_platform_features(): void
    {
        $alfa = $this->makeTenant('alfa');
        $operator = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');

        $this->loginTenantUser($operator)->post($this->tenantUrl($alfa, '/admin/tenants'), ['name' => 'X', 'slug' => 'x'])->assertNotFound();
        $this->post(self::CENTRAL.'/admin/login', ['email' => 'op@alfa.test', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('platform_admins', 0);
        $this->assertDatabaseMissing('tenants', ['slug' => 'x']);
    }

    public function test_unknown_roles_and_non_grantable_permissions_are_rejected(): void
    {
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');
        $url = $this->tenantUrl($alfa, '/gestionale/utenti');

        foreach (['superadmin', 'platform_admin', 'owner'] as $role) {
            $this->loginTenantUser($admin)->post($url, ['name' => 'X', 'email' => "{$role}@alfa.test", 'role' => $role])->assertSessionHasErrors('role');
        }
        // Permessi riservati agli admin non concedibili a un operatore.
        $this->loginTenantUser($admin)->post($url, ['name' => 'X', 'email' => 'x@alfa.test', 'role' => 'operator', 'permissions' => ['users.manage']])
            ->assertSessionHasErrors('permissions.0');
        $this->assertNull($this->find('alfa', 'x@alfa.test'));
    }

    public function test_tenant_id_in_payload_is_ignored_and_users_of_other_tenants_are_not_reachable(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');
        $userB = $this->makeUser($beta, UserRole::Operator, 'b@beta.test');

        $this->loginTenantUser($admin)->post($this->tenantUrl($alfa, '/gestionale/utenti'), [
            'name' => 'X', 'email' => 'x@alfa.test', 'role' => 'operator', 'tenant_id' => $beta->id,
        ]);
        $this->assertSame($alfa->id, $this->find('alfa', 'x@alfa.test')->tenant_id);
        $this->assertNull($this->find('beta', 'x@alfa.test'));

        foreach (['get' => '', 'put' => '', 'post' => '/disattiva'] as $method => $suffix) {
            $this->loginTenantUser($admin)->{$method}($this->tenantUrl($alfa, "/gestionale/utenti/{$userB->id}{$suffix}"), ['name' => 'Y', 'email' => 'y@beta.test', 'role' => 'admin'])
                ->assertNotFound();
        }
        $this->assertSame(UserStatus::Active, $userB->fresh()->status);
    }

    public function test_the_last_active_admin_cannot_be_removed_or_demoted(): void
    {
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');
        $admin2 = $this->makeUser($alfa, UserRole::Admin, 'admin2@alfa.test');

        // Nessuno modifica il proprio ruolo né si disattiva.
        $this->loginTenantUser($admin)->put($this->tenantUrl($alfa, "/gestionale/utenti/{$admin->id}"), ['name' => 'A', 'email' => 'admin@alfa.test', 'role' => 'operator'])
            ->assertSessionHas('error');
        $this->loginTenantUser($admin)->post($this->tenantUrl($alfa, "/gestionale/utenti/{$admin->id}/disattiva"))->assertSessionHas('error');

        // Con due admin attivi, uno può disattivare l'altro.
        $this->loginTenantUser($admin)->post($this->tenantUrl($alfa, "/gestionale/utenti/{$admin2->id}/disattiva"))->assertSessionHas('status');
        $this->assertSame(UserStatus::Disabled, $admin2->fresh()->status);

        // Riattivato e retrocesso a operatore: possibile, perché resta "admin" attivo.
        $this->loginTenantUser($admin)->post($this->tenantUrl($alfa, "/gestionale/utenti/{$admin2->id}/riattiva"));
        $this->loginTenantUser($admin)->put($this->tenantUrl($alfa, "/gestionale/utenti/{$admin2->id}"), ['name' => 'B', 'email' => 'admin2@alfa.test', 'role' => 'operator'])
            ->assertSessionHas('status');
        $this->assertSame(UserRole::Operator, $admin2->fresh()->role);

        // Ora "admin" è l'unico amministratore attivo: il servizio rifiuta la retrocessione anche se chiesta da altri.
        $this->expectException(UserManagementException::class);
        app(TenantContext::class)->run($alfa, fn () => app(UserManagementService::class)
            ->disable($admin->fresh(), $admin2->fresh()));
    }

    public function test_disabling_a_user_closes_open_sessions(): void
    {
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');
        $operator = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');
        DB::table('sessions')->insert(['id' => 'sess-op', 'user_id' => $operator->id, 'payload' => '', 'last_activity' => time()]);
        config(['session.driver' => 'database']);

        app(TenantContext::class)->run($alfa, fn () => app(UserManagementService::class)->disable($operator, $admin));
        config(['session.driver' => 'array']);

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-op']);
        // Anche una sessione ancora in mano al client viene chiusa al primo accesso.
        $this->loginTenantUser($operator->fresh())->get($this->tenantUrl($alfa, '/gestionale'))->assertRedirect($this->tenantUrl($alfa, '/gestionale/login'));
    }

    public function test_granted_permissions_take_effect_and_admin_only_permissions_never_apply_to_operators(): void
    {
        $alfa = $this->makeTenant('alfa');
        $operator = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');

        $this->assertFalse($operator->hasPermission(Permission::EconomicsView));

        // Anche se il dato venisse alterato nel database, i permessi riservati agli admin non valgono.
        DB::table('users')->where('id', $operator->id)->update(['permissions' => json_encode(['users.manage', 'economics.view', 'audit.view'])]);
        $operator = $operator->fresh();
        $this->assertTrue($operator->hasPermission(Permission::EconomicsView));
        $this->assertFalse($operator->hasPermission(Permission::UsersManage));

        $this->loginTenantUser($operator)->get($this->tenantUrl($alfa, '/gestionale/attivita'))->assertOk();
        $this->loginTenantUser($operator)->get($this->tenantUrl($alfa, '/gestionale/utenti'))->assertForbidden();
    }

    public function test_menu_permissions_are_shared_but_not_trusted(): void
    {
        $alfa = $this->makeTenant('alfa');
        $operator = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');

        $this->loginTenantUser($operator)->get($this->tenantUrl($alfa, '/gestionale'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('auth.can', fn ($can) => ! collect($can)->contains('users.manage')));
    }
}
