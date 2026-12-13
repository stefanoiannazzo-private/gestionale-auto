<?php

namespace Tests\Feature\Platform;

use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Services\Platform\TenantProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SuperadminTenantManagementTest extends TestCase
{
    use RefreshDatabase;

    private function newTenantPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rivenditore Prova',
            'slug' => 'prova',
            'domain_type' => 'platform_subdomain',
            'host' => 'prova.piattaforma.test',
            'admin_name' => 'Anna Admin',
            'admin_email' => 'anna@esempio.test',
        ], $overrides);
    }

    public function test_superadmin_logs_in_from_central_host(): void
    {
        $admin = $this->makeSuperadmin();

        $this->post(self::CENTRAL.'/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(self::CENTRAL.'/admin/tenants');
        $this->assertAuthenticatedAs($admin, 'platform');
    }

    public function test_superadmin_creates_tenant_with_first_admin_and_one_time_link(): void
    {
        $admin = $this->makeSuperadmin();

        $response = $this->actingAs($admin, 'platform')->post(self::CENTRAL.'/admin/tenants', $this->newTenantPayload());

        $tenant = Tenant::query()->where('slug', 'prova')->firstOrFail();
        $response->assertRedirect(self::CENTRAL.'/admin/tenants/'.$tenant->id);
        $response->assertSessionHas('invitation_url');

        $this->assertSame(TenantStatus::Pending, $tenant->status);
        $domain = TenantDomain::query()->where('host', 'prova.piattaforma.test')->firstOrFail();
        $this->assertTrue($domain->is_primary);
        $this->assertNotNull($domain->verified_at);

        $firstAdmin = app(TenantContext::class)->run($tenant, fn () => User::query()->firstOrFail());
        $this->assertSame('anna@esempio.test', $firstAdmin->email);
        $this->assertTrue($firstAdmin->isAdmin());
        $this->assertSame(UserStatus::Invited, $firstAdmin->status);
        $this->assertNull($firstAdmin->password);

        // Il token in chiaro non è salvato.
        $url = session('invitation_url');
        $token = basename($url);
        $this->assertDatabaseMissing('user_invitations', ['token_hash' => $token]);
        $this->assertDatabaseHas('user_invitations', ['token_hash' => hash('sha256', $token)]);
        $this->assertTrue(AuditLog::query()->where('action', 'tenant.created')->where('tenant_id', $tenant->id)->exists());
    }

    public function test_custom_domain_starts_unverified_and_tenant_cannot_activate_without_verified_domain(): void
    {
        $admin = $this->makeSuperadmin();
        $this->actingAs($admin, 'platform')->post(self::CENTRAL.'/admin/tenants', $this->newTenantPayload([
            'domain_type' => 'custom',
            'host' => 'www.rivenditore-prova.test',
        ]));
        $tenant = Tenant::query()->where('slug', 'prova')->firstOrFail();

        $this->actingAs($admin, 'platform')->post(self::CENTRAL."/admin/tenants/{$tenant->id}/activate")->assertSessionHas('error');
        $this->assertSame(TenantStatus::Pending, $tenant->fresh()->status);

        $domain = $tenant->domains()->firstOrFail();
        $this->actingAs($admin, 'platform')->post(self::CENTRAL."/admin/tenants/{$tenant->id}/domains/{$domain->id}/verify");
        $this->actingAs($admin, 'platform')->post(self::CENTRAL."/admin/tenants/{$tenant->id}/activate")->assertSessionHas('status');
        $this->assertSame(TenantStatus::Active, $tenant->fresh()->status);

        $this->get('http://www.rivenditore-prova.test/')->assertOk();
    }

    public function test_platform_subdomain_must_belong_to_base_domain_and_central_hosts_are_reserved(): void
    {
        $admin = $this->makeSuperadmin();

        $this->actingAs($admin, 'platform')->post(self::CENTRAL.'/admin/tenants', $this->newTenantPayload(['host' => 'prova.altrodominio.test']))
            ->assertSessionHasErrors('host');
        $this->actingAs($admin, 'platform')->post(self::CENTRAL.'/admin/tenants', $this->newTenantPayload(['domain_type' => 'custom', 'host' => 'admin.piattaforma.test']))
            ->assertSessionHasErrors('host');
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_domain_of_one_tenant_cannot_be_managed_through_another_tenant_url(): void
    {
        $admin = $this->makeSuperadmin();
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $domainB = $beta->domains()->firstOrFail();

        $this->actingAs($admin, 'platform')
            ->delete(self::CENTRAL."/admin/tenants/{$alfa->id}/domains/{$domainB->id}")
            ->assertNotFound();
        $this->assertDatabaseHas('tenant_domains', ['id' => $domainB->id]);
    }

    public function test_full_activation_flow_first_admin_activates_account_on_tenant_domain(): void
    {
        $admin = $this->makeSuperadmin();
        $this->actingAs($admin, 'platform')->post(self::CENTRAL.'/admin/tenants', $this->newTenantPayload());
        $url = session('invitation_url');
        $tenant = Tenant::query()->where('slug', 'prova')->firstOrFail();
        $this->actingAs($admin, 'platform')->post(self::CENTRAL."/admin/tenants/{$tenant->id}/activate");

        $this->assertStringStartsWith('http://prova.piattaforma.test', $url);
        $path = parse_url($url, PHP_URL_PATH);

        // Lo stesso link su un altro tenant non funziona.
        $other = $this->makeTenant('altro');
        $this->get($this->tenantUrl($other, $path))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('token', null));

        $this->get($this->tenantUrl($tenant, $path))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('email', 'anna@esempio.test'));

        $this->post($this->tenantUrl($tenant, $path), ['password' => 'NuovaPassword2026', 'password_confirmation' => 'NuovaPassword2026'])
            ->assertRedirect($this->tenantUrl($tenant, '/gestionale'));
        $this->get($this->tenantUrl($tenant, '/gestionale'))->assertOk();

        // Monouso.
        auth('web')->logout();
        $this->get($this->tenantUrl($tenant, $path))->assertInertia(fn (AssertableInertia $p) => $p->where('token', null));
    }

    public function test_suspension_closes_existing_sessions_and_hides_site(): void
    {
        $admin = $this->makeSuperadmin();
        $alfa = $this->makeTenant('alfa');
        $user = $this->makeUser($alfa);

        $this->loginTenantUser($user)->get($this->tenantUrl($alfa, '/gestionale'))->assertOk();

        $this->actingAs($admin, 'platform')
            ->post(self::CENTRAL."/admin/tenants/{$alfa->id}/suspend", ['reason' => 'Prova sospensione'])
            ->assertSessionHas('status');
        $this->assertSame(TenantStatus::Suspended, $alfa->fresh()->status);

        // La sessione già aperta non è più valida: risposta di sospensione e logout.
        $this->loginTenantUser($user)->get($this->tenantUrl($alfa, '/gestionale'))
            ->assertStatus(503)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertGuest('web');

        $this->post($this->tenantUrl($alfa, '/gestionale/login'), ['email' => $user->email, 'password' => self::PASSWORD])->assertStatus(503);
        $this->get($this->tenantUrl($alfa, '/'))->assertStatus(503)->assertDontSee($alfa->name);

        $this->assertTrue(AuditLog::query()->where('action', 'tenant.suspended')->where('tenant_id', $alfa->id)->exists());

        // Riattivazione.
        $this->actingAs($admin, 'platform')->post(self::CENTRAL."/admin/tenants/{$alfa->id}/activate");
        $this->get($this->tenantUrl($alfa, '/'))->assertOk();
    }

    public function test_suspension_deletes_database_sessions_of_tenant_users_only(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->makeSuperadmin();
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $userA = $this->makeUser($alfa);
        $userB = $this->makeUser($beta);

        \DB::table('sessions')->insert([
            ['id' => 'sessA', 'user_id' => $userA->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'sessB', 'user_id' => $userB->id, 'payload' => '', 'last_activity' => time()],
        ]);

        app(TenantProvisioner::class)->suspend($alfa, 'test');

        $this->assertDatabaseMissing('sessions', ['id' => 'sessA']);
        $this->assertDatabaseHas('sessions', ['id' => 'sessB']);
    }

    public function test_superadmin_tenant_list_and_detail_render(): void
    {
        $admin = $this->makeSuperadmin();
        $alfa = $this->makeTenant('alfa');
        $this->makeUser($alfa);

        $this->actingAs($admin, 'platform')->get(self::CENTRAL.'/admin/tenants')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Tenants/Index')->has('tenants.data', 1));

        $this->actingAs($admin, 'platform')->get(self::CENTRAL."/admin/tenants/{$alfa->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Tenants/Show')
                ->has('admins', 1)
                ->missing('admins.0.password'));
    }
}
