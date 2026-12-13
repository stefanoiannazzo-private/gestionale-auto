<?php

namespace Tests\Feature\Platform;

use App\Models\PlatformAdmin;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_creation_requires_a_strong_password(): void
    {
        $this->artisan('platform:create-superadmin', ['email' => 'ops@cometoweb.test'])
            ->expectsQuestion('Password (minimo 14 caratteri)', 'corta')
            ->expectsQuestion('Ripeti la password', 'corta')
            ->assertFailed();

        $this->assertSame(0, PlatformAdmin::query()->count());
    }

    public function test_superadmin_creation_with_prompted_password(): void
    {
        $this->artisan('platform:create-superadmin', ['email' => 'ops@cometoweb.test', '--name' => 'Ops'])
            ->expectsQuestion('Password (minimo 14 caratteri)', 'UnaPasswordSicura2026')
            ->expectsQuestion('Ripeti la password', 'UnaPasswordSicura2026')
            ->assertSuccessful();

        $admin = PlatformAdmin::query()->firstOrFail();
        $this->assertTrue(Hash::check('UnaPasswordSicura2026', $admin->password));
    }

    public function test_superadmin_creation_with_generated_password(): void
    {
        $this->artisan('platform:create-superadmin', ['email' => 'ops@cometoweb.test', '--generate' => true])->assertSuccessful();
        $this->assertSame(1, PlatformAdmin::query()->count());
    }

    public function test_demo_seed_requires_password_and_refuses_production(): void
    {
        $this->artisan('demo:seed')->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('demo:seed', ['--password' => 'password-locale-123'])->assertFailed();
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_demo_seed_creates_two_fictitious_tenants(): void
    {
        $this->artisan('demo:seed', ['--password' => 'password-locale-123'])->assertSuccessful();

        $this->assertSame(['demo-alfa', 'demo-beta'], Tenant::query()->orderBy('slug')->pluck('slug')->all());
        $this->post('http://alfa.piattaforma.test/gestionale/login', ['email' => 'admin@alfa.demo.invalid', 'password' => 'password-locale-123'])
            ->assertRedirect('http://alfa.piattaforma.test/gestionale');
    }
}
