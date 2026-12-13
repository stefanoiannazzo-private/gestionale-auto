<?php

namespace Tests;

use App\Enums\DomainType;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public const PASSWORD = 'password-di-test-123';

    public const CENTRAL = 'http://admin.piattaforma.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function makeTenant(string $slug, TenantStatus $status = TenantStatus::Active, bool $verified = true): Tenant
    {
        $tenant = new Tenant(['slug' => $slug, 'name' => 'Tenant '.$slug]);
        $tenant->status = $status;
        $tenant->save();

        $domain = new TenantDomain(['host' => "{$slug}.piattaforma.test", 'type' => DomainType::PlatformSubdomain, 'is_primary' => true]);
        $domain->verified_at = $verified ? now() : null;
        $tenant->domains()->save($domain);

        return $tenant;
    }

    protected function makeUser(Tenant $tenant, UserRole $role = UserRole::Admin, string $email = 'utente@esempio.test', UserStatus $status = UserStatus::Active): User
    {
        return app(TenantContext::class)->run($tenant, function () use ($role, $email, $status) {
            $user = new User(['name' => 'Utente '.$email, 'email' => $email]);
            $user->role = $role;
            $user->status = $status;
            $user->password = self::PASSWORD;
            $user->save();

            return $user->refresh();
        });
    }

    protected function makeSuperadmin(): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Super',
            'email' => 'super@cometoweb.test',
            'password' => self::PASSWORD,
        ])->refresh();
    }

    protected function tenantUrl(Tenant|string $tenant, string $path = ''): string
    {
        $slug = $tenant instanceof Tenant ? $tenant->slug : $tenant;

        return "http://{$slug}.piattaforma.test".$path;
    }

    /** Autentica un utente del tenant come farebbe il login (sessione con tenant_id). */
    protected function loginTenantUser(User $user): static
    {
        // Sessione nuova a ogni cambio utente, come per due browser distinti.
        $this->flushSession();

        return $this->actingAs($user, 'web')->withSession(['tenant_id' => $user->tenant_id]);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }
}
