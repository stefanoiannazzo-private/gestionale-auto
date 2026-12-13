<?php

namespace Tests\Feature\Acceptance;

use App\Enums\UserRole;
use App\Models\Inquiry;
use App\Models\OutboxEvent;
use App\Models\Publication;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Publishing\Channels\ChannelResult;
use App\Services\Publishing\Channels\SimulatorChannel;
use App\Services\Vehicles\Publishability;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Scenari di collaudo della specifica (§7) che attraversano più moduli, con i numeri della
 * specifica. Gli scenari già coperti altrove sono elencati in docs/TASKS.md.
 */
class SpecScenariosTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Storage::fake('public');
        config(['channels.simulator' => true]);
        $this->alfa = $this->makeTenant('alfa');
        $this->admin = $this->makeUser($this->alfa, UserRole::Admin, 'admin@alfa.test');
        $this->loginTenantUser($this->admin);
    }

    private function g(string $path = '', ?Tenant $tenant = null): string
    {
        return $this->tenantUrl($tenant ?? $this->alfa, '/gestionale'.$path);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    private function vehicleData(array $over = []): array
    {
        return array_replace([
            'type' => 'car', 'make' => 'Fiat', 'model' => 'Tipo', 'title' => 'Fiat Tipo collaudo', 'registration_year' => 2020, 'mileage_km' => 60000,
            'fuel' => 'diesel', 'base_price' => '12.900', 'public_description' => 'Descrizione.', 'purchase_price' => '10.000',
        ], $over);
    }

    private function readyVehicle(array $over = []): int
    {
        $this->post($this->g('/veicoli'), $this->vehicleData($over))->assertSessionHasNoErrors();
        $id = (int) DB::table('stock_entries')->max('id');
        $this->post($this->g("/veicoli/{$id}/foto"), ['photo' => UploadedFile::fake()->image('f.jpg', 800, 600)])->assertSessionHasNoErrors();
        $this->post($this->g("/veicoli/{$id}/pronta"))->assertSessionHas('status');

        return $id;
    }

    private function pub(int $entry, string $channel): Publication
    {
        return Publication::withoutGlobalScopes()->where('stock_entry_id', $entry)->where('channel', $channel)->firstOrFail();
    }

    private function supplier(): int
    {
        return $this->inAlfa(fn () => tap(new Supplier(['company_name' => 'Officina Collaudo']))->save())->id;
    }

    private function sellAt(int $entry, string $price): int
    {
        $this->post($this->g('/clienti'), ['kind' => 'private', 'first_name' => 'Anna', 'last_name' => 'Verdi', 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Po 2', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT']])->assertSessionHasNoErrors();
        $this->post($this->g('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => DB::table('customers')->max('id'),
            'sale_date' => now()->toDateString(), 'final_price' => $price])->assertSessionHasNoErrors();
        $sale = (int) DB::table('sales')->max('id');
        $this->post($this->g("/pratiche/{$sale}/conferma"), ['version' => DB::table('sales')->where('id', $sale)->value('version')])->assertSessionHas('status');

        return $sale;
    }

    private function pdf(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

        return new UploadedFile($path, 'documento.pdf', null, null, true);
    }

    /** §7.5 Economia, con i numeri della specifica. */
    public function test_scenario_5_economics_with_spec_numbers(): void
    {
        $entry = $this->readyVehicle();
        $supplier = $this->supplier();
        $this->post($this->g("/veicoli/{$entry}/lavorazioni"), [
            'supplier_id' => $supplier, 'description' => 'Lavoro di carrozzeria', 'status' => 'completed',
            'assigned_on' => now()->subDays(5)->toDateString(), 'expected_release_on' => now()->subDay()->toDateString(), 'completed_on' => now()->subDay()->toDateString(),
            'price' => '500', 'vat_mode' => 'plus_vat', 'vat_rate_bp' => 2200, 'price_final' => true,
        ])->assertSessionHasNoErrors();
        foreach ([['transport', '200'], ['transfer', '300']] as [$category, $amount]) {
            $this->post($this->g("/veicoli/{$entry}/spese"), ['category' => $category, 'kind' => 'actual', 'amount' => $amount, 'vat_mode' => 'no_vat'])->assertSessionHasNoErrors();
        }

        $this->get($this->g("/veicoli/{$entry}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('summary.purchase', '€ 10.000,00')
            ->where('summary.actual_total', '€ 1.110,00')
            ->where('summary.gross_cost', '€ 11.110,00')
            ->where('summary.gross_difference', null));

        $this->sellAt($entry, '13.000');
        $this->get($this->g("/veicoli/{$entry}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('summary.actual_total', '€ 1.110,00') // il lavoro non è contato due volte
            ->where('summary.gross_difference', '€ 1.890,00'));
        $this->assertSame(1, DB::table('cost_entries')->where('stock_entry_id', $entry)->whereNotNull('work_order_id')->count());
    }

    /** §7.7 Prezzi: base 12.900, specifico 13.200; il base passa a 12.500. §7.11 L'annuncio non torna in cima. */
    public function test_scenario_7_and_11_price_override_survives_base_change_and_order_is_kept(): void
    {
        $older = $this->readyVehicle();
        $this->post($this->g("/veicoli/{$older}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');
        $this->post($this->g("/veicoli/{$older}/canali"), ['channel' => 'simulator', 'price_mode' => 'override', 'price_override' => '13.200'])->assertSessionHas('status');
        $this->travel(1)->days();
        $newer = $this->readyVehicle(['title' => 'Arrivo più recente', 'model' => 'Panda']);
        $this->post($this->g("/veicoli/{$newer}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');

        $this->travel(1)->hours();
        $this->put($this->g("/veicoli/{$older}"), $this->vehicleData(['base_price' => '12.500']))->assertSessionHasNoErrors();

        $this->assertSame(1320000, $this->inAlfa(fn () => $this->pub($older, 'simulator')->load('stockEntry')->effectivePriceCents()));
        $this->assertSame(1250000, $this->inAlfa(fn () => $this->pub($older, 'site')->load('stockEntry')->effectivePriceCents()));

        $site = $this->get($this->tenantUrl($this->alfa, "/veicoli/{$older}-fiat-tipo-collaudo"))->assertOk();
        $site->assertSee('12.500,00')->assertDontSee('13.200')->assertDontSee('12.900');
        $this->get($this->tenantUrl($this->alfa, '/'))->assertOk()->assertSeeInOrder(['Arrivo più recente', 'Fiat Tipo collaudo']);
    }

    /** §7.8 Vendita con portale indisponibile: errore visibile, vendita confermata, sito non più disponibile. */
    public function test_scenario_8_portal_failure_does_not_undo_the_sale(): void
    {
        $entry = $this->readyVehicle();
        $this->post($this->g("/veicoli/{$entry}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');
        $this->post($this->g("/veicoli/{$entry}/canali"), ['channel' => 'simulator', 'price_mode' => 'base'])->assertSessionHas('status');

        // Da qui il portale non risponde alle rimozioni.
        $this->app->bind(SimulatorChannel::class, fn () => new class(app(Publishability::class)) extends SimulatorChannel
        {
            public function unpublish(Publication $publication): ChannelResult
            {
                return ChannelResult::failed('Portale non raggiungibile (prova).');
            }
        });
        $sale = $this->sellAt($entry, '12.000');

        $this->assertSame('confirmed', DB::table('sales')->where('id', $sale)->value('status'));
        $this->assertSame('sold', DB::table('stock_entries')->where('id', $entry)->value('commercial_status'));
        $sim = $this->pub($entry, 'simulator');
        $this->assertSame('error', $sim->state->value);
        $this->assertSame('Portale non raggiungibile (prova).', $sim->last_error);
        $this->assertSame('removed', $this->pub($entry, 'site')->state->value);
        $this->get($this->tenantUrl($this->alfa, "/veicoli/{$entry}-fiat-tipo-collaudo"))->assertStatus(410);
        $this->get($this->g())->assertInertia(fn (AssertableInertia $p) => $p->where('publicationIssues.count', 1));
    }

    /** §7.13 Arresto dopo la conferma e prima del job: l'evento resta e la rimozione riprende. */
    public function test_scenario_13_outbox_resumes_after_a_crash_before_the_job(): void
    {
        $entry = $this->readyVehicle();
        $this->post($this->g("/veicoli/{$entry}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');

        Queue::fake(); // il worker non parte: simula l'arresto subito dopo il commit
        $this->sellAt($entry, '12.000');
        $this->assertSame('published', $this->pub($entry, 'site')->state->value);
        $this->assertGreaterThan(0, OutboxEvent::query()->whereNull('processed_at')->count());

        // Ripresa: lo scheduler esegue outbox:dispatch, finché restano eventi.
        for ($i = 0; $i < 3 && OutboxEvent::query()->whereNull('processed_at')->exists(); $i++) {
            Artisan::call('outbox:dispatch');
        }
        $this->assertSame(0, OutboxEvent::query()->whereNull('processed_at')->count());
        $this->assertSame('removed', $this->pub($entry, 'site')->state->value);
        $this->assertSame('Veicolo venduto', $this->pub($entry, 'site')->withdrawn_reason);
    }

    /** §7.1 Un utente di B non legge, modifica, scarica o pubblica risorse di A cambiando ID nell'URL. */
    public function test_scenario_1_cross_tenant_url_matrix(): void
    {
        $entry = $this->readyVehicle();
        $this->post($this->g("/veicoli/{$entry}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');
        $supplier = $this->supplier();
        $this->post($this->g("/veicoli/{$entry}/lavorazioni"), ['supplier_id' => $supplier, 'description' => 'Lavoro', 'status' => 'to_start', 'price' => '100', 'vat_mode' => 'no_vat', 'price_final' => true])->assertSessionHasNoErrors();
        $this->post($this->g("/veicoli/{$entry}/spese"), ['category' => 'transport', 'kind' => 'actual', 'amount' => '50', 'vat_mode' => 'no_vat'])->assertSessionHasNoErrors();
        $this->post($this->g("/veicoli/{$entry}/documenti"), ['files' => [$this->pdf()]])->assertSessionHasNoErrors();
        $this->post($this->g('/clienti'), ['kind' => 'private', 'first_name' => 'Anna', 'last_name' => 'Verdi', 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Po 2', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT']])->assertSessionHasNoErrors();
        $customer = (int) DB::table('customers')->max('id');
        $this->post($this->g('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => $customer, 'final_price' => '12.000'])->assertSessionHasNoErrors();
        $sale = (int) DB::table('sales')->max('id');
        $this->post($this->g("/pratiche/{$sale}/documenti"), ['files' => [$this->pdf()]])->assertSessionHasNoErrors();
        $this->post($this->g('/importazioni'), ['files' => [$this->pdf()]]);
        $this->post($this->tenantUrl($this->alfa, '/richieste'), ['name' => 'Luca', 'email' => 'l@esempio.test', 'message' => 'Informazioni', 'privacy' => '1',
            'submission_key' => (string) Str::uuid(), 'started_at' => encrypt(now()->timestamp - 10)])->assertSessionHas('inquiry_sent');

        $ids = [
            'photo' => (int) DB::table('stock_photos')->max('id'),
            'work' => (int) DB::table('work_orders')->max('id'),
            'cost' => (int) DB::table('cost_entries')->whereNull('work_order_id')->max('id'),
            'vdoc' => (int) DB::table('documents')->whereNotNull('stock_entry_id')->max('id'),
            'sdoc' => (int) DB::table('documents')->whereNotNull('sale_id')->max('id'),
            'import' => (int) DB::table('document_imports')->max('id'),
            'pub' => $this->pub($entry, 'site')->id,
            'inquiry' => (int) $this->inAlfa(fn () => Inquiry::query()->value('id')),
            'user' => $this->admin->id,
        ];
        $this->assertNotContains(0, $ids, 'Dati di prova incompleti: '.json_encode($ids));

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $b = fn (string $p) => $this->g($p, $beta);

        $requests = [
            ['get', "/veicoli/{$entry}"], ['get', "/veicoli/{$entry}/modifica"], ['put', "/veicoli/{$entry}"], ['post', "/veicoli/{$entry}/archivia"],
            ['get', "/veicoli/{$entry}/foto/{$ids['photo']}/medium"], ['delete', "/veicoli/{$entry}/foto/{$ids['photo']}"],
            ['get', "/veicoli/{$entry}/documenti/{$ids['vdoc']}"], ['delete', "/veicoli/{$entry}/documenti/{$ids['vdoc']}"],
            ['put', "/veicoli/{$entry}/lavorazioni/{$ids['work']}"], ['delete', "/veicoli/{$entry}/spese/{$ids['cost']}"],
            ['post', "/veicoli/{$entry}/canali"], ['post', "/veicoli/{$entry}/canali/{$ids['pub']}/ritira"],
            ['get', "/clienti/{$customer}"], ['put', "/clienti/{$customer}"], ['post', "/clienti/{$customer}/archivia"],
            ['get', "/fornitori/{$supplier}"], ['post', "/fornitori/{$supplier}/archivia"],
            ['get', "/pratiche/{$sale}"], ['post', "/pratiche/{$sale}/conferma"], ['get', "/pratiche/{$sale}/documenti/{$ids['sdoc']}"],
            ['get', "/importazioni/{$ids['import']}"], ['get', "/importazioni/{$ids['import']}/file"], ['post', "/importazioni/{$ids['import']}/scarta"],
            ['post', "/richieste/{$ids['inquiry']}/gestita"], ['get', "/utenti/{$ids['user']}"], ['post', "/utenti/{$ids['user']}/disattiva"],
        ];
        foreach ($requests as [$method, $path]) {
            $status = $this->{$method}($b($path), ['version' => 1, 'channel' => 'site', 'price_mode' => 'base'])->getStatusCode();
            $this->assertContains($status, [403, 404], strtoupper($method)." {$path} da B ha risposto {$status}");
        }

        // Una bozza di B non può puntare a veicoli o clienti di A.
        $this->post($b('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => $customer, 'final_price' => '1'])->assertSessionHasErrors(['stock_entry_id', 'customer_id']);
        // Sito pubblico di B: nessuna risorsa di A.
        $this->get($this->tenantUrl($beta, "/veicoli/{$entry}"))->assertNotFound();
        $this->get($this->tenantUrl($beta, "/foto/{$ids['photo']}/medium"))->assertNotFound();

        // A è intatto.
        $this->assertSame('published', $this->pub($entry, 'site')->state->value);
        $this->assertSame('draft', DB::table('sales')->where('id', $sale)->value('status'));
        $this->assertSame(2, DB::table('documents')->count());
        $this->assertSame('new', $this->inAlfa(fn () => Inquiry::query()->value('status')));
        $this->assertSame('active', DB::table('users')->where('id', $this->admin->id)->value('status'));
    }

    /** §7.12 Nessun file privato nella cartella pubblica, nessun dato interno nelle risposte pubbliche. */
    public function test_scenario_12_private_files_never_land_in_public_storage(): void
    {
        $entry = $this->readyVehicle(['plate' => 'ZZ999ZZ', 'internal_notes' => 'NOTA-INTERNA', 'purchase_price' => '9.876']);
        $this->post($this->g("/veicoli/{$entry}/documenti"), ['files' => [$this->pdf()]])->assertSessionHasNoErrors();
        $this->post($this->g("/veicoli/{$entry}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNotEmpty(Storage::disk('private')->allFiles("tenants/{$this->alfa->id}"));

        $public = '';
        foreach (['/', '/veicoli', "/veicoli/{$entry}-fiat-tipo-collaudo", '/sitemap.xml', '/robots.txt', '/contatti'] as $path) {
            $public .= $this->get($this->tenantUrl($this->alfa, $path))->assertOk()->getContent();
        }
        foreach (['ZZ999ZZ', 'ZZ 999 ZZ', 'NOTA-INTERNA', '9.876', '987600', 'documento.pdf', 'tenants/', 'Anna', 'APP_KEY'] as $secret) {
            $this->assertStringNotContainsString($secret, $public, "Dato interno esposto: {$secret}");
        }
    }
}
