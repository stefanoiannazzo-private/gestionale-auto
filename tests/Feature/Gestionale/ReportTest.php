<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Models\BusinessCost;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Statistiche e bilancio: margini dalle vendite confermate, costi aziendali ripartiti per mese. */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00'));
        $this->alfa = $this->makeTenant('alfa');
        $this->admin = $this->makeUser($this->alfa, UserRole::Admin, 'admin@alfa.test');
        $this->loginTenantUser($this->admin);
    }

    private function url(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale'.$path);
    }

    /** Vendita confermata: acquisto 5.000, prezzo e consulenza a scelta. */
    private function soldVehicle(string $model, string $price, string $date, string $consulting = ''): int
    {
        $this->post($this->url('/veicoli'), ['type' => 'car', 'make' => 'Fiat', 'model' => $model, 'purchase_price' => '5.000'])->assertSessionHasNoErrors();
        $entry = (int) DB::table('stock_entries')->max('id');
        $this->post($this->url('/clienti'), [
            'kind' => 'private', 'first_name' => 'Mario', 'last_name' => 'Rossi'.$model, 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT'],
        ])->assertSessionHasNoErrors();
        $customer = (int) DB::table('customers')->max('id');
        $this->post($this->url('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => $customer, 'sale_date' => $date, 'final_price' => $price, 'notes' => ''])->assertSessionHasNoErrors();
        $sale = (int) DB::table('sales')->max('id');
        if ($consulting !== '') {
            $this->put($this->url("/pratiche/{$sale}/contratto/voci"), ['consulting' => $consulting])->assertSessionHasNoErrors();
        }
        $this->post($this->url("/pratiche/{$sale}/conferma"), ['version' => (int) DB::table('sales')->where('id', $sale)->value('version')])->assertSessionHas('status');

        return $sale;
    }

    public function test_statistics_compute_margin_with_consulting_and_filter_by_price(): void
    {
        $this->soldVehicle('Panda', '8.000', '2026-11-10', '300');   // incasso 8.300, netto 3.300
        $this->soldVehicle('Tipo', '12.000', '2026-12-01');         // incasso 12.000, netto 7.000
        $this->soldVehicle('Uno', '4.000', '2025-01-10');           // fuori periodo

        $this->get($this->url('/statistiche'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Reports/Statistics')
            ->where('stats.count', 2)
            ->where('stats.income', 2030000)
            ->where('stats.net', 1030000)
            ->where('stats.avg_price', 1015000)
            ->where('stats.margin_pct', 50.7)
            ->where('stats.months', fn ($m) => count($m) === 12 && collect($m)->firstWhere('key', '2026-11')['income'] === 830000)
            ->has('sales', 2));

        $this->get($this->url('/statistiche?prezzo_a=10.000'))->assertInertia(fn (AssertableInertia $p) => $p->where('stats.count', 1)->where('stats.income', 830000));
        $this->get($this->url('/statistiche?periodo=personalizzato&dal=2025-01-01&al=2025-12-31'))->assertInertia(fn (AssertableInertia $p) => $p->where('stats.count', 1));
    }

    public function test_business_costs_compute_vat_and_spread_over_months(): void
    {
        $this->soldVehicle('Panda', '8.000', '2026-03-10');

        // Affitto 1.200 + IVA 22% mensile da luglio senza scadenza: 6 mesi × 1.464.
        $this->post($this->url('/bilancio/costi'), [
            'description' => 'Affitto capannone', 'category' => 'rent', 'kind' => 'recurring', 'frequency' => 'monthly',
            'starts_on' => '2026-07-01', 'amount' => '1.200', 'vat_mode' => 'add', 'vat_rate' => '22', 'deductible_percent' => '100',
        ])->assertSessionHasNoErrors();
        // Carburante 80 IVA inclusa, deducibile 40%.
        $this->post($this->url('/bilancio/costi'), [
            'description' => 'Carburante', 'category' => 'fuel', 'kind' => 'one_off', 'incurred_on' => '2026-12-03',
            'amount' => '80', 'vat_mode' => 'included', 'vat_rate' => '22', 'deductible_percent' => '40',
        ])->assertSessionHasNoErrors();
        // Assicurazione annuale 1.200 esente: 100 al mese.
        $this->post($this->url('/bilancio/costi'), [
            'description' => 'Assicurazione', 'category' => 'insurance', 'kind' => 'recurring', 'frequency' => 'annual',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'amount' => '1.200', 'vat_mode' => 'exempt', 'deductible_percent' => '100',
        ])->assertSessionHasNoErrors();

        $fuel = BusinessCost::withoutGlobalScopes()->where('description', 'Carburante')->firstOrFail();
        $this->assertSame([6557, 1443, 8000], [$fuel->net_cents, $fuel->vat_cents, $fuel->total_cents]);

        $this->get($this->url('/bilancio?periodo=anno'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Reports/Balance')
            ->where('balance.income', 300000)
            ->where('balance.costs', 6 * 146400 + 8000 + 12 * 10000)
            ->where('balance.result', 300000 - (6 * 146400 + 8000 + 12 * 10000))
            ->where('balance.deductible', 6 * 120000 + 2623 + 12 * 10000)
            ->where('balance.months', fn ($m) => collect($m)->firstWhere('key', '2026-06')['costs'] === 10000 && collect($m)->firstWhere('key', '2026-12')['costs'] === 146400 + 8000 + 10000)
            ->has('costs', 3)
            ->has('balance.sales', 1));
    }

    public function test_cost_validation_and_deductible_steps(): void
    {
        $this->post($this->url('/bilancio/costi'), ['description' => '', 'category' => 'rent', 'kind' => 'recurring', 'amount' => '0', 'vat_mode' => 'add', 'deductible_percent' => '35'])
            ->assertSessionHasErrors(['description', 'amount', 'vat_rate', 'deductible_percent', 'frequency', 'starts_on']);
        $this->post($this->url('/bilancio/costi'), ['description' => 'X', 'category' => 'rent', 'kind' => 'recurring', 'frequency' => 'monthly', 'starts_on' => '2026-05-01', 'ends_on' => '2026-01-01', 'amount' => '10', 'vat_mode' => 'exempt', 'deductible_percent' => '0'])
            ->assertSessionHasErrors(['ends_on']);
    }

    public function test_reports_require_economics_and_costs_are_tenant_isolated(): void
    {
        $this->post($this->url('/bilancio/costi'), ['description' => 'Affitto', 'category' => 'rent', 'kind' => 'one_off', 'incurred_on' => '2026-12-01', 'amount' => '100', 'vat_mode' => 'exempt', 'deductible_percent' => '100'])->assertSessionHasNoErrors();
        $id = (int) DB::table('business_costs')->max('id');

        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator);
        $this->get($this->url('/statistiche'))->assertForbidden();
        $this->get($this->url('/bilancio'))->assertForbidden();

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->delete($this->tenantUrl($beta, "/gestionale/bilancio/costi/{$id}"))->assertNotFound();
        $this->get($this->tenantUrl($beta, '/gestionale/bilancio'))->assertInertia(fn (AssertableInertia $p) => $p->has('costs', 0));
        $this->assertSame(1, DB::table('business_costs')->count());
    }
}
