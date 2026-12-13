<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Accettazione F13.1: indicatori corretti, dati economici solo con permesso, nessun dato di altri tenant. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['channels.simulator' => true]);
        $this->alfa = $this->makeTenant('alfa');
        $this->admin = $this->makeUser($this->alfa, UserRole::Admin, 'admin@alfa.test');
        $this->loginTenantUser($this->admin);
    }

    private function g(string $path = '', ?Tenant $tenant = null): string
    {
        return $this->tenantUrl($tenant ?? $this->alfa, '/gestionale'.$path);
    }

    private function vehicle(string $title, string $purchase, bool $ready = true): int
    {
        $this->post($this->g('/veicoli'), [
            'type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'title' => $title, 'registration_year' => 2019, 'mileage_km' => 48000,
            'fuel' => 'petrol', 'base_price' => '8.000', 'public_description' => 'Descrizione.', 'purchase_price' => $purchase,
            'purchase_date' => now()->subDays(40)->toDateString(),
        ])->assertSessionHasNoErrors();
        $id = (int) DB::table('stock_entries')->max('id');
        if ($ready) {
            $this->post($this->g("/veicoli/{$id}/foto"), ['photo' => UploadedFile::fake()->image('f.jpg', 800, 600)])->assertSessionHasNoErrors();
            $this->post($this->g("/veicoli/{$id}/pronta"))->assertSessionHas('status');
        }

        return $id;
    }

    public function test_indicators_and_economics_for_admin(): void
    {
        $a = $this->vehicle('Auto uno', '5.000');
        $b = $this->vehicle('Prova ERRORE-SIM', '3.000');
        $this->post($this->g("/veicoli/{$a}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');
        $this->post($this->g("/veicoli/{$b}/canali"), ['channel' => 'simulator', 'price_mode' => 'base']);

        $supplier = app(TenantContext::class)->run($this->alfa, fn () => tap(new Supplier(['company_name' => 'Officina Test']))->save());
        $this->post($this->g("/veicoli/{$a}/lavorazioni"), [
            'supplier_id' => $supplier->id, 'description' => 'Carrozzeria', 'status' => 'in_progress',
            'assigned_on' => now()->subDays(5)->toDateString(), 'expected_release_on' => now()->subDays(2)->toDateString(),
            'price' => '100', 'vat_mode' => 'plus_vat', 'vat_rate_bp' => 2200, 'price_final' => true,
        ])->assertSessionHasNoErrors();

        $this->post($this->tenantUrl($this->alfa, '/richieste'), [
            'name' => 'Luca', 'email' => 'luca@esempio.test', 'message' => 'Informazioni', 'privacy' => '1',
            'submission_key' => (string) Str::uuid(), 'started_at' => encrypt(now()->timestamp - 10),
        ])->assertSessionHas('inquiry_sent');

        $this->get($this->g())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Dashboard')
            ->where('stock.for_sale', 2)->where('stock.on_site', 1)->where('stock.drafts', 0)
            ->where('overdue.count', 1)->where('overdue.items.0.days_late', 2)
            ->where('inquiries.new', 1)
            ->where('publicationIssues.count', 1)->where('publicationIssues.items.0.state', 'error')
            // 5.000 + 3.000 di acquisto + 122 di lavorazione con IVA
            ->where('economics.stock_cost', '€ 8.122,00')->where('economics.stock_count', 2)
            ->where('oldest.0.days', 40));
    }

    public function test_operator_never_receives_economics(): void
    {
        $this->vehicle('Auto uno', '5.000');
        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator)->get($this->g())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('economics', null)->where('stock.for_sale', 1));
        $this->assertStringNotContainsString('5.000', $this->get($this->g())->getContent());
    }

    public function test_dashboard_counts_only_own_tenant(): void
    {
        $this->vehicle('Auto uno', '5.000');
        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->get($this->g('', $beta))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('stock.for_sale', 0)->where('oldest', [])->where('economics.stock_cost', '€ 0,00'));
    }
}
