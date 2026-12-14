<?php

namespace Tests\Feature\Gestionale;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Gestionale installabile come app: manifest del tenant, service worker e pagina offline. */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_uses_the_tenant_name_and_gestionale_scope(): void
    {
        $tenant = $this->makeTenant('alfa');

        $res = $this->get($this->tenantUrl($tenant, '/gestionale/manifest.webmanifest'))->assertOk();
        $this->assertStringContainsString('application/manifest+json', (string) $res->headers->get('Content-Type'));
        $data = json_decode((string) $res->getContent(), true);
        $this->assertSame($tenant->name.' · Gestionale', $data['name']);
        $this->assertSame('/gestionale', $data['start_url']);
        $this->assertSame('/gestionale/', $data['scope']);
        $this->assertSame('standalone', $data['display']);
        $this->assertContains('maskable', array_column($data['icons'], 'purpose'));
        foreach ($data['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }

    public function test_service_worker_and_offline_page_are_served_without_login(): void
    {
        $tenant = $this->makeTenant('alfa');

        $sw = $this->get($this->tenantUrl($tenant, '/gestionale/sw.js'))->assertOk();
        $this->assertStringContainsString('javascript', (string) $sw->headers->get('Content-Type'));
        $this->assertStringContainsString('"\/gestionale\/offline"', (string) $sw->getContent());
        $this->assertStringContainsString("req.mode === 'navigate'", (string) $sw->getContent());

        $this->get($this->tenantUrl($tenant, '/gestionale/offline'))->assertOk()->assertSee('Nessuna connessione');
    }

    public function test_login_page_links_the_manifest_and_registers_the_worker(): void
    {
        $tenant = $this->makeTenant('alfa');

        $this->get($this->tenantUrl($tenant, '/gestionale/login'))->assertOk()
            ->assertSee('/gestionale/manifest.webmanifest', false)
            ->assertSee("register('/gestionale/sw.js'", false)
            ->assertSee('apple-touch-icon', false);
    }
}
