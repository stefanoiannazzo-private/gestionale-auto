<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Nuova pubblicazione riconosciuta anche con ASSET_URL impostato (come su Aruba). */
class AppVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_version_follows_the_vite_manifest_and_ignores_asset_url(): void
    {
        config(['app.asset_url' => 'https://www.example.test']);
        $tenant = $this->makeTenant('alfa');
        $this->loginTenantUser($this->makeUser($tenant, UserRole::Admin, 'admin@alfa.test'));

        $expected = HandleInertiaRequests::assetVersion();
        $res = $this->getJson($this->tenantUrl($tenant, '/gestionale/versione'))->assertOk()->assertJson(['version' => $expected]);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        if ($expected !== null) {
            $this->assertNotSame(hash('xxh128', 'https://www.example.test'), $expected);
        }
    }

    public function test_version_endpoint_requires_login(): void
    {
        $tenant = $this->makeTenant('alfa');
        $this->getJson($this->tenantUrl($tenant, '/gestionale/versione'))->assertUnauthorized();
    }
}
