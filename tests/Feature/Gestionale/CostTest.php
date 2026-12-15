<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Enums\VatMode;
use App\Models\AuditLog;
use App\Models\CostEntry;
use App\Models\StockEntry;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Costs\VatCalculator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Accettazione Fase 5: 100 € + IVA 22% = 122 €; 100 € senza IVA = 100 €; ogni voce compare
 * una volta sola; una scadenza passata di un lavoro in corso è evidenziata.
 */
class CostTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    private StockEntry $entry;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->alfa = $this->makeTenant('alfa');
        $this->admin = $this->makeUser($this->alfa, UserRole::Admin, 'admin@alfa.test');
        $this->loginTenantUser($this->admin);

        $this->post($this->tenantUrl($this->alfa, '/gestionale/veicoli'), ['type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'purchase_price' => '5.000'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post($this->tenantUrl($this->alfa, '/gestionale/fornitori'), ['company_name' => 'Carrozzeria Test'])->assertSessionHasNoErrors();
        [$this->entry, $this->supplier] = $this->inAlfa(fn () => [StockEntry::query()->firstOrFail(), Supplier::query()->firstOrFail()]);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    private function url(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, "/gestionale/veicoli/{$this->entry->id}".$path);
    }

    private function work(array $over = []): array
    {
        return array_replace([
            'supplier_id' => $this->supplier->id,
            'description' => 'Riparazione paraurti',
            'status' => 'in_progress',
            'assigned_on' => now()->subDays(5)->toDateString(),
            'expected_release_on' => now()->addDays(3)->toDateString(),
            'price' => '100',
            'vat_mode' => 'plus_vat',
            'vat_rate_bp' => 2200,
            'price_final' => true,
        ], $over);
    }

    private function summary(): array
    {
        return $this->get($this->url())->assertOk()->viewData('page')['props']['summary'];
    }

    public function test_vat_calculator_follows_the_single_convention_with_half_up_rounding(): void
    {
        $this->assertSame(['net_cents' => 10000, 'vat_cents' => 2200, 'total_cents' => 12200, 'vat_rate_bp' => 2200], VatCalculator::compute(10000, VatMode::PlusVat, 2200));
        $this->assertSame(['net_cents' => 10000, 'vat_cents' => 0, 'total_cents' => 10000, 'vat_rate_bp' => null], VatCalculator::compute(10000, VatMode::NoVat, 2200));
        $this->assertSame(11000, VatCalculator::compute(50000, VatMode::PlusVat, 2200)['vat_cents']); // D-007
        $this->assertSame(1, VatCalculator::compute(3, VatMode::PlusVat, 2200)['vat_cents']); // 0,66 cent → 1
        $this->assertSame(0, VatCalculator::compute(2, VatMode::PlusVat, 2200)['vat_cents']); // 0,44 cent → 0
        $this->assertSame(11, VatCalculator::compute(50, VatMode::PlusVat, 2200)['vat_cents']); // 11,0
        $this->assertSame(1, VatCalculator::compute(5, VatMode::PlusVat, 1000)['vat_cents']); // 0,5 → 1 (half-up)
    }

    public function test_work_of_100_plus_vat_gives_122_and_cost_of_100_without_vat_gives_100(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work())->assertSessionHasNoErrors();
        $this->post($this->url('/spese'), ['category' => 'transport', 'kind' => 'actual', 'amount' => '100', 'vat_mode' => 'no_vat'])->assertSessionHasNoErrors();

        $costs = $this->inAlfa(fn () => CostEntry::query()->orderBy('id')->get());
        $this->assertSame(12200, $costs[0]->total_cents);
        $this->assertSame(10000, $costs[1]->total_cents);
        $this->assertSame(0, $costs[1]->vat_cents);

        $s = $this->summary();
        $this->assertSame('€ 222,00', $s['actual_total']);
        $this->assertSame('€ 5.000,00', $s['purchase']);
        $this->assertSame('€ 5.222,00', $s['gross_cost']);
        $this->assertNull($s['gross_difference']); // nessun prezzo definitivo prima della Fase 6
    }

    public function test_a_work_order_has_exactly_one_cost_entry_and_editing_does_not_duplicate_it(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work());
        $work = $this->inAlfa(fn () => WorkOrder::query()->firstOrFail());

        $this->put($this->url("/lavorazioni/{$work->id}"), $this->work(['price' => '200']))->assertSessionHasNoErrors();
        $this->put($this->url("/lavorazioni/{$work->id}"), $this->work(['price' => '200', 'status' => 'completed', 'completed_on' => today()->toDateString()]));

        $this->assertSame(1, $this->inAlfa(fn () => CostEntry::query()->count()));
        $this->assertSame('€ 244,00', $this->summary()['actual_total']);

        // Prezzo tolto: la voce sparisce, nessun residuo.
        $this->put($this->url("/lavorazioni/{$work->id}"), $this->work(['price' => '']))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inAlfa(fn () => CostEntry::query()->count()));
    }

    public function test_work_costs_cannot_be_created_or_edited_as_manual_costs(): void
    {
        $this->post($this->url('/spese'), ['category' => 'work', 'kind' => 'actual', 'amount' => '100', 'vat_mode' => 'no_vat'])->assertSessionHasErrors('category');

        $this->post($this->url('/lavorazioni'), $this->work());
        $cost = $this->inAlfa(fn () => CostEntry::query()->firstOrFail());
        $this->get($this->url("/spese/{$cost->id}/modifica"))->assertNotFound();
        $this->delete($this->url("/spese/{$cost->id}"))->assertNotFound();

        // Vincoli di database: una sola voce per lavorazione, «lavorazione» solo se collegata.
        $this->inAlfa(function () use ($cost) {
            try {
                DB::table('cost_entries')->insert(['tenant_id' => $this->alfa->id, 'stock_entry_id' => $this->entry->id, 'category' => 'work', 'work_order_id' => $cost->work_order_id,
                    'kind' => 'actual', 'vat_mode' => 'no_vat', 'amount_entered_cents' => 1, 'net_cents' => 1, 'vat_cents' => 0, 'total_cents' => 1]);
                $this->fail('Doppia voce per la stessa lavorazione accettata.');
            } catch (QueryException) {
            }
            $this->expectException(QueryException::class);
            DB::table('cost_entries')->insert(['tenant_id' => $this->alfa->id, 'stock_entry_id' => $this->entry->id, 'category' => 'work', 'work_order_id' => null,
                'kind' => 'actual', 'vat_mode' => 'no_vat', 'amount_entered_cents' => 1, 'net_cents' => 1, 'vat_cents' => 0, 'total_cents' => 1]);
        });
    }

    public function test_estimates_are_kept_separate_and_cancelled_work_is_excluded(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work(['price_final' => false]));
        $this->post($this->url('/lavorazioni'), $this->work(['description' => 'Lucidatura', 'price' => '50', 'vat_mode' => 'no_vat']));

        $s = $this->summary();
        $this->assertSame('€ 50,00', $s['actual_total']);
        $this->assertSame('€ 122,00', $s['estimates_total']);
        $this->assertSame(1, $s['estimates_count']);

        $polish = $this->inAlfa(fn () => WorkOrder::query()->where('description', 'Lucidatura')->firstOrFail());
        $this->put($this->url("/lavorazioni/{$polish->id}"), $this->work(['description' => 'Lucidatura', 'price' => '50', 'vat_mode' => 'no_vat', 'status' => 'cancelled']));
        $this->assertSame('€ 0,00', $this->summary()['actual_total']);
    }

    public function test_overdue_open_work_is_highlighted_and_missing_release_date_is_flagged(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work(['expected_release_on' => now()->subDays(2)->toDateString()]));
        $this->post($this->url('/lavorazioni'), $this->work(['description' => 'Senza data', 'expected_release_on' => '']));
        $this->post($this->url('/lavorazioni'), $this->work(['description' => 'Finita', 'status' => 'completed', 'expected_release_on' => now()->subDays(3)->toDateString(), 'completed_on' => now()->subDays(1)->toDateString()]));

        $works = collect($this->get($this->url())->viewData('page')['props']['works'])->keyBy('description');
        $this->assertTrue($works['Riparazione paraurti']['overdue']);
        $this->assertSame(2, $works['Riparazione paraurti']['overdue_days']);
        $this->assertTrue($works['Senza data']['missing_release_date']);
        $this->assertFalse($works['Senza data']['overdue']);
        $this->assertFalse($works['Finita']['overdue']); // completata: niente ritardo

        $this->get($this->tenantUrl($this->alfa, '/gestionale/lavorazioni?in_ritardo=1'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('overdueCount', 1)->has('works.data', 1)->where('works.data.0.description', 'Riparazione paraurti'));
    }

    public function test_supplier_page_shows_its_works_with_vehicle(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work());

        $this->get($this->tenantUrl($this->alfa, "/gestionale/fornitori/{$this->supplier->id}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('worksAvailable', true)
            ->has('works', 1)
            ->where('works.0.vehicle.id', $this->entry->id)
            ->where('works.0.cost.total', '€ 122,00'));
    }

    public function test_validation_supplier_required_dates_and_vat_rate(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work(['supplier_id' => null]))->assertSessionHasErrors('supplier_id');
        $this->post($this->url('/lavorazioni'), $this->work(['expected_release_on' => now()->subDays(10)->toDateString()]))->assertSessionHasErrors('expected_release_on');
        $this->post($this->url('/lavorazioni'), $this->work(['vat_rate_bp' => 1700]))->assertSessionHasErrors('vat_rate_bp');
        $this->post($this->url('/lavorazioni'), $this->work(['price' => 'abc']))->assertSessionHasErrors('price');
        $this->post($this->url('/spese'), ['category' => 'other', 'kind' => 'actual', 'amount' => '10', 'vat_mode' => 'no_vat'])->assertSessionHasErrors('description');
        $this->post($this->url('/spese'), ['category' => 'transfer', 'kind' => 'actual', 'amount' => '', 'vat_mode' => 'no_vat'])->assertSessionHasErrors('amount');

        // Fornitore archiviato non selezionabile per nuove lavorazioni.
        $this->post($this->tenantUrl($this->alfa, "/gestionale/fornitori/{$this->supplier->id}/archivia"));
        $this->post($this->url('/lavorazioni'), $this->work())->assertSessionHasErrors('supplier_id');
    }

    public function test_summary_requires_economics_view_but_operator_can_manage_works(): void
    {
        $this->loginTenantUser($this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test'));

        $this->post($this->url('/lavorazioni'), $this->work())->assertSessionHasNoErrors();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('summary', null)->has('works', 1));
    }

    public function test_cross_tenant_suppliers_and_entries_are_rejected(): void
    {
        $beta = $this->makeTenant('beta');
        $betaSupplier = app(TenantContext::class)->run($beta, fn () => tap(new Supplier(['company_name' => 'Altro tenant']))->save());

        $this->post($this->url('/lavorazioni'), $this->work(['supplier_id' => $betaSupplier->id]))->assertSessionHasErrors('supplier_id');
        $this->post($this->url('/spese'), ['category' => 'transport', 'supplier_id' => $betaSupplier->id, 'kind' => 'actual', 'amount' => '10', 'vat_mode' => 'no_vat'])->assertSessionHasErrors('supplier_id');

        // FK composita: anche scrivendo direttamente nel database.
        $this->expectException(QueryException::class);
        DB::table('work_orders')->insert(['tenant_id' => $this->alfa->id, 'stock_entry_id' => $this->entry->id, 'supplier_id' => $betaSupplier->id, 'description' => 'x', 'status' => 'to_start']);
    }

    public function test_work_order_of_another_vehicle_is_not_reachable_through_this_vehicle(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work());
        $work = $this->inAlfa(fn () => WorkOrder::query()->firstOrFail());
        $this->post($this->tenantUrl($this->alfa, '/gestionale/veicoli'), ['type' => 'car', 'make' => 'Opel']);
        $other = $this->inAlfa(fn () => StockEntry::query()->latest('id')->firstOrFail());

        $this->get($this->tenantUrl($this->alfa, "/gestionale/veicoli/{$other->id}/lavorazioni/{$work->id}/modifica"))->assertNotFound();
    }

    public function test_work_can_be_deleted_in_any_state_and_totals_update(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work(['description' => 'Tagliando']))->assertSessionHasNoErrors();
        $this->post($this->url('/lavorazioni'), $this->work(['description' => 'Distribuzione', 'status' => 'completed', 'completed_on' => now()->toDateString()]))->assertSessionHasNoErrors();
        $this->post($this->url('/lavorazioni'), $this->work(['description' => 'Senza prezzo', 'status' => 'to_start', 'price' => null, 'vat_mode' => null]))->assertSessionHasNoErrors();
        $this->assertSame('€ 244,00', $this->summary()['actual_total']);

        $works = $this->inAlfa(fn () => WorkOrder::query()->orderBy('id')->get());

        // Completata, dall'elenco generale: si torna all'elenco e il totale scende.
        $from = $this->tenantUrl($this->alfa, '/gestionale/lavorazioni');
        $this->from($from)->delete($this->url("/lavorazioni/{$works[1]->id}"))->assertRedirect($from)->assertSessionHas('status', 'Lavorazione cancellata.');
        $this->assertSame('€ 122,00', $this->summary()['actual_total']);

        // In corso, dalla pagina di modifica: quella pagina non esiste più, si va alla scheda.
        $this->from($this->url("/lavorazioni/{$works[0]->id}/modifica"))->delete($this->url("/lavorazioni/{$works[0]->id}"))
            ->assertRedirect($this->url().'#costi');
        $this->assertSame('€ 0,00', $this->summary()['actual_total']);

        // Senza prezzo (nessuna voce di costo).
        $this->delete($this->url("/lavorazioni/{$works[2]->id}"))->assertRedirect();

        $this->inAlfa(function () {
            $this->assertSame(0, WorkOrder::query()->count());
            $this->assertSame(0, CostEntry::query()->count());
            $log = AuditLog::query()->where('action', 'work_order.deleted')->where('tenant_id', $this->alfa->id)->orderBy('id')->get();
            $this->assertCount(3, $log);
            $this->assertSame('Distribuzione', $log[0]->metadata['descrizione']);
            $this->assertSame('Carrozzeria Test', $log[0]->metadata['fornitore']);
            $this->assertSame('€ 122,00', $log[0]->metadata['prezzo']);
        });
        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->has('works', 0));
    }

    public function test_operator_can_delete_works_but_not_through_another_vehicle_or_tenant(): void
    {
        $this->post($this->url('/lavorazioni'), $this->work());
        $work = $this->inAlfa(fn () => WorkOrder::query()->firstOrFail());
        $this->post($this->tenantUrl($this->alfa, '/gestionale/veicoli'), ['type' => 'car', 'make' => 'Opel']);
        $other = $this->inAlfa(fn () => StockEntry::query()->latest('id')->firstOrFail());

        $this->delete($this->tenantUrl($this->alfa, "/gestionale/veicoli/{$other->id}/lavorazioni/{$work->id}"))->assertNotFound();

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->delete($this->tenantUrl($beta, "/gestionale/veicoli/{$this->entry->id}/lavorazioni/{$work->id}"))->assertNotFound();
        $this->assertSame(1, $this->inAlfa(fn () => WorkOrder::query()->count()));

        $this->loginTenantUser($this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test'));
        $this->delete($this->url("/lavorazioni/{$work->id}"))->assertRedirect();
        $this->assertSame(0, $this->inAlfa(fn () => WorkOrder::query()->count() + CostEntry::query()->count()));
    }
}
