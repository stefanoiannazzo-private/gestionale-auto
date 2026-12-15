<?php

namespace Tests\Feature\Platform;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\PlatformAdmin;
use App\Models\SupportSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Modalità assistente: link monouso verso il dominio del rivenditore, utente tecnico dedicato,
 * banner, uscita e tracciamento nel registro attività.
 */
class SupportAccessTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alfa = $this->makeTenant('alfa');
        $this->makeUser($this->alfa, UserRole::Admin, 'davide@alfa.test');
        $this->admin = $this->makeSuperadmin();
    }

    /** Genera il link dall'area superadmin e restituisce l'URL di ingresso. */
    private function issue(?string $to = null): string
    {
        $res = $this->actingAs($this->admin, 'platform')->post(self::CENTRAL."/admin/tenants/{$this->alfa->id}/assistenza", $to ? ['to' => $to] : []);
        $url = (string) $res->headers->get('Location');
        $this->assertStringStartsWith('http://alfa.piattaforma.test/gestionale/assistenza/', $url);

        return $url;
    }

    public function test_superadmin_enters_as_assistant_with_banner_and_audit(): void
    {
        $url = $this->issue('/gestionale/clienti');
        $this->flushSession();

        $this->get($url)->assertRedirect('/gestionale/clienti');
        $support = app(TenantContext::class)->run($this->alfa, fn () => User::query()->where('is_support', true)->firstOrFail());
        $this->assertAuthenticatedAs($support, 'web');
        $this->assertTrue($support->isAdmin());

        $this->get($this->tenantUrl($this->alfa, '/gestionale'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('support.admin_name', 'Super'));

        // Le azioni portano il nome del superadmin.
        $this->post($this->tenantUrl($this->alfa, '/gestionale/clienti'), [
            'kind' => 'private', 'first_name' => 'Mario', 'last_name' => 'Prova', 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'to', 'country' => 'IT'],
        ])->assertSessionHasNoErrors();
        $log = AuditLog::query()->where('action', 'like', 'customer.%')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('Super', $log->metadata['assistente']);
        $this->assertSame($support->id, $log->actor_id);

        $this->assertDatabaseHas('audit_logs', ['action' => 'support.issued', 'tenant_id' => $this->alfa->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.started', 'tenant_id' => $this->alfa->id]);
    }

    public function test_link_is_single_use_expires_and_works_only_on_its_tenant(): void
    {
        $this->makeTenant('beta');
        $url = $this->issue();
        $token = basename($url);
        $this->flushSession();

        $this->get($this->tenantUrl('beta', '/gestionale/assistenza/'.$token))->assertRedirect('/gestionale/login');
        $this->assertGuest('web');

        $this->get($url)->assertRedirect('/gestionale');
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect('/gestionale/login');
        $this->assertGuest('web');

        $expired = $this->issue();
        SupportSession::query()->latest('id')->first()->forceFill(['expires_at' => now()->subSecond()])->save();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get($expired)->assertRedirect('/gestionale/login');
        $this->assertGuest('web');
    }

    public function test_exit_returns_to_superadmin_and_closes_the_session(): void
    {
        $this->get($this->issue());

        $this->post($this->tenantUrl($this->alfa, '/gestionale/assistenza/esci'))
            ->assertRedirect(self::CENTRAL.'/admin/tenants/'.$this->alfa->id);
        $this->assertGuest('web');
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.ended', 'tenant_id' => $this->alfa->id]);
        $this->assertNotNull(SupportSession::query()->latest('id')->first()->ended_at);
        $this->get($this->tenantUrl($this->alfa, '/gestionale'))->assertRedirect();
    }

    public function test_session_expires_after_the_maximum_duration(): void
    {
        $this->get($this->issue());
        $this->travel(4)->hours();
        $this->travel(1)->minutes();

        $this->get($this->tenantUrl($this->alfa, '/gestionale'))->assertRedirect(self::CENTRAL.'/admin/tenants/'.$this->alfa->id);
        $this->assertGuest('web');
    }

    public function test_support_user_is_hidden_and_cannot_log_in_with_a_password(): void
    {
        $this->get($this->issue());
        $this->post($this->tenantUrl($this->alfa, '/gestionale/assistenza/esci'));
        $support = app(TenantContext::class)->run($this->alfa, fn () => User::query()->where('is_support', true)->firstOrFail());
        DB::table('users')->where('id', $support->id)->update(['password' => bcrypt(self::PASSWORD)]);

        $this->post($this->tenantUrl($this->alfa, '/gestionale/login'), ['email' => $support->email, 'password' => self::PASSWORD]);
        $this->assertGuest('web');

        // Una sessione con l'utente tecnico ma senza link di assistenza viene chiusa.
        $this->loginTenantUser($support)->get($this->tenantUrl($this->alfa, '/gestionale'))->assertRedirect('/gestionale/login');

        $davide = app(TenantContext::class)->run($this->alfa, fn () => User::query()->where('email', 'davide@alfa.test')->firstOrFail());
        $this->loginTenantUser($davide)->get($this->tenantUrl($this->alfa, '/gestionale/utenti'))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('users.data', 1));
        $this->get($this->tenantUrl($this->alfa, "/gestionale/utenti/{$support->id}"))->assertNotFound();
    }

    public function test_assistant_mode_requires_an_active_tenant_and_a_superadmin(): void
    {
        $this->post(self::CENTRAL."/admin/tenants/{$this->alfa->id}/assistenza")->assertRedirect();
        $this->assertSame(0, SupportSession::query()->count());

        $this->alfa->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($this->admin, 'platform')->post(self::CENTRAL."/admin/tenants/{$this->alfa->id}/assistenza")->assertSessionHas('error');
        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_superadmin_sees_data_of_every_tenant(): void
    {
        $beta = $this->makeTenant('beta');
        foreach ([$this->alfa, $beta] as $t) {
            DB::table('customers')->insert(['tenant_id' => $t->id, 'kind' => 'private', 'first_name' => 'Cliente', 'last_name' => $t->slug, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($this->admin, 'platform')->get(self::CENTRAL.'/admin/clienti')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Platform/List')->where('page.total', 2));
        $this->get(self::CENTRAL.'/admin/clienti?rivenditore='.$beta->id)
            ->assertInertia(fn (AssertableInertia $p) => $p->where('page.total', 1)->where('page.data.0.name', 'beta Cliente'));
        $this->get(self::CENTRAL.'/admin/panoramica')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('totals.customers', 2)->has('rows', 2));
        foreach (['veicoli', 'pratiche', 'contratti', 'fornitori', 'lavorazioni', 'utenti', 'attivita'] as $page) {
            $this->get(self::CENTRAL.'/admin/'.$page)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Platform/List'));
        }

        // Fornitori e utenti di tutti i rivenditori; l'utente tecnico dell'assistenza non compare.
        DB::table('suppliers')->insert(['tenant_id' => $beta->id, 'company_name' => 'Officina Beta', 'created_at' => now(), 'updated_at' => now()]);
        $this->get(self::CENTRAL.'/admin/fornitori')->assertInertia(fn (AssertableInertia $p) => $p->where('page.total', 1)->where('page.data.0.tenant', $beta->name));
        $this->makeUser($beta, UserRole::Admin, 'capo@beta.test');
        DB::table('users')->where('email', 'capo@beta.test')->update(['is_support' => true]);
        $this->get(self::CENTRAL.'/admin/utenti')->assertInertia(fn (AssertableInertia $p) => $p->where('page.total', 1)->where('page.data.0.email', 'davide@alfa.test'));

        // Elenco rivenditori: conteggi, amministratori e filtro per stato.
        $this->get(self::CENTRAL.'/admin/tenants')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Tenants/Index')->where('kpis.total', 2)->has('tenants.data', 2)
                ->where('tenants.data.0.customers', 1)->where('tenants.data.0.admins.0.email', 'davide@alfa.test'));
        $this->get(self::CENTRAL.'/admin/tenants?stato=suspended')
            ->assertInertia(fn (AssertableInertia $p) => $p->has('tenants.data', 0));

        // Le pagine di piattaforma non esistono sui domini dei rivenditori.
        $this->get($this->tenantUrl($this->alfa, '/admin/clienti'))->assertNotFound();
    }
}
