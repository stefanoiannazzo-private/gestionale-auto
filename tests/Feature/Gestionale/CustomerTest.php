<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Accettazione Fase 3 (clienti): campi condizionali corretti, indirizzi coincidenti senza
 * doppio inserimento, anagrafiche separate per tenant, nessun allegato cliente fuori pratica.
 */
class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alfa = $this->makeTenant('alfa');
        $this->loginTenantUser($this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test'));
    }

    private function url(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale/clienti'.$path);
    }

    private function private(array $over = []): array
    {
        return array_replace_recursive([
            'kind' => 'private',
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'to', 'country' => 'IT'],
        ], $over);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    public function test_private_customer_requires_name_and_residence_but_not_vat(): void
    {
        $this->post($this->url(), ['kind' => 'private', 'address' => ['street' => '', 'city' => '']])
            ->assertSessionHasErrors(['first_name', 'last_name', 'address.street', 'address.city'])
            ->assertSessionDoesntHaveErrors(['vat_number', 'company_name']);

        $this->post($this->url(), $this->private())->assertSessionHasNoErrors();
        $customer = $this->inAlfa(fn () => Customer::query()->with('addresses')->firstOrFail());
        $this->assertSame('Rossi Mario', $customer->displayName());
        $this->assertSame('TO', $customer->addresses->first()->province);
    }

    public function test_company_requires_name_and_valid_vat_and_keeps_vat_as_string(): void
    {
        $base = ['kind' => 'company', 'address' => ['street' => 'Via Po 2', 'city' => 'Torino', 'postal_code' => '10123']];

        $this->post($this->url(), $base)->assertSessionHasErrors(['company_name', 'vat_number'])->assertSessionDoesntHaveErrors(['first_name', 'last_name']);
        $this->post($this->url(), [...$base, 'company_name' => 'Alfa Srl', 'vat_number' => '12345678901'])->assertSessionHasErrors('vat_number');

        // 00743110157: P.IVA formalmente valida con zeri iniziali.
        $this->post($this->url(), [...$base, 'company_name' => 'Zeta Srl', 'vat_number' => '007 4311 0157', 'contact_name' => 'Anna'])->assertSessionHasNoErrors();
        $c = $this->inAlfa(fn () => Customer::query()->firstOrFail());
        $this->assertSame('00743110157', $c->vat_number);
        $this->assertSame('00743110157', DB::table('customers')->value('vat_number'));
        $this->assertNull($c->first_name);
    }

    public function test_coincident_domicile_is_not_stored_twice(): void
    {
        $this->post($this->url(), $this->private())->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('customer_addresses')->count());
    }

    public function test_separate_domicile_is_required_and_stored_when_not_coincident(): void
    {
        $this->post($this->url(), $this->private(['domicile_same_as_residence' => false]))
            ->assertSessionHasErrors(['domicile.street', 'domicile.city']);

        $this->post($this->url(), $this->private([
            'domicile_same_as_residence' => false,
            'domicile' => ['street' => 'Corso Francia 10', 'city' => 'Milano', 'postal_code' => '20100'],
        ]))->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['residence', 'domicile'], DB::table('customer_addresses')->pluck('type')->all());

        // Tornando a "coincide", il domicilio separato viene rimosso.
        $id = DB::table('customers')->value('id');
        $this->put($this->url("/{$id}"), $this->private(['domicile_same_as_residence' => true]))->assertSessionHasNoErrors();
        $this->assertSame(['residence'], DB::table('customer_addresses')->pluck('type')->all());
    }

    public function test_switching_private_to_company_replaces_residence_with_registered_office_and_clears_private_fields(): void
    {
        $this->post($this->url(), $this->private());
        $id = DB::table('customers')->value('id');

        $this->put($this->url("/{$id}"), $this->private(['kind' => 'company', 'company_name' => 'Rossi Srl', 'vat_number' => '00743110157']))->assertSessionHasNoErrors();

        $row = DB::table('customers')->first();
        $this->assertNull($row->first_name);
        $this->assertSame('Rossi Srl', $row->company_name);
        $this->assertSame(['registered_office'], DB::table('customer_addresses')->pluck('type')->all());
    }

    public function test_possible_duplicates_require_explicit_confirmation(): void
    {
        $this->post($this->url(), $this->private(['tax_code' => 'RSSMRA80A01L219X']))->assertSessionHasNoErrors();

        $this->post($this->url(), $this->private(['tax_code' => 'rssmra80a01l219x']))->assertSessionHasErrors('duplicates');
        $this->assertSame(1, DB::table('customers')->count());

        $this->post($this->url(), $this->private(['tax_code' => 'RSSMRA80A01L219X', 'confirm_duplicates' => true]))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('customers')->count());
    }

    public function test_search_and_archive(): void
    {
        $this->post($this->url(), $this->private());
        $this->post($this->url(), $this->private(['first_name' => 'Lucia', 'last_name' => 'Verdi', 'email' => 'lucia@esempio.test']));
        $verdi = DB::table('customers')->where('last_name', 'Verdi')->value('id');

        $this->get($this->url('?q=lucia@'))->assertInertia(fn (AssertableInertia $p) => $p->has('customers.data', 1)->where('customers.data.0.name', 'Verdi Lucia'));
        $this->get($this->url('?q=Mario Rossi'))->assertInertia(fn (AssertableInertia $p) => $p->has('customers.data', 1));
        // I caratteri jolly SQL nella ricerca non estraggono tutto.
        $this->get($this->url('?q=%25'))->assertInertia(fn (AssertableInertia $p) => $p->has('customers.data', 0));

        $this->post($this->url("/{$verdi}/archivia"))->assertSessionHas('status');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->has('customers.data', 1));
        $this->get($this->url('?archiviati=1'))->assertInertia(fn (AssertableInertia $p) => $p->has('customers.data', 1)->where('customers.data.0.archived', true));
        // L'archiviato resta consultabile e ripristinabile: nessuna cancellazione.
        $this->get($this->url("/{$verdi}"))->assertOk();
        $this->post($this->url("/{$verdi}/ripristina"));
        $this->assertNull(DB::table('customers')->where('id', $verdi)->value('archived_at'));
    }

    public function test_customers_are_isolated_between_tenants(): void
    {
        $beta = $this->makeTenant('beta');
        $customerB = app(TenantContext::class)->run($beta, function () {
            $c = new Customer(['kind' => 'private', 'first_name' => 'Segreto', 'last_name' => 'Beta']);
            $c->save();

            return $c;
        });

        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->has('customers.data', 0));
        $this->get($this->url("/{$customerB->id}"))->assertNotFound();
        $this->get($this->url("/{$customerB->id}/modifica"))->assertNotFound();
        $this->put($this->url("/{$customerB->id}"), $this->private())->assertNotFound();
        $this->post($this->url("/{$customerB->id}/archivia"))->assertNotFound();
        $this->assertNull(DB::table('customers')->where('id', $customerB->id)->value('archived_at'));
    }

    public function test_database_rejects_an_address_pointing_to_another_tenants_customer(): void
    {
        $beta = $this->makeTenant('beta');
        $customerB = app(TenantContext::class)->run($beta, fn () => tap(new Customer(['kind' => 'private', 'first_name' => 'B', 'last_name' => 'B']))->save());
        $idB = DB::table('customers')->where('tenant_id', $beta->id)->value('id');

        $this->expectException(QueryException::class);
        DB::table('customer_addresses')->insert([
            'tenant_id' => $this->alfa->id, 'customer_id' => $idB, 'type' => 'residence', 'street' => 'x', 'city' => 'y', 'country' => 'IT',
        ]);
    }

    public function test_no_document_upload_exists_on_the_customer(): void
    {
        $customerRoutes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'clienti'));
        $this->assertTrue($customerRoutes->isNotEmpty());
        foreach ($customerRoutes as $route) {
            $this->assertDoesNotMatchRegularExpression('/document|allegat|upload|file/i', $route->uri());
        }

        $this->post($this->url(), $this->private());
        $id = DB::table('customers')->value('id');
        $this->get($this->url("/{$id}"))->assertInertia(fn (AssertableInertia $p) => $p->component('Gestionale/Customers/Show')->where('salesAvailable', false)->where('sales', []));
    }

    public function test_pages_render(): void
    {
        $this->post($this->url(), $this->private(['notes' => 'Nota interna']));
        $id = DB::table('customers')->value('id');

        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Gestionale/Customers/Index'));
        $this->get($this->url('/nuovo'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Gestionale/Customers/Form'));
        $this->get($this->url("/{$id}/modifica"))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('customer.address.city', 'Torino'));
    }
}
