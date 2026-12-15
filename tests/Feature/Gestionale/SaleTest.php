<?php

namespace Tests\Feature\Gestionale;

use App\Enums\CommercialStatus;
use App\Enums\SaleStatus;
use App\Enums\UserRole;
use App\Models\OutboxEvent;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Outbox\Outbox;
use App\Services\Outbox\OutboxDispatcher;
use App\Services\Outbox\OutboxHandler;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/**
 * Accettazione Fase 6: un cliente con dieci acquisti ha dieci pratiche e documenti separati;
 * lo stesso documento si vede da cliente e veicolo; una doppia conferma non vende due volte.
 */
class SaleTest extends TestCase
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

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    private function url(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale'.$path);
    }

    private function vehicle(string $model = 'Panda', string $purchase = '5.000'): int
    {
        $this->post($this->url('/veicoli'), ['type' => 'car', 'make' => 'Fiat', 'model' => $model, 'purchase_price' => $purchase])->assertSessionHasNoErrors();

        return (int) DB::table('stock_entries')->max('id');
    }

    private function customer(string $last = 'Rossi', string $first = 'Mario'): int
    {
        $this->post($this->url('/clienti'), $this->customerData($first, $last))->assertSessionHasNoErrors();

        return (int) DB::table('customers')->max('id');
    }

    private function customerData(string $first, string $last): array
    {
        return [
            'kind' => 'private', 'first_name' => $first, 'last_name' => $last, 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT'],
        ];
    }

    private function draft(int $entry, int $customer, array $over = []): int
    {
        $this->post($this->url('/pratiche'), array_replace([
            'stock_entry_id' => $entry, 'customer_id' => $customer, 'sale_date' => now()->toDateString(), 'final_price' => '8.000', 'notes' => '',
        ], $over))->assertSessionHasNoErrors()->assertRedirect();

        return (int) DB::table('sales')->max('id');
    }

    private function version(int $sale): int
    {
        return (int) DB::table('sales')->where('id', $sale)->value('version');
    }

    private function confirm(int $sale): TestResponse
    {
        return $this->post($this->url("/pratiche/{$sale}/conferma"), ['version' => $this->version($sale)]);
    }

    private function pdf(string $name = 'contratto.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_a_customer_with_ten_purchases_has_ten_separate_sales_and_documents(): void
    {
        $customer = $this->customer();
        $sales = [];
        for ($i = 1; $i <= 10; $i++) {
            $sale = $this->draft($this->vehicle("Modello {$i}"), $customer, ['final_price' => (string) (1000 * $i)]);
            $this->post($this->url("/pratiche/{$sale}/documenti"), ['files' => [$this->pdf("contratto-{$i}.pdf")]])->assertSessionHasNoErrors();
            $this->confirm($sale)->assertSessionHas('status');
            $sales[] = $sale;
        }

        $this->get($this->url("/clienti/{$customer}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Customers/Show')
            ->has('sales', 10)
            ->where('sales', fn ($rows) => collect($rows)->every(fn ($r) => count($r['documents']) === 1 && $r['status'] === 'confirmed'))
            ->where('sales', fn ($rows) => collect($rows)->pluck('documents.0.name')->unique()->count() === 10));

        $this->assertSame(10, DB::table('sales')->where('customer_id', $customer)->where('status', 'confirmed')->count());
        $this->assertSame(10, DB::table('documents')->whereIn('sale_id', $sales)->distinct()->count('sale_id'));
    }

    public function test_the_same_document_record_appears_on_customer_and_vehicle(): void
    {
        $entry = $this->vehicle();
        $customer = $this->customer();
        $sale = $this->draft($entry, $customer);
        $this->post($this->url("/pratiche/{$sale}/documenti"), ['files' => [$this->pdf()], 'description' => 'Contratto'])->assertSessionHasNoErrors();
        $doc = (int) DB::table('documents')->where('sale_id', $sale)->value('id');

        $fromCustomer = $this->get($this->url("/clienti/{$customer}"))->viewData('page')['props']['sales'][0]['documents'][0];
        $fromVehicle = $this->get($this->url("/veicoli/{$entry}"))->viewData('page')['props']['sales'][0]['documents'][0];
        $this->assertSame($doc, $fromCustomer['id']);
        $this->assertSame($fromCustomer, $fromVehicle);
        $this->assertSame(1, DB::table('documents')->count());

        $this->get($this->url("/pratiche/{$sale}/documenti/{$doc}"))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_double_confirmation_cannot_sell_a_vehicle_twice(): void
    {
        $entry = $this->vehicle();
        $first = $this->draft($entry, $this->customer('Rossi'));
        $second = $this->draft($entry, $this->customer('Verdi', 'Lucia'));

        $this->confirm($first)->assertSessionHas('status');
        $this->confirm($second)->assertSessionHas('error');

        $this->assertSame(['confirmed', 'draft'], DB::table('sales')->orderBy('id')->pluck('status')->all());
        $this->assertSame(CommercialStatus::Sold->value, DB::table('stock_entries')->where('id', $entry)->value('commercial_status'));

        // Il vincolo del database regge anche se il controllo applicativo venisse aggirato.
        $this->expectException(QueryException::class);
        DB::table('sales')->where('id', $second)->update(['status' => 'confirmed', 'confirmed_at' => now(), 'snapshot' => '{}']);
    }

    public function test_a_stale_version_is_rejected_and_a_sold_vehicle_cannot_get_a_new_draft(): void
    {
        $entry = $this->vehicle();
        $customer = $this->customer();
        $sale = $this->draft($entry, $customer);
        $stale = $this->version($sale);
        $this->put($this->url("/pratiche/{$sale}"), ['stock_entry_id' => $entry, 'customer_id' => $customer, 'sale_date' => now()->toDateString(), 'final_price' => '9.000', 'notes' => '', 'version' => $stale])
            ->assertSessionHasNoErrors();

        $this->post($this->url("/pratiche/{$sale}/conferma"), ['version' => $stale])->assertSessionHas('error');
        $this->confirm($sale)->assertSessionHas('status');

        $this->post($this->url('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => $customer, 'final_price' => '1'])->assertSessionHas('error');
        $this->assertSame(1, DB::table('sales')->count());
    }

    public function test_confirmation_requires_date_price_and_an_active_customer(): void
    {
        $entry = $this->vehicle();
        $customer = $this->customer();
        $sale = $this->draft($entry, $customer, ['sale_date' => '', 'final_price' => '']);

        $this->get($this->url("/pratiche/{$sale}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sale.missing', ['Data di vendita', 'Prezzo definitivo']));
        $this->confirm($sale)->assertSessionHas('error');

        $this->post($this->url("/pratiche/{$sale}/conferma"), ['version' => 'x'])->assertSessionHasErrors('version');
        $this->post($this->url('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => $customer, 'sale_date' => now()->addDay()->toDateString(), 'final_price' => '1'])
            ->assertSessionHasErrors('sale_date');
        $this->assertSame('draft', DB::table('sales')->where('id', $sale)->value('status'));
    }

    public function test_confirmation_writes_snapshot_that_customer_edits_do_not_rewrite(): void
    {
        $entry = $this->vehicle();
        $customer = $this->customer();
        $sale = $this->draft($entry, $customer);
        $this->confirm($sale);

        $this->put($this->url("/clienti/{$customer}"), $this->customerData('Mario', 'Rossini'))->assertSessionHasNoErrors();

        $this->get($this->url("/pratiche/{$sale}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sale.snapshot.customer.name', 'Rossi Mario')
            ->where('sale.customer.name', 'Rossi Mario')
            ->where('sale.customer_current.name', 'Rossini Mario')
            ->where('sale.snapshot.vehicle.title', 'Fiat Panda'));
    }

    public function test_confirmation_records_an_outbox_event_processed_once(): void
    {
        $sale = $this->draft($this->vehicle(), $this->customer());
        $this->confirm($sale);

        $event = OutboxEvent::query()->where('type', 'sale.confirmed')->sole();
        $this->assertSame($this->alfa->id, $event->tenant_id);
        $this->assertSame($sale, $event->aggregate_id);
        // Il job dopo il commit ha già consegnato l'evento; il dispatcher non lo rielabora.
        $this->assertNotNull($event->processed_at);
        $this->assertSame(1, $event->attempts);
        $this->assertStringContainsString('Nessuna pubblicazione attiva', $event->result);

        $this->assertSame(['processed' => 0, 'failed' => 0], app(OutboxDispatcher::class)->dispatch());
        $this->assertSame(1, $event->fresh()->attempts);
    }

    public function test_outbox_events_roll_back_with_the_transaction_and_failures_are_retried_later(): void
    {
        $sale = $this->draft($this->vehicle(), $this->customer());
        $model = $this->inAlfa(fn () => Sale::query()->findOrFail($sale));

        try {
            $this->inAlfa(fn () => DB::transaction(function () use ($model) {
                app(Outbox::class)->record('sale.confirmed', $model);
                throw new RuntimeException('annullata');
            }));
        } catch (RuntimeException) {
        }
        $this->assertSame(0, OutboxEvent::query()->count());

        config(['outbox.handlers' => [...config('outbox.handlers'), 'test.failing' => FailingTestHandler::class]]);
        $this->inAlfa(fn () => app(Outbox::class)->record('test.failing', $model));
        $event = OutboxEvent::query()->sole();
        $this->assertNull($event->processed_at);
        $this->assertSame('Canale non raggiungibile', $event->last_error);
        $this->assertTrue($event->available_at->isFuture());

        $this->assertSame(['processed' => 0, 'failed' => 0], app(OutboxDispatcher::class)->dispatch());
        $this->travel(3)->minutes();
        $this->assertSame(['processed' => 0, 'failed' => 1], app(OutboxDispatcher::class)->dispatch());
        $this->assertSame(2, $event->fresh()->attempts);
    }

    public function test_correction_requires_permission_and_reason_and_keeps_history(): void
    {
        $customer = $this->customer();
        $other = $this->customer('Verdi', 'Lucia');
        $sale = $this->draft($this->vehicle(), $customer);
        $this->confirm($sale);

        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $payload = ['version' => $this->version($sale), 'sale_date' => now()->subDay()->toDateString(), 'final_price' => '7.500', 'customer_id' => $other, 'reason' => 'Errore di battitura sul prezzo'];
        $this->loginTenantUser($operator)->post($this->url("/pratiche/{$sale}/rettifica"), $payload)->assertForbidden();
        $this->post($this->url("/pratiche/{$sale}/annulla"), ['version' => $this->version($sale), 'reason' => 'Ripensamento'])->assertForbidden();

        $this->loginTenantUser($this->admin);
        $this->post($this->url("/pratiche/{$sale}/rettifica"), [...$payload, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post($this->url("/pratiche/{$sale}/rettifica"), $payload)->assertSessionHas('status');

        $row = DB::table('sales')->where('id', $sale)->first();
        $this->assertSame(750000, (int) $row->final_price_cents);
        $this->assertSame($other, (int) $row->customer_id);
        $this->assertSame('Verdi Lucia', json_decode($row->snapshot, true)['customer']['name']);

        $rev = DB::table('sale_revisions')->sole();
        $this->assertSame('correction', $rev->action);
        $this->assertSame('Errore di battitura sul prezzo', $rev->reason);
        $this->assertSame('€ 8.000,00', json_decode($rev->before, true)['final_price']);
        $this->assertSame('€ 7.500,00', json_decode($rev->after, true)['final_price']);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'sale.corrected')->exists());
    }

    public function test_cancelling_a_confirmed_sale_returns_the_vehicle_to_sale(): void
    {
        $entry = $this->vehicle();
        $sale = $this->draft($entry, $this->customer());
        $this->confirm($sale);

        $this->post($this->url("/pratiche/{$sale}/annulla"), ['version' => $this->version($sale), 'reason' => 'Finanziamento rifiutato'])->assertSessionHas('status');

        $this->assertSame(SaleStatus::Cancelled->value, DB::table('sales')->where('id', $sale)->value('status'));
        $this->assertSame(CommercialStatus::ForSale->value, DB::table('stock_entries')->where('id', $entry)->value('commercial_status'));
        $this->assertSame('cancellation', DB::table('sale_revisions')->value('action'));
        $this->assertTrue(OutboxEvent::query()->where('type', 'sale.cancelled')->exists());

        // Il veicolo si può vendere di nuovo, con una pratica nuova.
        $again = $this->draft($entry, $this->customer('Verdi', 'Lucia'));
        $this->confirm($again)->assertSessionHas('status');
    }

    public function test_documents_of_a_confirmed_sale_are_removed_only_with_correction_permission(): void
    {
        $sale = $this->draft($this->vehicle(), $this->customer());
        $this->post($this->url("/pratiche/{$sale}/documenti"), ['files' => [$this->pdf()]]);
        $doc = (int) DB::table('documents')->value('id');
        $this->confirm($sale);

        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator)->get($this->url("/pratiche/{$sale}/documenti/{$doc}"))->assertOk();
        $this->delete($this->url("/pratiche/{$sale}/documenti/{$doc}"))->assertSessionHas('error');
        $this->assertSame(1, DB::table('documents')->count());

        $this->loginTenantUser($this->admin)->delete($this->url("/pratiche/{$sale}/documenti/{$doc}"))->assertSessionHas('status');
        $this->assertSame(0, DB::table('documents')->count());
    }

    public function test_documents_are_private_and_isolated_between_tenants(): void
    {
        $sale = $this->draft($this->vehicle(), $this->customer());
        $this->post($this->url("/pratiche/{$sale}/documenti"), ['files' => [$this->pdf()]]);
        $doc = (int) DB::table('documents')->value('id');

        $this->post($this->url("/pratiche/{$sale}/documenti"), ['files' => [UploadedFile::fake()->createWithContent('x.html', '<html></html>')]])->assertSessionHasErrors('files.0');

        $beta = $this->makeTenant('beta');
        $betaAdmin = $this->makeUser($beta, UserRole::Admin, 'admin@beta.test');
        $this->loginTenantUser($betaAdmin);
        $this->get($this->tenantUrl($beta, "/gestionale/pratiche/{$sale}"))->assertNotFound();
        $this->get($this->tenantUrl($beta, "/gestionale/pratiche/{$sale}/documenti/{$doc}"))->assertNotFound();

        auth('web')->logout();
        $this->get($this->url("/pratiche/{$sale}/documenti/{$doc}"))->assertRedirect();

        $path = DB::table('documents')->value('path');
        $this->assertStringStartsWith("tenants/{$this->alfa->id}/", $path);
    }

    public function test_a_document_belongs_to_exactly_one_owner(): void
    {
        $entry = $this->vehicle();
        $sale = $this->draft($entry, $this->customer());

        $this->expectException(QueryException::class);
        DB::table('documents')->insert([
            'tenant_id' => $this->alfa->id, 'stock_entry_id' => $entry, 'sale_id' => $sale, 'category' => 'sale',
            'path' => 'tenants/x/y.pdf', 'original_name' => 'y.pdf', 'mime' => 'application/pdf', 'size' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_gross_difference_is_shown_only_to_economics_viewers(): void
    {
        $entry = $this->vehicle('Panda', '5.000');
        $sale = $this->draft($entry, $this->customer(), ['final_price' => '8.000']);
        $this->confirm($sale);

        $this->get($this->url("/pratiche/{$sale}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('summary.gross_difference', '€ 3.000,00')->where('canCorrect', true));
        $this->get($this->url("/veicoli/{$entry}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('summary.gross_difference', '€ 3.000,00')->where('vehicle.sold.sale_id', $sale));

        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator)->get($this->url("/pratiche/{$sale}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('summary', null)->where('canCorrect', false));
    }

    public function test_only_cancelled_sales_can_be_deleted_and_files_and_history_go_with_them(): void
    {
        $entry = $this->vehicle();
        $sale = $this->draft($entry, $this->customer());
        $this->post($this->url("/pratiche/{$sale}/documenti"), ['files' => [$this->pdf('caparra.pdf')]]);
        $path = DB::table('documents')->value('path');
        $this->confirm($sale);

        // Confermata: niente cestino e la cancellazione è rifiutata.
        $this->get($this->url('/pratiche'))->assertInertia(fn (AssertableInertia $p) => $p->where('sales.data.0.can_delete', false));
        $this->delete($this->url("/pratiche/{$sale}"))->assertSessionHas('error');
        $this->assertSame(1, DB::table('sales')->count());

        $this->post($this->url("/pratiche/{$sale}/annulla"), ['version' => $this->version($sale), 'reason' => 'Finanziamento rifiutato'])->assertSessionHas('status');
        $this->get($this->url('/pratiche'))->assertInertia(fn (AssertableInertia $p) => $p->where('sales.data.0.can_delete', true));

        // Un operatore non vede il cestino e non può cancellare.
        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator)->get($this->url('/pratiche'))->assertInertia(fn (AssertableInertia $p) => $p->where('sales.data.0.can_delete', false));
        $this->delete($this->url("/pratiche/{$sale}"))->assertForbidden();

        // Un altro rivenditore non la raggiunge.
        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->delete($this->tenantUrl($beta, "/gestionale/pratiche/{$sale}"))->assertNotFound();

        $this->loginTenantUser($this->admin)->delete($this->url("/pratiche/{$sale}"), ['stato' => 'cancelled'])
            ->assertRedirect($this->url('/pratiche?stato=cancelled'))->assertSessionHas('status');

        $this->assertSame(0, DB::table('sales')->count());
        $this->assertSame(0, DB::table('sale_revisions')->count());
        $this->assertSame(0, DB::table('documents')->count());
        Storage::disk('private')->assertMissing($path);
        // Il veicolo resta in vendita e la cancellazione resta nel registro attività con i dati essenziali.
        $this->assertSame(CommercialStatus::ForSale->value, DB::table('stock_entries')->where('id', $entry)->value('commercial_status'));
        $log = DB::table('audit_logs')->where('action', 'sale.deleted')->first();
        $this->assertNotNull($log);
        $meta = json_decode($log->metadata, true);
        $this->assertSame('Rossi Mario', $meta['cliente'] ?? null);
        $this->assertSame('Finanziamento rifiutato', $meta['motivo_annullamento']);
        $this->assertSame(['caparra.pdf'], $meta['allegati']);
        $this->get($this->url('/attivita'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('logs.data.0.action', 'Pratica annullata cancellata')
            ->where('logs.data.0.subject', fn ($v) => str_contains((string) $v, "Pratica n. {$sale} (cancellata)")));

        // Il veicolo si vende ancora normalmente.
        $again = $this->draft($entry, $this->customer('Verdi', 'Lucia'));
        $this->confirm($again)->assertSessionHas('status');
    }

    public function test_a_cancelled_draft_can_be_deleted_too(): void
    {
        $sale = $this->draft($this->vehicle(), $this->customer());
        $this->delete($this->url("/pratiche/{$sale}"))->assertSessionHas('error');
        $this->post($this->url("/pratiche/{$sale}/annulla-bozza"), ['version' => $this->version($sale)])->assertSessionHas('status');
        $this->delete($this->url("/pratiche/{$sale}"))->assertRedirect($this->url('/pratiche'));
        $this->assertSame(0, DB::table('sales')->count());
        $this->get($this->url("/pratiche/{$sale}"))->assertNotFound();
    }

    public function test_pages_render_and_draft_can_be_cancelled(): void
    {
        $entry = $this->vehicle();
        $customer = $this->customer();
        $this->get($this->url("/pratiche/nuova?veicolo={$entry}&cliente={$customer}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Sales/Form')->where('preset.stock_entry_id', (string) $entry)->where('preset.customer_id', (string) $customer));
        $sale = $this->draft($entry, $customer);
        $this->get($this->url('/pratiche'))->assertInertia(fn (AssertableInertia $p) => $p->component('Gestionale/Sales/Index')->has('sales.data', 1));
        $this->get($this->url('/pratiche?stato=confirmed'))->assertInertia(fn (AssertableInertia $p) => $p->has('sales.data', 0));
        $this->get($this->url("/pratiche/{$sale}/modifica"))->assertInertia(fn (AssertableInertia $p) => $p->component('Gestionale/Sales/Form'));

        $this->post($this->url("/pratiche/{$sale}/annulla-bozza"), ['version' => $this->version($sale)])->assertSessionHas('status');
        $this->assertSame('cancelled', DB::table('sales')->value('status'));
        $this->assertSame(CommercialStatus::ForSale->value, DB::table('stock_entries')->where('id', $entry)->value('commercial_status'));
        $this->assertSame(0, OutboxEvent::query()->count());
    }
}

class FailingTestHandler implements OutboxHandler
{
    public function handle(OutboxEvent $event): string
    {
        throw new RuntimeException('Canale non raggiungibile');
    }

    public function test_nuova_pratica_crea_cliente_e_veicolo_al_volo_dal_pannello(): void
    {
        $this->get($this->url('/pratiche/nuova'))->assertInertia(fn (AssertableInertia $p) => $p->component('Gestionale/Sales/Form')->has('catalog'));

        $c = $this->postJson($this->url('/clienti'), $this->customerData('Mario', 'Rossi'))
            ->assertCreated()->assertJsonPath('label', 'Rossi Mario');
        $this->assertDatabaseHas('customers', ['id' => (int) $c->json('value'), 'last_name' => 'Rossi']);

        // Scheda minima: basta la marca, nasce in bozza.
        $v = $this->postJson($this->url('/veicoli'), ['type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'plate' => 'ab123cd'])
            ->assertCreated()->assertJsonPath('label', 'Fiat Panda · AB123CD');
        $this->assertDatabaseHas('stock_entries', ['id' => (int) $v->json('value'), 'editorial_status' => 'draft']);

        // Errori di validazione e doppioni tornano come JSON 422, leggibili dal pannello.
        $this->postJson($this->url('/clienti'), ['kind' => 'private'])->assertStatus(422)->assertJsonValidationErrors(['first_name', 'last_name', 'address.street']);
        $this->postJson($this->url('/veicoli'), ['type' => 'car', 'make' => 'Fiat', 'plate' => 'AB123CD'])->assertStatus(422)->assertJsonValidationErrors(['duplicates']);

        $this->draft((int) $v->json('value'), (int) $c->json('value'));
    }
}
