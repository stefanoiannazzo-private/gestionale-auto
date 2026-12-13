<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Gestionale\PasswordResetController;
use App\Mail\AccessLinkMail;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AccessRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function requestReset(string $tenantSlug, string $email): ?string
    {
        Mail::fake();
        $this->post($this->tenantUrl($tenantSlug, '/gestionale/password-dimenticata'), ['email' => $email])
            ->assertSessionHas('status', PasswordResetController::GENERIC);

        $sent = Mail::sent(AccessLinkMail::class)->first();

        return $sent?->url;
    }

    public function test_forgot_password_sends_a_link_and_gives_the_same_answer_for_unknown_emails(): void
    {
        $alfa = $this->makeTenant('alfa');
        $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');

        $url = $this->requestReset('alfa', 'op@alfa.test');
        $this->assertNotNull($url);
        $this->assertStringStartsWith('http://alfa.piattaforma.test/gestionale/reimposta-password/', $url);

        $this->assertNull($this->requestReset('alfa', 'nessuno@alfa.test'));
    }

    public function test_reset_link_sets_a_new_password_once(): void
    {
        $alfa = $this->makeTenant('alfa');
        $user = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');
        $path = parse_url($this->requestReset('alfa', 'op@alfa.test'), PHP_URL_PATH);

        $this->get($this->tenantUrl($alfa, $path))->assertInertia(fn (AssertableInertia $p) => $p->where('email', 'op@alfa.test'));
        $this->post($this->tenantUrl($alfa, $path), ['password' => 'NuovaPassword2027', 'password_confirmation' => 'NuovaPassword2027'])
            ->assertRedirect($this->tenantUrl($alfa, '/gestionale'));

        $this->assertTrue(Hash::check('NuovaPassword2027', $user->fresh()->password));
        auth('web')->logout();
        $this->get($this->tenantUrl($alfa, $path))->assertInertia(fn (AssertableInertia $p) => $p->where('token', null));
    }

    public function test_reset_link_of_one_tenant_does_not_work_on_another(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');
        $path = parse_url($this->requestReset('alfa', 'op@alfa.test'), PHP_URL_PATH);

        $this->get($this->tenantUrl($beta, $path))->assertInertia(fn (AssertableInertia $p) => $p->where('token', null));
        $this->post($this->tenantUrl($beta, $path), ['password' => 'NuovaPassword2027', 'password_confirmation' => 'NuovaPassword2027'])->assertStatus(410);
    }

    public function test_activation_link_cannot_be_used_as_reset_link_and_expired_links_fail(): void
    {
        $alfa = $this->makeTenant('alfa');
        $user = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');
        $path = parse_url($this->requestReset('alfa', 'op@alfa.test'), PHP_URL_PATH);
        $token = basename($path);

        // Stesso token sul percorso di attivazione: non valido (tipo diverso).
        $this->get($this->tenantUrl($alfa, '/gestionale/invito/'.$token))->assertInertia(fn (AssertableInertia $p) => $p->where('token', null));

        UserInvitation::query()->withoutGlobalScopes()->update(['expires_at' => now()->subMinute()]);
        $this->post($this->tenantUrl($alfa, $path), ['password' => 'NuovaPassword2027', 'password_confirmation' => 'NuovaPassword2027'])->assertStatus(410);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_disabled_users_receive_no_reset_link(): void
    {
        $alfa = $this->makeTenant('alfa');
        $this->makeUser($alfa, UserRole::Operator, 'off@alfa.test', UserStatus::Disabled);

        $this->assertNull($this->requestReset('alfa', 'off@alfa.test'));
    }

    public function test_user_changes_own_password_with_current_password(): void
    {
        $alfa = $this->makeTenant('alfa');
        $user = $this->makeUser($alfa, UserRole::Operator, 'op@alfa.test');

        $this->loginTenantUser($user)->put($this->tenantUrl($alfa, '/gestionale/profilo/password'), [
            'current_password' => 'sbagliata', 'password' => 'NuovaPassword2027', 'password_confirmation' => 'NuovaPassword2027',
        ])->assertSessionHasErrors('current_password');

        $this->loginTenantUser($user)->put($this->tenantUrl($alfa, '/gestionale/profilo/password'), [
            'current_password' => self::PASSWORD, 'password' => 'NuovaPassword2027', 'password_confirmation' => 'NuovaPassword2027',
        ])->assertSessionHas('status');
        $this->assertTrue(Hash::check('NuovaPassword2027', $user->fresh()->password));
    }
}
