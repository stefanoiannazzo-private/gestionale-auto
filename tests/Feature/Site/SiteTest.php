<?php

namespace Tests\Feature\Site;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Inquiry;
use App\Models\Publication;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Accettazione Fase 9: sul sito compaiono solo veicoli pubblicati e non venduti, senza dati
 * interni; venduti e ritirati rispondono 410; le richieste sono salvate anche se l'email fallisce.
 */
class SiteTest extends TestCase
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

    private function site(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, $path);
    }

    private function gest(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale'.$path);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    /** Crea dal gestionale un veicolo pronto e (se richiesto) pubblicato sul sito. */
    private function vehicle(array $over = [], bool $publish = true): int
    {
        $this->post($this->gest('/veicoli'), array_replace([
            'type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'title' => 'Fiat Panda di prova', 'registration_year' => 2019, 'mileage_km' => 48000,
            'fuel' => 'petrol', 'base_price' => '8.000', 'public_description' => 'Descrizione pubblica.', 'purchase_price' => '4.321',
        ], $over))->assertSessionHasNoErrors();
        $id = (int) DB::table('stock_entries')->max('id');
        $this->post($this->gest("/veicoli/{$id}/foto"), ['photo' => UploadedFile::fake()->image('foto.jpg', 800, 600)])->assertSessionHasNoErrors();
        $this->post($this->gest("/veicoli/{$id}/pronta"))->assertSessionHas('status');
        if ($publish) {
            $this->post($this->gest("/veicoli/{$id}/canali"), ['channel' => 'site', 'price_mode' => 'base'])->assertSessionHas('status');
        }

        return $id;
    }

    private function sitePub(int $entry): Publication
    {
        return Publication::withoutGlobalScopes()->where('stock_entry_id', $entry)->where('channel', 'site')->firstOrFail();
    }

    private function sell(int $entry): void
    {
        $this->post($this->gest('/clienti'), ['kind' => 'private', 'first_name' => 'Mario', 'last_name' => 'Rossi', 'domicile_same_as_residence' => true,
            'address' => ['street' => 'Via Roma 1', 'postal_code' => '10100', 'city' => 'Torino', 'province' => 'TO', 'country' => 'IT']]);
        $this->post($this->gest('/pratiche'), ['stock_entry_id' => $entry, 'customer_id' => DB::table('customers')->max('id'), 'sale_date' => now()->toDateString(), 'final_price' => '8.000']);
        $sale = (int) DB::table('sales')->max('id');
        $this->post($this->gest("/pratiche/{$sale}/conferma"), ['version' => DB::table('sales')->where('id', $sale)->value('version')])->assertSessionHas('status');
    }

    private function inquiry(array $over = []): array
    {
        return array_replace([
            'name' => 'Luca Bianchi', 'email' => 'luca@esempio.test', 'phone' => null, 'message' => 'Vorrei informazioni.',
            'privacy' => '1', 'submission_key' => (string) Str::uuid(), 'started_at' => encrypt(now()->timestamp - 10), 'website' => '',
        ], $over);
    }

    public function test_only_published_unsold_vehicles_are_listed_newest_first(): void
    {
        $old = $this->vehicle(['title' => 'Prima pubblicata']);
        $new = $this->vehicle(['title' => 'Ultima pubblicata', 'make' => 'Renault', 'model' => 'Clio']);
        $this->vehicle(['title' => 'Mai pubblicata'], publish: false);
        $this->sitePub($old)->forceFill(['first_published_at' => now()->subDays(5)])->save();

        $this->get($this->site('/veicoli'))->assertOk()
            ->assertSeeInOrder(['Ultima pubblicata', 'Prima pubblicata'])
            ->assertDontSee('Mai pubblicata');
        $this->get($this->site('/'))->assertOk()->assertSee('Ultima pubblicata');

        $this->sell($new);
        $this->get($this->site('/veicoli'))->assertOk()->assertDontSee('Ultima pubblicata')->assertSee('Prima pubblicata');
    }

    public function test_public_pages_never_expose_internal_fields(): void
    {
        $id = $this->vehicle(['plate' => 'AB123CD', 'vin' => 'ZFA31200000123456', 'internal_notes' => 'NOTA-RISERVATA-XYZ', 'purchase_price' => '4.321']);

        $detail = $this->get($this->site("/veicoli/{$id}"))->assertRedirect();
        $html = $this->get($detail->headers->get('Location'))->assertOk()->assertSee('Fiat Panda di prova')->getContent();
        $html .= $this->get($this->site('/veicoli'))->getContent().$this->get($this->site('/sitemap.xml'))->getContent();

        foreach (['AB123CD', 'AB 123 CD', 'ZFA31200000123456', 'NOTA-RISERVATA-XYZ', '4.321', '432100'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "Il sito espone un dato interno: {$secret}");
        }
    }

    public function test_detail_redirects_to_canonical_slug_and_has_structured_data(): void
    {
        $id = $this->vehicle();
        $canonical = $this->site("/veicoli/{$id}-fiat-panda-di-prova");

        $this->get($this->site("/veicoli/{$id}-slug-vecchio"))->assertRedirect($canonical)->assertStatus(301);
        $this->get($canonical)->assertOk()
            ->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
            ->assertSee('application/ld+json', false)
            ->assertDontSee('noindex');
    }

    public function test_vehicle_without_public_description_can_be_ready_and_published(): void
    {
        $id = $this->vehicle(['public_description' => '']);

        $this->assertSame('published', $this->sitePub($id)->state->value);
        $this->get($this->site("/veicoli/{$id}-fiat-panda-di-prova"))->assertOk()
            ->assertSee('Fiat Panda di prova')
            ->assertDontSee('id="desc"', false)
            ->assertSee('<meta name="description" content="2019 · 48.000 km · Benzina">', false);
    }

    public function test_vehicle_page_offers_the_public_link_only_when_visible_on_the_site(): void
    {
        $published = $this->vehicle();
        $draft = $this->vehicle(['title' => 'Non pubblicata'], false);

        $this->get($this->gest("/veicoli/{$published}"))->assertOk()
            ->assertInertia(fn ($p) => $p->where('publicLink', $this->site("/veicoli/{$published}-fiat-panda-di-prova")));
        $this->get($this->gest("/veicoli/{$draft}"))->assertOk()
            ->assertInertia(fn ($p) => $p->where('publicLink', null));

        $this->sell($published);
        $this->get($this->gest("/veicoli/{$published}"))->assertInertia(fn ($p) => $p->where('publicLink', null));
    }

    public function test_sold_or_withdrawn_vehicle_answers_410_and_hides_photos(): void
    {
        $sold = $this->vehicle();
        $withdrawn = $this->vehicle(['title' => 'Ritirata']);
        $photo = (int) DB::table('stock_photos')->where('stock_entry_id', $sold)->value('id');
        $this->get($this->site("/foto/{$photo}/medium"))->assertOk();

        $this->sell($sold);
        $pub = $this->sitePub($withdrawn);
        $this->post($this->gest("/veicoli/{$withdrawn}/canali/{$pub->id}/ritira"))->assertSessionHas('status');

        $this->get($this->site("/veicoli/{$sold}-fiat-panda-di-prova"))->assertStatus(410)->assertHeader('X-Robots-Tag', 'noindex');
        $this->get($this->site("/veicoli/{$withdrawn}-ritirata"))->assertStatus(410);
        $this->get($this->site("/foto/{$photo}/medium"))->assertNotFound();
        $this->get($this->site('/veicoli/999999'))->assertNotFound();
        $this->get($this->site('/sitemap.xml'))->assertOk()->assertDontSee("/veicoli/{$sold}-");
    }

    public function test_other_tenants_and_suspended_tenants_do_not_show_the_vehicle(): void
    {
        $id = $this->vehicle();
        $this->makeTenant('beta');
        $this->get($this->tenantUrl('beta', "/veicoli/{$id}"))->assertNotFound();
        $this->get($this->tenantUrl('beta', '/veicoli'))->assertOk()->assertDontSee('Fiat Panda di prova');
        $photo = (int) DB::table('stock_photos')->value('id');
        $this->get($this->tenantUrl('beta', "/foto/{$photo}/medium"))->assertNotFound();

        $this->alfa->forceFill(['status' => TenantStatus::Suspended])->save();
        $this->get($this->site('/veicoli'))->assertStatus(503)->assertDontSee('Fiat Panda di prova');
    }

    public function test_filters_are_validated_and_model_depends_on_make(): void
    {
        $this->vehicle(['title' => 'Panda economica', 'base_price' => '6.000']);
        $this->vehicle(['title' => 'Clio costosa', 'make' => 'Renault', 'model' => 'Clio', 'base_price' => '15.000']);

        $this->get($this->site('/veicoli?prezzo_a=10000'))->assertOk()->assertSee('Panda economica')->assertDontSee('Clio costosa')
            ->assertSee('noindex', false);
        // Valori non validi ignorati senza errori.
        $this->get($this->site('/veicoli?km_max=abc&ordina=boh&tipo=camion&anno_da[]=1'))->assertOk()->assertSee('Panda economica')->assertSee('Clio costosa');
        // Il modello senza marca non filtra.
        $this->get($this->site('/veicoli?modello=Clio'))->assertOk()->assertSee('Panda economica');
        $this->get($this->site('/veicoli?marca=Renault&modello=Clio'))->assertOk()->assertSee('Clio costosa')->assertDontSee('Panda economica');
        $this->get($this->site('/veicoli?ordina=prezzo_desc'))->assertOk()->assertSeeInOrder(['Clio costosa', 'Panda economica']);
        $this->get($this->site('/veicoli'))->assertOk()->assertDontSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.$this->site('/veicoli').'">', false);
    }

    public function test_inquiry_is_saved_even_if_email_fails_and_not_duplicated(): void
    {
        $id = $this->vehicle();
        $this->inAlfa(fn () => TenantSetting::current()->fill(['email' => 'info@alfa.test'])->save());
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP non raggiungibile'));

        $data = $this->inquiry(['vehicle_id' => $id]);
        $this->post($this->site('/richieste'), $data)->assertRedirect()->assertSessionHas('inquiry_sent');
        $this->post($this->site('/richieste'), $data)->assertRedirect()->assertSessionHas('inquiry_sent');

        $rows = $this->inAlfa(fn () => Inquiry::query()->get());
        $this->assertCount(1, $rows);
        $this->assertSame('failed', $rows[0]->notification_status);
        $this->assertSame($id, $rows[0]->stock_entry_id);
        $this->assertSame('Fiat Panda di prova', $rows[0]->vehicle_title);
        $this->assertNotNull($rows[0]->privacy_acknowledged_at);
    }

    public function test_inquiry_validation_spam_and_rate_limit(): void
    {
        // Serve un contatto e il consenso privacy.
        $this->post($this->site('/richieste'), $this->inquiry(['email' => null, 'privacy' => null]))->assertSessionHasErrors(['email', 'privacy']);
        // Trappola e invio troppo rapido: risposta di successo, nulla salvato.
        $this->post($this->site('/richieste'), $this->inquiry(['website' => 'http://spam.test']))->assertSessionHas('inquiry_sent');
        $this->post($this->site('/richieste'), $this->inquiry(['started_at' => encrypt(now()->timestamp)]))->assertSessionHas('inquiry_sent');
        $this->post($this->site('/richieste'), $this->inquiry(['started_at' => 'manomesso']))->assertSessionHas('inquiry_sent');
        $this->assertSame(0, $this->inAlfa(fn () => Inquiry::query()->count()));

        // Veicolo non pubblico: rifiutato.
        $hidden = $this->vehicle(publish: false);
        $this->post($this->site('/richieste'), $this->inquiry(['vehicle_id' => $hidden]))->assertSessionHasErrors('message');

        RateLimiter::clear('x');
        for ($i = 0; $i < 4; $i++) {
            $this->post($this->site('/richieste'), $this->inquiry())->assertSessionHasNoErrors();
        }
        $this->post($this->site('/richieste'), $this->inquiry())->assertSessionHasErrors('message');
        $this->assertSame(4, $this->inAlfa(fn () => Inquiry::query()->count()));
        $this->assertSame('skipped', $this->inAlfa(fn () => Inquiry::query()->value('notification_status')));
    }

    public function test_gestionale_lists_inquiries_and_marks_them_handled(): void
    {
        $this->post($this->site('/richieste'), $this->inquiry())->assertSessionHas('inquiry_sent');
        $inquiry = $this->inAlfa(fn () => Inquiry::query()->firstOrFail());

        $this->get($this->gest('/richieste'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Gestionale/Inquiries/Index')->where('newCount', 1)->where('inquiries.data.0.name', 'Luca Bianchi'));
        $this->post($this->gest("/richieste/{$inquiry->id}/gestita"))->assertSessionHas('status');
        $this->assertSame('handled', $inquiry->refresh()->status);
        $this->assertSame($this->admin->id, $inquiry->handled_by);

        // Un operatore può gestirle; il permesso è verificato sul server.
        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator)->get($this->gest('/richieste'))->assertOk();
    }

    public function test_inquiries_are_isolated_between_tenants(): void
    {
        $this->post($this->site('/richieste'), $this->inquiry())->assertSessionHas('inquiry_sent');
        $id = $this->inAlfa(fn () => Inquiry::query()->value('id'));

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->get($this->tenantUrl($beta, '/gestionale/richieste'))->assertOk()->assertInertia(fn ($page) => $page->where('newCount', 0)->where('inquiries.data', []));
        $this->post($this->tenantUrl($beta, "/gestionale/richieste/{$id}/gestita"))->assertNotFound();
        $this->assertSame('new', $this->inAlfa(fn () => Inquiry::query()->value('status')));
    }

    public function test_logo_upload_accepts_only_raster_images(): void
    {
        $this->post($this->gest('/impostazioni/logo'), ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])
            ->assertSessionHasErrors('logo');
        $this->post($this->gest('/impostazioni/logo'), ['logo' => UploadedFile::fake()->image('logo.png', 400, 120)])->assertSessionHasNoErrors();

        $path = $this->inAlfa(fn () => TenantSetting::current()->logo_path);
        $this->assertStringStartsWith("tenants/{$this->alfa->id}/", $path);
        $this->get($this->site('/logo'))->assertOk();
        $this->get($this->site('/'))->assertSee('/logo?v=', false);

        $this->delete($this->gest('/impostazioni/logo'))->assertSessionHas('status');
        $this->get($this->site('/logo'))->assertNotFound();
    }

    public function test_sitemap_robots_and_legal_pages(): void
    {
        $id = $this->vehicle();
        $this->get($this->site('/sitemap.xml'))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee($this->site("/veicoli/{$id}-fiat-panda-di-prova"), false);
        $this->get($this->site('/robots.txt'))->assertOk()->assertSee('Disallow: /gestionale')->assertSee('Sitemap: '.$this->site('/sitemap.xml'));

        $this->get($this->site('/privacy'))->assertOk()->assertSee('deve essere fornito');
        $this->inAlfa(fn () => TenantSetting::current()->fill(['privacy_text' => 'Testo privacy del titolare.'])->save());
        $this->get($this->site('/privacy'))->assertOk()->assertSee('Testo privacy del titolare.');
        $this->get($this->site('/cookie'))->assertOk();
        $this->get($this->site('/chi-siamo'))->assertOk();
        $this->get($this->site('/contatti'))->assertOk()->assertSee('submission_key', false);
    }
}
