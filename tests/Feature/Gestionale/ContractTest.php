<?php

namespace Tests\Feature\Gestionale;

use App\Enums\DocumentCategory;
use App\Enums\UserRole;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Contratto di vendita e stato d'uso: lo stato d'uso si compila nella scheda veicolo e
 * produce un PDF tra i documenti; il contratto (proposta + stato d'uso) si genera dalla
 * pratica, si scarica, si ricarica firmato e compare in Contratti, cliente e veicolo.
 */
class ContractTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->alfa = $this->makeTenant('alfa');
        $this->admin = $this->makeUser($this->alfa, UserRole::Admin, 'admin@alfa.test');
        $this->loginTenantUser($this->admin);
    }

    private function url(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale'.$path);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    private function vehicle(string $model = 'Panda'): int
    {
        $this->post($this->url('/veicoli'), ['type' => 'car', 'make' => 'Fiat', 'model' => $model, 'purchase_price' => '5.000', 'plate' => 'AA000AA'])->assertSessionHasNoErrors();

        return (int) DB::table('stock_entries')->max('id');
    }

    private function customer(string $last = 'Rossi'): int
    {
        $this->post($this->url('/clienti'), [
            'kind' => 'private', 'first_name' => 'Mario', 'last_name' => $last, 'domicile_same_as_residence' => true,
            'birth_place' => 'Torino (TO)', 'birth_date' => '1980-01-01', 'phone' => '011 000000',
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT'],
        ])->assertSessionHasNoErrors();

        return (int) DB::table('customers')->max('id');
    }

    private function sale(int $entry, int $customer, ?string $date = null): int
    {
        $this->post($this->url('/pratiche'), [
            'stock_entry_id' => $entry, 'customer_id' => $customer, 'sale_date' => $date ?? now()->toDateString(), 'final_price' => '8.900', 'notes' => '',
        ])->assertSessionHasNoErrors();

        return (int) DB::table('sales')->max('id');
    }

    private function conditionReport(int $entry): void
    {
        $this->put($this->url("/veicoli/{$entry}/stato-uso"), [
            'revision_due' => '03/2027', 'bodywork' => 'Graffio posteriore', 'glass' => 'Integri', 'tyres' => '70%', 'interior' => 'Buono',
            'engine_grade' => 'B', 'gearbox_grade' => 'B', 'differential_grade' => 'C', 'notes' => 'Nota extra',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function signedPdf(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

        return new UploadedFile($path, 'firmato.pdf', null, null, true);
    }

    public function test_condition_report_is_saved_on_the_vehicle_as_a_pdf_with_completed_works(): void
    {
        $entry = $this->vehicle();
        $this->inAlfa(function () use ($entry) {
            $supplier = Supplier::query()->create(['company_name' => 'Officina Demo']);
            foreach ([['Tagliando completo', 'completed'], ['Lavaggio', 'to_start']] as [$desc, $status]) {
                $w = new WorkOrder(['supplier_id' => $supplier->id, 'description' => $desc, 'status' => $status, 'completed_on' => $status === 'completed' ? '2026-12-10' : null]);
                $w->stock_entry_id = $entry;
                $w->save();
            }
        });

        $this->get($this->url("/veicoli/{$entry}/stato-uso"))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Vehicles/ConditionReport')
            ->where('works', ['Tagliando completo (10/12/2026)'])
            ->where('pdf_url', null));

        $this->conditionReport($entry);
        $this->conditionReport($entry); // il secondo salvataggio sostituisce il PDF, non lo duplica

        $docs = $this->inAlfa(fn () => Document::query()->where('stock_entry_id', $entry)->where('category', DocumentCategory::ConditionReport->value)->get());
        $this->assertCount(1, $docs);
        Storage::disk('private')->assertExists($docs[0]->path);
        $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($docs[0]->path));

        $this->get($this->url("/veicoli/{$entry}/stato-uso/pdf"))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($this->url("/veicoli/{$entry}"))->assertInertia(fn (AssertableInertia $p) => $p->whereNot('conditionReport.pdf_url', null));

        // Il PDF gestito non si elimina dagli allegati liberi.
        $this->delete($this->url("/veicoli/{$entry}/documenti/{$docs[0]->id}"))->assertSessionHas('error');
    }

    public function test_condition_report_validates_grades_and_revision_date(): void
    {
        $entry = $this->vehicle();
        $this->put($this->url("/veicoli/{$entry}/stato-uso"), ['engine_grade' => 'Z', 'revision_due' => '2027-03'])
            ->assertSessionHasErrors(['engine_grade', 'revision_due']);
    }

    public function test_contract_requires_the_condition_report_and_totals_include_consulting(): void
    {
        $entry = $this->vehicle();
        $customer = $this->customer();
        $sale = $this->sale($entry, $customer);

        $this->post($this->url("/pratiche/{$sale}/contratto"))->assertSessionHas('error');
        $this->assertSame(0, DB::table('contracts')->count());

        $this->put($this->url("/pratiche/{$sale}/contratto/voci"), [
            'accessories' => [['description' => 'Tappetini', 'amount' => '150'], ['description' => '', 'amount' => ''], ['description' => 'Gancio traino', 'amount' => '200']], 'transfer_fee' => '420', 'consulting' => '300',
            'trade_in_description' => 'Fiat Punto', 'trade_in_value' => '1.500', 'deposit' => '1.000',
        ])->assertSessionHasNoErrors();

        $this->get($this->url("/pratiche/{$sale}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('contract.totals.listing_total', '€ 9.200,00')
            ->where('contract.totals.total', '€ 8.470,00')
            ->where('contract.totals.balance', '€ 7.470,00')
            ->where('contract.blocking', ['Stato d\'uso del veicolo'])
            ->where('contract.contract', null));

        $this->conditionReport($entry);
        $this->post($this->url("/pratiche/{$sale}/contratto"))->assertSessionHas('status');

        $contract = $this->inAlfa(fn () => Contract::query()->where('sale_id', $sale)->firstOrFail());
        $this->assertSame(847000, $contract->total_cents);
        $this->assertSame(920000, $contract->listing_total_cents);

        $this->get($this->url("/pratiche/{$sale}/contratto/generato"))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $res = $this->get($this->url("/pratiche/{$sale}/contratto/generato?scarica=1"));
        $res->assertOk();
        $this->assertStringStartsWith('attachment', (string) $res->headers->get('Content-Disposition'));

        // Il contratto non compare tra gli allegati liberi della pratica.
        $this->get($this->url("/pratiche/{$sale}"))->assertInertia(fn (AssertableInertia $p) => $p->has('documents', 0)->whereNot('contract.contract', null));
    }

    public function test_accessories_are_a_list_of_rows_summed_into_the_total(): void
    {
        $entry = $this->vehicle();
        $sale = $this->sale($entry, $this->customer());

        $this->put($this->url("/pratiche/{$sale}/contratto/voci"), [
            'accessories' => [
                ['description' => 'Tappetini', 'amount' => '100'],
                ['description' => '  ', 'amount' => ''], // riga vuota: scartata
                ['description' => 'Minivoltura', 'amount' => '50,50'],
                ['description' => 'Pellicole', 'amount' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $row = DB::table('sales')->where('id', $sale)->first();
        $this->assertSame(15050, (int) $row->accessories_cents);
        $this->get($this->url("/pratiche/{$sale}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('contract.terms.accessories', [
                ['description' => 'Tappetini', 'amount' => '100,00'],
                ['description' => 'Minivoltura', 'amount' => '50,50'],
                ['description' => 'Pellicole', 'amount' => ''],
            ]));

        $this->put($this->url("/pratiche/{$sale}/contratto/voci"), [
            'accessories' => [['description' => 'Tappetini', 'amount' => 'abc']],
        ])->assertSessionHasErrors('accessories.0.amount');

        // Tolte tutte le righe: nessun accessorio.
        $this->put($this->url("/pratiche/{$sale}/contratto/voci"), ['accessories' => [['description' => '', 'amount' => '']]])->assertSessionHasNoErrors();
        $row = DB::table('sales')->where('id', $sale)->first();
        $this->assertNull($row->accessories_cents);
        $this->assertNull($row->accessory_items);
    }

    public function test_signed_copy_locks_the_contract_and_appears_on_customer_vehicle_and_contracts_list(): void
    {
        $entry = $this->vehicle();
        $customer = $this->customer();
        $sale = $this->sale($entry, $customer, '2026-12-01');
        $this->conditionReport($entry);
        $this->put($this->url("/pratiche/{$sale}/contratto/voci"), ['consulting' => '300'])->assertSessionHasNoErrors();
        $this->post($this->url("/pratiche/{$sale}/contratto"))->assertSessionHas('status');
        $this->post($this->url("/pratiche/{$sale}/contratto"))->assertSessionHas('status'); // rigenerazione: un solo contratto e un solo PDF
        $this->assertSame(1, DB::table('contracts')->count());
        $this->assertSame(1, DB::table('documents')->where('sale_id', $sale)->where('category', 'contract')->count());

        $this->post($this->url("/pratiche/{$sale}/contratto/firmato"), ['file' => $this->signedPdf()])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->get($this->url("/pratiche/{$sale}/contratto/firmato"))->assertOk();

        // Firmato: voci e rigenerazione bloccate.
        $this->put($this->url("/pratiche/{$sale}/contratto/voci"), ['consulting' => '999'])->assertSessionHas('error');
        $this->post($this->url("/pratiche/{$sale}/contratto"))->assertSessionHas('error');
        $this->assertSame(30000, (int) DB::table('sales')->where('id', $sale)->value('consulting_cents'));

        $this->get($this->url('/contratti'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Contracts/Index')
            ->has('contracts.data', 1)
            ->where('contracts.data.0.customer.id', $customer)
            ->where('contracts.data.0.vehicle.id', $entry)
            ->where('contracts.data.0.sale_date', '2026-12-01')
            ->where('contracts.data.0.total', '€ 9.200,00')
            ->where('contracts.data.0.signed', true));

        $this->get($this->url('/contratti?q=Rossi'))->assertInertia(fn (AssertableInertia $p) => $p->has('contracts.data', 1));
        $this->get($this->url('/contratti?q=Bianchi'))->assertInertia(fn (AssertableInertia $p) => $p->has('contracts.data', 0));
        $this->get($this->url('/contratti?q=Panda'))->assertInertia(fn (AssertableInertia $p) => $p->has('contracts.data', 1));
        $this->get($this->url('/contratti?dal=2026-12-02'))->assertInertia(fn (AssertableInertia $p) => $p->has('contracts.data', 0));
        $this->get($this->url('/contratti?dal=2026-11-30&al=2026-12-01'))->assertInertia(fn (AssertableInertia $p) => $p->has('contracts.data', 1));

        $this->get($this->url("/clienti/{$customer}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sales.0.contract.signed', true)
            ->where('sales.0.documents', []));
        $this->get($this->url("/veicoli/{$entry}"))->assertInertia(fn (AssertableInertia $p) => $p->where('sales.0.contract.signed', true));

        // Rimossa la copia firmata, il contratto torna modificabile.
        $this->delete($this->url("/pratiche/{$sale}/contratto/firmato"))->assertSessionHas('status');
        $this->put($this->url("/pratiche/{$sale}/contratto/voci"), ['consulting' => '400'])->assertSessionHas('status');
    }

    public function test_deleting_a_cancelled_sale_removes_its_contract_and_signed_copy(): void
    {
        $entry = $this->vehicle();
        $sale = $this->sale($entry, $this->customer());
        $this->conditionReport($entry);
        $this->post($this->url("/pratiche/{$sale}/contratto"))->assertSessionHas('status');
        $this->post($this->url("/pratiche/{$sale}/contratto/firmato"), ['file' => $this->signedPdf()])->assertSessionHas('status');
        $paths = DB::table('documents')->where('sale_id', $sale)->pluck('path');
        $this->assertCount(2, $paths);

        $this->post($this->url("/pratiche/{$sale}/annulla-bozza"))->assertSessionHas('status');
        $this->delete($this->url("/pratiche/{$sale}"))->assertSessionHas('status');

        $this->assertSame(0, DB::table('contracts')->count());
        $this->assertSame(0, DB::table('documents')->where('sale_id', $sale)->count());
        foreach ($paths as $path) {
            Storage::disk('private')->assertMissing($path);
        }
        // Lo stato d'uso appartiene al veicolo e resta.
        $this->assertSame(1, DB::table('condition_reports')->where('stock_entry_id', $entry)->count());
        $this->get($this->url('/contratti'))->assertInertia(fn (AssertableInertia $p) => $p->has('contracts.data', 0));
    }

    public function test_contracts_are_tenant_isolated(): void
    {
        $entry = $this->vehicle();
        $sale = $this->sale($entry, $this->customer());
        $this->conditionReport($entry);
        $this->post($this->url("/pratiche/{$sale}/contratto"));

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->get($this->tenantUrl($beta, "/gestionale/pratiche/{$sale}/contratto/generato"))->assertNotFound();
        $this->get($this->tenantUrl($beta, "/gestionale/veicoli/{$entry}/stato-uso"))->assertNotFound();
        $this->get($this->tenantUrl($beta, '/gestionale/contratti'))->assertInertia(fn (AssertableInertia $p) => $p->has('contracts.data', 0));
    }
}
