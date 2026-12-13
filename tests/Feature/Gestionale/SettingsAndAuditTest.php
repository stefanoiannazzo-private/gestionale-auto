<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Models\TenantSetting;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SettingsAndAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_saves_settings_and_vat_number_stays_a_string(): void
    {
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'admin@alfa.test');

        $this->loginTenantUser($admin)->put($this->tenantUrl($alfa, '/gestionale/impostazioni'), [
            'display_name' => 'Alfa Auto',
            'vat_number' => '01234567890',
            'phone' => '+39 011 000000',
            'address_postal_code' => '10100',
            'show_negotiating_on_site' => false,
        ])->assertSessionHas('status');

        $settings = app(TenantContext::class)->run($alfa, fn () => TenantSetting::current());
        $this->assertSame('01234567890', $settings->vat_number);
        $this->assertFalse($settings->show_negotiating_on_site);

        $this->loginTenantUser($admin)->put($this->tenantUrl($alfa, '/gestionale/impostazioni'), ['address_postal_code' => '1010'])
            ->assertSessionHasErrors('address_postal_code');
    }

    public function test_settings_are_separate_per_tenant(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $adminA = $this->makeUser($alfa, UserRole::Admin, 'a@alfa.test');
        $adminB = $this->makeUser($beta, UserRole::Admin, 'b@beta.test');

        $this->loginTenantUser($adminA)->put($this->tenantUrl($alfa, '/gestionale/impostazioni'), ['display_name' => 'Solo Alfa']);

        $this->loginTenantUser($adminB)->get($this->tenantUrl($beta, '/gestionale/impostazioni'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('settings.display_name', null));
    }

    public function test_audit_shows_only_own_tenant_events(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $adminA = $this->makeUser($alfa, UserRole::Admin, 'a@alfa.test');
        $adminB = $this->makeUser($beta, UserRole::Admin, 'b@beta.test');

        $this->loginTenantUser($adminB)->post($this->tenantUrl($beta, '/gestionale/utenti'), ['name' => 'Segreto Beta', 'email' => 's@beta.test', 'role' => 'operator']);
        $this->loginTenantUser($adminA)->post($this->tenantUrl($alfa, '/gestionale/utenti'), ['name' => 'Nuovo Alfa', 'email' => 'n@alfa.test', 'role' => 'operator']);

        $this->loginTenantUser($adminA)->get($this->tenantUrl($alfa, '/gestionale/attivita'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Gestionale/Audit/Index')
                ->has('logs.data', 1)
                ->where('logs.data.0.action', 'Utente invitato')
                ->where('logs.data.0.subject', 'Nuovo Alfa'));
    }

    public function test_user_pages_render(): void
    {
        $alfa = $this->makeTenant('alfa');
        $admin = $this->makeUser($alfa, UserRole::Admin, 'a@alfa.test');

        foreach (['/gestionale/utenti' => 'Gestionale/Users/Index', '/gestionale/utenti/nuovo' => 'Gestionale/Users/Form', "/gestionale/utenti/{$admin->id}" => 'Gestionale/Users/Form', '/gestionale/profilo' => 'Gestionale/Profile', '/gestionale/impostazioni' => 'Gestionale/Settings/Edit'] as $path => $component) {
            $this->loginTenantUser($admin)->get($this->tenantUrl($alfa, $path))->assertOk()
                ->assertInertia(fn (AssertableInertia $p) => $p->component($component)->missing('user.password'));
        }
    }
}
