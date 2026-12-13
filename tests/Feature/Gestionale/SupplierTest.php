<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SupplierTest extends TestCase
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
        return $this->tenantUrl($this->alfa, '/gestionale/fornitori'.$path);
    }

    public function test_supplier_requires_only_company_name_and_validates_optional_fields(): void
    {
        $this->post($this->url(), [])->assertSessionHasErrors('company_name');
        $this->post($this->url(), ['company_name' => 'Carrozzeria Uno', 'vat_number' => '123', 'postal_code' => 'abc'])
            ->assertSessionHasErrors(['vat_number', 'postal_code']);

        $this->post($this->url(), [
            'company_name' => 'Carrozzeria Uno', 'street' => 'Via Lavoro 5', 'city' => 'Asti', 'province' => 'at', 'postal_code' => '14100', 'vat_number' => '00743110157',
        ])->assertSessionHasNoErrors();

        $row = DB::table('suppliers')->first();
        $this->assertSame('AT', $row->province);
        $this->assertSame('00743110157', $row->vat_number);
    }

    public function test_duplicate_supplier_needs_confirmation(): void
    {
        $this->post($this->url(), ['company_name' => 'Gommista Due']);
        $this->post($this->url(), ['company_name' => 'Gommista Due'])->assertSessionHasErrors('duplicates');
        $this->post($this->url(), ['company_name' => 'Gommista Due', 'confirm_duplicates' => true])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('suppliers')->count());
    }

    public function test_search_pagination_and_archive(): void
    {
        foreach (range(1, 25) as $i) {
            $this->post($this->url(), ['company_name' => sprintf('Officina %02d', $i), 'city' => $i === 7 ? 'Cuneo' : 'Torino']);
        }

        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->has('suppliers.data', 20)->where('suppliers.total', 25)->where('suppliers.last_page', 2));
        $this->get($this->url('?q=cuneo'))->assertInertia(fn (AssertableInertia $p) => $p->has('suppliers.data', 1)->where('suppliers.data.0.company_name', 'Officina 07'));

        $id = DB::table('suppliers')->where('company_name', 'Officina 07')->value('id');
        $this->post($this->url("/{$id}/archivia"));
        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('suppliers.total', 24));
        $this->get($this->url("/{$id}"))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('worksAvailable', true)->has('works', 0));
    }

    public function test_suppliers_are_isolated_between_tenants(): void
    {
        $beta = $this->makeTenant('beta');
        $sB = app(TenantContext::class)->run($beta, fn () => tap(new Supplier(['company_name' => 'Segreto Beta']))->save());
        $idB = DB::table('suppliers')->where('tenant_id', $beta->id)->value('id');

        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('suppliers.total', 0));
        $this->get($this->url("/{$idB}"))->assertNotFound();
        $this->put($this->url("/{$idB}"), ['company_name' => 'Rubato'])->assertNotFound();
        $this->assertSame('Segreto Beta', DB::table('suppliers')->where('id', $idB)->value('company_name'));
    }
}
