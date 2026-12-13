<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HostResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_host_is_rejected(): void
    {
        $this->get('http://sconosciuto.example.com/')->assertNotFound();
        $this->get('http://sconosciuto.example.com/gestionale/login')->assertNotFound();
        $this->get('http://sconosciuto.example.com/admin/login')->assertNotFound();
    }

    public function test_unverified_domain_is_rejected(): void
    {
        $this->makeTenant('nonverificato', TenantStatus::Active, verified: false);

        $this->get($this->tenantUrl('nonverificato', '/'))->assertNotFound();
    }

    public function test_pending_tenant_is_not_reachable(): void
    {
        $this->makeTenant('inattesa', TenantStatus::Pending);

        $this->get($this->tenantUrl('inattesa', '/'))->assertNotFound();
        $this->get($this->tenantUrl('inattesa', '/gestionale/login'))->assertNotFound();
    }

    public function test_active_tenant_serves_site_at_root_and_gestionale_under_path(): void
    {
        $tenant = $this->makeTenant('alfa');

        $this->get($this->tenantUrl($tenant, '/'))->assertOk()->assertSee($tenant->name)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get($this->tenantUrl($tenant, '/gestionale/login'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_superadmin_area_is_not_reachable_from_tenant_domains(): void
    {
        $tenant = $this->makeTenant('alfa');
        $admin = $this->makeSuperadmin();

        $this->get($this->tenantUrl($tenant, '/admin/login'))->assertNotFound();
        // Anche con una sessione superadmin valida, i domini tenant non espongono l'area globale.
        $this->actingAs($admin, 'platform')->get($this->tenantUrl($tenant, '/admin/tenants'))->assertNotFound();
    }

    public function test_gestionale_is_not_reachable_from_central_host(): void
    {
        $this->get(self::CENTRAL.'/gestionale/login')->assertNotFound();
        $this->get(self::CENTRAL.'/')->assertRedirect(self::CENTRAL.'/admin/tenants');
    }

    public function test_tenant_cannot_be_selected_through_request_parameters_or_headers(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');

        $this->get($this->tenantUrl($alfa, '/?tenant_id='.$beta->id), ['X-Tenant-Id' => (string) $beta->id, 'X-Forwarded-Host' => 'beta.piattaforma.test'])
            ->assertOk()
            ->assertSee($alfa->name)
            ->assertDontSee($beta->name);
    }

    public function test_no_public_registration_or_self_provisioning_endpoints_exist(): void
    {
        $tenant = $this->makeTenant('alfa');

        $this->post(self::CENTRAL.'/register', ['name' => 'X'])->assertNotFound();
        $this->post(self::CENTRAL.'/admin/register', ['name' => 'X'])->assertNotFound();
        // Creazione tenant senza sessione superadmin: rimanda al login, nulla viene creato.
        $this->post(self::CENTRAL.'/admin/tenants', ['name' => 'X', 'slug' => 'x'])->assertRedirect(self::CENTRAL.'/admin/login');
        $this->post($this->tenantUrl($tenant, '/register'), [])->assertNotFound();
        $this->post($this->tenantUrl($tenant, '/gestionale/register'), [])->assertNotFound();
        $this->post($this->tenantUrl($tenant, '/admin/tenants'), ['name' => 'X', 'slug' => 'x'])->assertNotFound();

        $this->assertDatabaseMissing('tenants', ['slug' => 'x']);
    }
}
