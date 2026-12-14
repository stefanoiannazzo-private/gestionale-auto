<?php

namespace Tests\Feature\Platform;

use App\Enums\UserRole;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Statistiche di mercato del superadmin: somme di tutti i rivenditori, filtro per rivenditore, periodo e tipo. */
class PlatformStatsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private Tenant $beta;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00'));
        $this->alfa = $this->makeTenant('alfa');
        $this->beta = $this->makeTenant('beta');
        $this->admin = $this->makeSuperadmin();
    }

    /** Veicolo acquistato a 5.000; se $price è dato viene venduto alla data indicata. */
    private function vehicle(User $user, string $make, string $model, string $purchaseDate, ?string $price = null, ?string $saleDate = null, string $list = ''): void
    {
        $this->loginTenantUser($user);
        $url = fn (string $p) => $this->tenantUrl($user->tenant, '/gestionale'.$p);
        $this->post($url('/veicoli'), ['type' => 'car', 'make' => $make, 'model' => $model, 'purchase_price' => '5.000', 'purchase_date' => $purchaseDate, 'base_price' => $list, 'fuel' => 'diesel', 'registration_year' => 2020])->assertSessionHasNoErrors();
        if ($price === null) {
            return;
        }
        $entry = (int) DB::table('stock_entries')->where('tenant_id', $user->tenant_id)->max('id');
        $this->post($url('/clienti'), [
            'kind' => 'private', 'first_name' => 'Mario', 'last_name' => 'Rossi'.$model.$entry, 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT'],
        ])->assertSessionHasNoErrors();
        $customer = (int) DB::table('customers')->where('tenant_id', $user->tenant_id)->max('id');
        $this->post($url('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => $customer, 'sale_date' => $saleDate, 'final_price' => $price, 'notes' => ''])->assertSessionHasNoErrors();
        $sale = (int) DB::table('sales')->where('tenant_id', $user->tenant_id)->max('id');
        $this->post($url("/pratiche/{$sale}/conferma"), ['version' => (int) DB::table('sales')->where('id', $sale)->value('version')])->assertSessionHas('status');
    }

    public function test_superadmin_sees_market_statistics_of_all_dealers_and_can_filter(): void
    {
        $a = $this->makeUser($this->alfa, UserRole::Admin, 'a@alfa.test');
        $b = $this->makeUser($this->beta, UserRole::Admin, 'b@beta.test');
        $this->vehicle($a, 'Fiat', 'Panda', '2026-10-01', '8.000', '2026-11-10', '10.000'); // 40 giorni, netto 3.000, sconto 20%
        $this->vehicle($a, 'Fiat', 'Panda', '2026-11-20');                                  // in vendita
        $this->vehicle($b, 'BMW', 'X1', '2026-09-01', '15.000', '2026-12-01');              // 91 giorni, netto 10.000
        $this->vehicle($b, 'Fiat', 'Tipo', '2024-01-10', '6.000', '2024-03-01');            // fuori periodo
        $this->app['auth']->forgetGuards();

        $this->actingAs($this->admin, 'platform')->get(self::CENTRAL.'/admin/statistiche')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('Admin/Platform/Statistics')
                ->has('tenants', 2)
                ->where('stats.count', 2)
                ->where('stats.inserted', 3)
                ->where('stats.income', 2300000)
                ->where('stats.net', 1300000)
                ->where('stats.avg_vehicle_costs', 500000)
                ->where('stats.avg_days', 66)
                ->where('stats.avg_discount_pct', 20)
                ->where('stats.stock.count', 1)
                ->has('stats.makes', 2)
                ->where('stats.models', fn ($m) => collect($m)->pluck('name')->sort()->values()->all() === ['BMW X1', 'Fiat Panda'])
                ->where('stats.speed.0.count', 0)
                ->where('stats.speed.1.count', 1)
                ->where('stats.speed.3.count', 1)
                ->where('stats.fuels.0.label', 'Diesel')
                ->where('stats.tenants', fn ($t) => collect($t)->firstWhere('id', $this->alfa->id)['count'] === 1 && collect($t)->firstWhere('id', $this->alfa->id)['in_stock'] === 1)
                ->where('stats.months', fn ($m) => collect($m)->firstWhere('key', '2026-11')['inserted'] === 1 && collect($m)->firstWhere('key', '2026-11')['count'] === 1));

        $this->get(self::CENTRAL.'/admin/statistiche?rivenditore='.$this->beta->id)
            ->assertInertia(fn (AssertableInertia $p) => $p->where('filters.rivenditore', (string) $this->beta->id)->where('stats.count', 1)->where('stats.net', 1000000)->has('stats.tenants', 1));
        $this->get(self::CENTRAL.'/admin/statistiche?periodo=personalizzato&dal=2024-01-01&al=2024-12-31')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('stats.count', 1)->where('stats.inserted', 1));
        $this->get(self::CENTRAL.'/admin/statistiche?tipo=motorcycle')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('stats.count', 0)->where('stats.inserted', 0));
        // Un rivenditore inesistente non filtra nulla.
        $this->get(self::CENTRAL.'/admin/statistiche?rivenditore=999')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('filters.rivenditore', '')->where('stats.count', 2));
    }

    public function test_statistics_are_only_for_the_superadmin(): void
    {
        $this->get(self::CENTRAL.'/admin/statistiche')->assertRedirect();
        $this->get($this->tenantUrl($this->alfa, '/admin/statistiche'))->assertNotFound();
    }
}
