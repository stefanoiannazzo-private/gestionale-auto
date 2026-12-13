<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_logs_in_on_own_tenant_domain(): void
    {
        $alfa = $this->makeTenant('alfa');
        $user = $this->makeUser($alfa, email: 'mario@esempio.test');

        $this->post($this->tenantUrl($alfa, '/gestionale/login'), ['email' => 'mario@esempio.test', 'password' => self::PASSWORD])
            ->assertRedirect($this->tenantUrl($alfa, '/gestionale'));

        $this->assertAuthenticatedAs($user, 'web');
        $this->get($this->tenantUrl($alfa, '/gestionale'))->assertOk();
    }

    public function test_credentials_of_another_tenant_are_rejected(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $this->makeUser($alfa, email: 'mario@esempio.test');

        $this->post($this->tenantUrl($beta, '/gestionale/login'), ['email' => 'mario@esempio.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_same_email_in_two_tenants_authenticates_only_the_local_account(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $this->makeUser($alfa, email: 'condiviso@esempio.test');
        $userB = $this->makeUser($beta, email: 'condiviso@esempio.test');

        $this->post($this->tenantUrl($beta, '/gestionale/login'), ['email' => 'condiviso@esempio.test', 'password' => self::PASSWORD]);

        $this->assertAuthenticatedAs($userB, 'web');
    }

    public function test_session_of_a_user_is_not_valid_on_another_tenant_host(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $userA = $this->makeUser($alfa);

        // Simula il riuso della sessione di A sul dominio di B.
        $this->loginTenantUser($userA)
            ->get($this->tenantUrl($beta, '/gestionale'))
            ->assertRedirect($this->tenantUrl($beta, '/gestionale/login'));
    }

    public function test_session_without_matching_tenant_marker_is_closed(): void
    {
        $alfa = $this->makeTenant('alfa');
        $user = $this->makeUser($alfa);

        $this->actingAs($user, 'web')
            ->withSession(['tenant_id' => 999])
            ->get($this->tenantUrl($alfa, '/gestionale'))
            ->assertRedirect($this->tenantUrl($alfa, '/gestionale/login'));
    }

    public function test_disabled_or_invited_users_cannot_log_in(): void
    {
        $alfa = $this->makeTenant('alfa');
        $this->makeUser($alfa, UserRole::Operator, 'off@esempio.test', UserStatus::Disabled);
        $this->makeUser($alfa, UserRole::Operator, 'inv@esempio.test', UserStatus::Invited);

        foreach (['off@esempio.test', 'inv@esempio.test'] as $email) {
            $this->post($this->tenantUrl($alfa, '/gestionale/login'), ['email' => $email, 'password' => self::PASSWORD])
                ->assertSessionHasErrors('email');
        }
        $this->assertGuest('web');
    }

    public function test_tenant_user_cannot_use_the_superadmin_area(): void
    {
        $alfa = $this->makeTenant('alfa');
        $user = $this->makeUser($alfa);

        // Le credenziali del tenant non valgono per il guard di piattaforma.
        $this->post(self::CENTRAL.'/admin/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertGuest('platform');

        $this->get(self::CENTRAL.'/admin/tenants')->assertRedirect(self::CENTRAL.'/admin/login');
    }

    public function test_login_is_rate_limited(): void
    {
        $alfa = $this->makeTenant('alfa');
        $this->makeUser($alfa, email: 'mario@esempio.test');

        for ($i = 0; $i < 5; $i++) {
            $this->post($this->tenantUrl($alfa, '/gestionale/login'), ['email' => 'mario@esempio.test', 'password' => 'sbagliata']);
        }

        $this->post($this->tenantUrl($alfa, '/gestionale/login'), ['email' => 'mario@esempio.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Troppi tentativi', session('errors')->first('email'));
        $this->assertGuest('web');
    }
}
