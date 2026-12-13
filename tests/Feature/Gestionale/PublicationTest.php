<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Jobs\ProcessOutbox;
use App\Models\OutboxEvent;
use App\Models\Publication;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Outbox\OutboxDispatcher;
use App\Services\Platform\TenantProvisioner;
use App\Services\Publishing\ChannelRegistry;
use App\Services\Publishing\Channels\SiteChannel;
use App\Support\Tenancy\TenantCache;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Accettazione Fase 8: il prezzo ereditato segue il prezzo base, un prezzo specifico non viene
 * sovrascritto; un veicolo venduto non torna pubblico per un vecchio job; nessun portale
 * esterno viene simulato come successo reale.
 */
class PublicationTest extends TestCase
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

    private function url(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale'.$path);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    private function vehicleData(array $over = []): array
    {
        return array_replace([
            'type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'title' => 'Fiat Panda di prova', 'registration_year' => 2019, 'mileage_km' => 48000,
            'fuel' => 'petrol', 'base_price' => '8.000', 'public_description' => 'Descrizione di prova.', 'purchase_price' => '5.000',
        ], $over);
    }

    private function readyVehicle(array $over = []): int
    {
        $this->post($this->url('/veicoli'), $this->vehicleData($over))->assertSessionHasNoErrors();
        $id = (int) DB::table('stock_entries')->max('id');
        $this->post($this->url("/veicoli/{$id}/foto"), ['photo' => UploadedFile::fake()->image('foto.jpg', 800, 600)])->assertSessionHasNoErrors();
        $this->post($this->url("/veicoli/{$id}/pronta"))->assertSessionHas('status');

        return $id;
    }

    private function publish(int $entry, string $channel = 'site', array $price = ['price_mode' => 'base']): TestResponse
    {
        return $this->post($this->url("/veicoli/{$entry}/canali"), ['channel' => $channel, ...$price]);
    }

    private function pub(int $entry, string $channel = 'site'): Publication
    {
        return Publication::withoutGlobalScopes()->where('stock_entry_id', $entry)->where('channel', $channel)->firstOrFail();
    }

    private function sell(int $entry): void
    {
        $this->post($this->url('/clienti'), ['kind' => 'private', 'first_name' => 'Mario', 'last_name' => 'Rossi', 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT']]);
        $this->post($this->url('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => DB::table('customers')->max('id'), 'sale_date' => now()->toDateString(), 'final_price' => '8.000']);
        $sale = (int) DB::table('sales')->max('id');
        $this->post($this->url("/pratiche/{$sale}/conferma"), ['version' => DB::table('sales')->where('id', $sale)->value('version')])->assertSessionHas('status');
    }

    public function test_publishing_on_the_site_records_first_publication_and_invalidates_cache(): void
    {
        $entry = $this->readyVehicle();
        $this->publish($entry)->assertSessionHas('status');

        $pub = $this->pub($entry);
        $this->assertSame('published', $pub->state->value);
        $this->assertSame($pub->version, $pub->synced_version);
        $this->assertNotNull($pub->first_published_at);
        $this->assertSame($this->admin->id, $pub->approved_by);
        $this->assertNotNull($this->inAlfa(fn () => app(TenantCache::class)->get(SiteChannel::CACHE_VERSION_KEY)));
        $this->assertSame(['publish'], DB::table('publication_attempts')->where('outcome', 'success')->pluck('action')->all());
    }

    public function test_publication_requirements_block_publishing_not_saving(): void
    {
        $this->post($this->url('/veicoli'), ['type' => 'car', 'make' => 'Fiat'])->assertSessionHasNoErrors();
        $draft = (int) DB::table('stock_entries')->max('id');
        $this->publish($draft)->assertSessionHas('error', 'Segna la scheda come «pronta» prima di pubblicarla.');

        $entry = $this->readyVehicle();
        $this->publish($entry, 'subito')->assertSessionHas('error');
        $this->publish($entry, 'inesistente')->assertSessionHasErrors('channel');
        $this->publish($entry, 'site', ['price_mode' => 'override', 'price_override' => ''])->assertSessionHasErrors('price_override');
        $this->assertSame(0, DB::table('publications')->count());
    }

    public function test_inherited_price_follows_base_and_override_is_kept(): void
    {
        $entry = $this->readyVehicle();
        $this->publish($entry);
        $this->publish($entry, 'simulator', ['price_mode' => 'override', 'price_override' => '7.500']);
        $first = $this->pub($entry)->first_published_at;

        $this->travel(5)->minutes();
        $this->put($this->url("/veicoli/{$entry}"), $this->vehicleData(['base_price' => '7.900']))->assertSessionHasNoErrors();

        [$site, $sim] = $this->inAlfa(fn () => [$this->pub($entry)->load('stockEntry'), $this->pub($entry, 'simulator')->load('stockEntry')]);
        $this->assertSame(790000, $site->effectivePriceCents());
        $this->assertSame(750000, $sim->effectivePriceCents());
        $this->assertSame(750000, $sim->price_override_cents);
        $this->assertSame(2, $sim->version);
        $this->assertSame(2, $sim->synced_version);
        $this->assertSame('published', $sim->state->value);
        // Il cambio prezzo non riporta in cima l'annuncio.
        $this->assertTrue($first->equalTo($site->first_published_at));

        $this->get($this->url("/veicoli/{$entry}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('channels.0.publication.effective_price', '€ 7.900,00')->where('channels.0.publication.price_mode', 'base')
            ->where('channels.1.publication.effective_price', '€ 7.500,00')->where('channels.1.publication.price_mode', 'override'));
    }

    public function test_confirmed_sale_withdraws_from_every_channel(): void
    {
        $entry = $this->readyVehicle();
        $this->publish($entry);
        $this->publish($entry, 'simulator');

        $this->sell($entry);

        foreach (['site', 'simulator'] as $channel) {
            $pub = $this->pub($entry, $channel);
            $this->assertSame('removed', $pub->state->value, $channel);
            $this->assertSame('unpublished', $pub->desired_state);
            $this->assertSame('Veicolo venduto', $pub->withdrawn_reason);
        }
        $this->assertStringContainsString('2 canali', OutboxEvent::query()->where('type', 'sale.confirmed')->value('result'));
        $this->publish($entry)->assertSessionHas('error', 'Il veicolo è venduto: non si pubblica.');
    }

    public function test_an_old_publish_job_never_puts_a_sold_vehicle_back_online(): void
    {
        $entry = $this->readyVehicle();
        Queue::fake([ProcessOutbox::class]); // gli eventi restano in coda, come con un worker in ritardo
        $this->publish($entry, 'simulator');
        $this->sell($entry);

        // Il vecchio evento di pubblicazione viene elaborato DOPO la vendita.
        app(OutboxDispatcher::class)->dispatch();

        $pub = $this->pub($entry, 'simulator');
        $this->assertSame('removed', $pub->state->value);
        $this->assertNull($pub->first_published_at);
        $this->assertSame(0, DB::table('publication_attempts')->whereIn('action', ['publish', 'update'])->where('outcome', 'success')->count());
    }

    public function test_superseded_versions_send_nothing(): void
    {
        $entry = $this->readyVehicle();
        Queue::fake([ProcessOutbox::class]);
        $this->publish($entry, 'simulator', ['price_mode' => 'override', 'price_override' => '7.000']);
        $pub = $this->pub($entry, 'simulator');
        $this->put($this->url("/veicoli/{$entry}/canali/{$pub->id}"), ['price_mode' => 'override', 'price_override' => '6.900'])->assertSessionHas('status');

        app(OutboxDispatcher::class)->dispatch();

        $this->assertSame(['skipped', 'success'], DB::table('publication_attempts')->orderBy('id')->pluck('outcome')->all());
        $pub = $pub->fresh();
        $this->assertSame(2, $pub->synced_version);
        $this->assertSame(690000, $pub->price_override_cents);
    }

    public function test_channel_errors_are_retried_with_backoff_then_stop(): void
    {
        $entry = $this->readyVehicle(['title' => 'Prova ERRORE-SIM']);
        $this->publish($entry, 'simulator');

        $pub = $this->pub($entry, 'simulator');
        $this->assertSame('error', $pub->state->value);
        $this->assertSame(1, $pub->failures);
        $this->assertStringContainsString('Nuovo tentativo tra 1 min', DB::table('publication_attempts')->value('message'));

        foreach ([1, 5, 15, 60, 180] as $minutes) {
            $this->travel($minutes)->minutes();
            app(OutboxDispatcher::class)->dispatch();
        }
        $pub = $pub->fresh();
        $this->assertSame(6, $pub->failures);
        $this->assertStringContainsString('serve un intervento', DB::table('publication_attempts')->latest('id')->value('message'));
        $this->travel(1)->days();
        $this->assertSame(['processed' => 0, 'failed' => 0], app(OutboxDispatcher::class)->dispatch());

        // Corretto il problema, il nuovo tentativo manuale pubblica.
        DB::table('stock_entries')->where('id', $entry)->update(['title' => 'Prova corretta']);
        $this->post($this->url("/veicoli/{$entry}/canali/{$pub->id}/riprova"))->assertSessionHas('status');
        $this->assertSame('published', $pub->fresh()->state->value);
    }

    public function test_vehicles_no_longer_ready_are_withdrawn(): void
    {
        $entry = $this->readyVehicle();
        $this->publish($entry);
        $photo = (int) DB::table('stock_photos')->value('id');

        $this->delete($this->url("/veicoli/{$entry}/foto/{$photo}"));
        $this->assertSame('draft', DB::table('stock_entries')->where('id', $entry)->value('editorial_status'));
        $pub = $this->pub($entry);
        $this->assertSame('removed', $pub->state->value);
        $this->assertStringContainsString('bozza', $pub->withdrawn_reason);

        $other = $this->readyVehicle(['title' => 'Seconda']);
        $this->publish($other);
        $this->post($this->url("/veicoli/{$other}/archivia"));
        $this->assertSame('Scheda archiviata', $this->pub($other)->withdrawn_reason);
    }

    public function test_manual_withdrawal_and_republication_keep_first_date(): void
    {
        $entry = $this->readyVehicle();
        $this->publish($entry);
        $pub = $this->pub($entry);
        $first = $pub->first_published_at;

        $this->travel(2)->days();
        $this->post($this->url("/veicoli/{$entry}/canali/{$pub->id}/ritira"))->assertSessionHas('status');
        $this->assertSame('removed', $pub->fresh()->state->value);
        $this->publish($entry)->assertSessionHas('status');
        $this->assertTrue($first->equalTo($pub->fresh()->first_published_at));
        $this->assertSame('published', $pub->fresh()->state->value);
    }

    public function test_suspended_tenant_publications_are_not_sent(): void
    {
        $entry = $this->readyVehicle();
        Queue::fake([ProcessOutbox::class]);
        $this->publish($entry, 'simulator');
        DB::table('tenants')->where('id', $this->alfa->id)->update(['status' => 'suspended']);

        app(OutboxDispatcher::class)->dispatch();
        $pub = $this->pub($entry, 'simulator');
        $this->assertSame('removed', $pub->state->value);
        $this->assertSame('Rivenditore sospeso', $pub->withdrawn_reason);
    }

    public function test_portals_are_declared_not_configured_and_simulator_never_exists_in_production(): void
    {
        $entry = $this->readyVehicle();
        $this->get($this->url("/veicoli/{$entry}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('channels', fn ($c) => collect($c)->pluck('status', 'key')->all() === ['site' => 'configured', 'simulator' => 'simulator', 'subito' => 'not_configured', 'autoscout24_it' => 'not_configured', 'automobile_it' => 'not_configured']));

        $this->app['env'] = 'production';
        $this->assertArrayNotHasKey('simulator', app(ChannelRegistry::class)->all());
        $this->app['env'] = 'staging';
        $this->assertArrayNotHasKey('simulator', app(ChannelRegistry::class)->all());
    }

    public function test_permissions_and_tenant_isolation(): void
    {
        $entry = $this->readyVehicle();
        $this->publish($entry);
        $pub = $this->pub($entry);

        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator)->get($this->url('/pubblicazioni'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Publications/Index')->has('publications.data', 1)->where('channels.0.published', 1));

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->post($this->tenantUrl($beta, "/gestionale/veicoli/{$entry}/canali/{$pub->id}/ritira"))->assertNotFound();
        $this->get($this->tenantUrl($beta, '/gestionale/pubblicazioni'))->assertInertia(fn (AssertableInertia $p) => $p->has('publications.data', 0));
        $this->assertSame('published', $pub->fresh()->state->value);
    }

    public function test_suspending_the_dealer_withdraws_portal_listings_but_keeps_site_for_reactivation(): void
    {
        $entry = $this->readyVehicle();
        $this->publish($entry)->assertSessionHas('status');
        $this->publish($entry, 'simulator')->assertSessionHas('status');
        $this->assertSame('published', $this->pub($entry, 'simulator')->state->value);

        $withdrawn = app(TenantProvisioner::class)->suspend($this->alfa->refresh(), 'Prova D-010');

        $this->assertSame(1, $withdrawn);
        $sim = $this->pub($entry, 'simulator');
        $this->assertSame('removed', $sim->state->value);
        $this->assertSame('Rivenditore sospeso', $sim->withdrawn_reason);
        $this->assertSame('published', $this->pub($entry)->desired_state);
    }
}
