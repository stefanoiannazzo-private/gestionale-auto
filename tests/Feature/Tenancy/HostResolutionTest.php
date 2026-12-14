<?php

namespace Tests\Feature\Tenancy;

use App\Enums\DomainType;
use App\Enums\TenantStatus;
use App\Models\TenantDomain;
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

    public function test_active_tenant_serves_indexable_site_at_root_and_private_gestionale(): void
    {
        $tenant = $this->makeTenant('alfa');

        $this->get($this->tenantUrl($tenant, '/'))->assertOk()->assertSee($tenant->name)->assertHeaderMissing('X-Robots-Tag');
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

    public function test_superadmin_area_can_live_under_admin_on_an_allowed_tenant_domain(): void
    {
        $tenant = $this->makeTenant('alfa');
        $altro = $this->makeTenant('beta');
        $admin = $this->makeSuperadmin();
        config(['platform.admin_path_hosts' => ['alfa.piattaforma.test']]);

        $this->get($this->tenantUrl($tenant, '/admin/login'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($admin, 'platform')->get($this->tenantUrl($tenant, '/admin/tenants'))->assertOk();
        // Il resto del dominio resta il sito del tenant; gli altri domini tenant non espongono /admin.
        $this->get($this->tenantUrl($tenant, '/'))->assertOk()->assertSee($tenant->name);
        $this->get($this->tenantUrl($altro, '/admin/login'))->assertNotFound();
        // Un superadmin non diventa utente del gestionale del tenant.
        $this->get($this->tenantUrl($tenant, '/gestionale'))->assertRedirect();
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

    public function test_secondary_domain_redirects_to_primary_keeping_path(): void
    {
        $tenant = $this->makeTenant('alfa');
        $www = new TenantDomain(['host' => 'www.rivenditore.test', 'type' => DomainType::Custom, 'is_primary' => false]);
        $www->tenant_id = $tenant->id;
        $www->verified_at = now();
        $www->save();

        $this->get('http://www.rivenditore.test/veicoli?tipo=auto')->assertRedirect('http://alfa.piattaforma.test/veicoli?tipo=auto')->assertStatus(301);
        // Un invio di modulo non viene reindirizzato (perderebbe i dati).
        $this->post('http://www.rivenditore.test/richieste', [])->assertStatus(302)->assertSessionHas('inquiry_sent');
    }

    public function test_forwarded_headers_are_trusted_only_when_configured(): void
    {
        $this->makeTenant('alfa');
        $headers = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'];

        $this->get('http://alfa.piattaforma.test/', $headers)->assertOk()->assertSee('http://alfa.piattaforma.test', false);
        config(['app.trusted_proxies' => '*']);
        $this->get('http://alfa.piattaforma.test/', $headers)->assertOk()->assertSee('https://alfa.piattaforma.test', false);
    }
}
