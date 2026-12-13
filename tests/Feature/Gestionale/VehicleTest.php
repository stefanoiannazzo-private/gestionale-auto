<?php

namespace Tests\Feature\Gestionale;

use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\StockEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Accettazione Fase 4 (veicoli): inserimento manuale auto e moto, dati recuperati
 * correttamente, salvataggio incompleto senza pubblicazione, doppioni, stati, isolamento.
 */
class VehicleTest extends TestCase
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

    private function url(string $path = '', ?Tenant $tenant = null): string
    {
        return $this->tenantUrl($tenant ?? $this->alfa, '/gestionale/veicoli'.$path);
    }

    private function inAlfa(\Closure $fn): mixed
    {
        return app(TenantContext::class)->run($this->alfa, $fn);
    }

    /** @return array<string, mixed> */
    private function complete(array $over = []): array
    {
        return array_replace([
            'type' => 'car',
            'make' => 'Fiat',
            'model' => 'Panda',
            'version' => '1.2 Easy',
            'plate' => 'ab 123 cd',
            'vin' => 'zfa31200000123456',
            'fuel' => 'petrol',
            'gearbox' => 'manual',
            'registration_year' => 2019,
            'registration_month' => 4,
            'displacement_cc' => 1242,
            'power_kw' => 51,
            'body_type' => 'city_car',
            'doors' => 5,
            'seats' => 5,
            'color' => 'Bianco',
            'emission_class' => 'Euro 6',
            'features' => "Climatizzatore\nBluetooth\n\nClimatizzatore",
            'mileage_km' => 48000,
            'title' => 'Fiat Panda 1.2 Easy',
            'base_price' => '8.900',
            'public_description' => 'Ottime condizioni.',
            'purchase_date' => '2026-11-20',
            'purchase_price' => '6.500,50',
        ], $over);
    }

    private function create(array $data): StockEntry
    {
        $this->post($this->url(), $data)->assertSessionHasNoErrors()->assertRedirect();

        return $this->inAlfa(fn () => StockEntry::query()->with('vehicle.make', 'vehicle.model')->latest('id')->firstOrFail());
    }

    private function reload(StockEntry $entry): StockEntry
    {
        return $this->inAlfa(fn () => StockEntry::query()->with('vehicle.make', 'vehicle.model')->findOrFail($entry->id));
    }

    /** File reale su disco: il tipo viene rilevato dal contenuto, come in produzione. */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function jpeg(int $w = 800, int $h = 600): UploadedFile
    {
        return UploadedFile::fake()->image('foto.jpg', $w, $h);
    }

    public function test_incomplete_vehicle_can_be_saved_as_draft_and_is_never_ready_automatically(): void
    {
        $entry = $this->create(['type' => 'car', 'make' => 'Fiat']);

        $this->assertSame(EditorialStatus::Draft, $entry->editorial_status);
        $this->assertSame(CommercialStatus::ForSale, $entry->commercial_status);
        $this->assertNull($entry->vehicle->vin);

        $this->post($this->url("/{$entry->id}/pronta"))->assertSessionHas('error');
        $this->assertSame(EditorialStatus::Draft, $this->reload($entry)->editorial_status);
    }

    public function test_make_is_required_and_values_are_validated(): void
    {
        $this->post($this->url(), ['type' => 'car'])->assertSessionHasErrors('make');
        $this->post($this->url(), $this->complete(['body_type' => 'naked']))->assertSessionHasErrors('body_type'); // categoria moto su un'auto
        $this->post($this->url(), $this->complete(['base_price' => '12,5,0']))->assertSessionHasErrors('base_price');
        $this->post($this->url(), $this->complete(['purchase_date' => now()->addDay()->toDateString()]))->assertSessionHasErrors('purchase_date');
    }

    public function test_complete_car_is_stored_and_read_back_correctly(): void
    {
        $entry = $this->create($this->complete());
        $v = $entry->vehicle;

        $this->assertSame('Fiat', $v->make->name);
        $this->assertSame('Panda', $v->model->name);
        $this->assertSame($v->make_id, $v->model->make_id);
        // Valore inserito conservato (maiuscolo), forma normalizzata per ricerca e unicità.
        $this->assertSame('AB 123 CD', $v->plate);
        $this->assertSame('AB123CD', $v->plate_normalized);
        $this->assertSame('ZFA31200000123456', $v->vin_normalized);
        $this->assertSame(['Climatizzatore', 'Bluetooth'], $v->features);
        // Prezzo d'acquisto registrato così com'è: nessuna IVA aggiunta.
        $this->assertSame(650050, $entry->purchase_price_cents);
        $this->assertSame(890000, $entry->base_price_cents);

        $this->get($this->url("/{$entry->id}/modifica"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('vehicle.plate', 'AB 123 CD')
            ->where('vehicle.purchase_price', '6500,50')
            ->where('vehicle.base_price', '8900,00')
            ->where('vehicle.features', "Climatizzatore\nBluetooth")
            ->where('vehicle.model', 'Panda'));
    }

    public function test_motorcycle_drops_car_only_fields_and_accepts_moto_category(): void
    {
        $entry = $this->create($this->complete(['type' => 'motorcycle', 'make' => 'Ducati', 'model' => 'Monster', 'body_type' => 'naked', 'vin' => null, 'plate' => 'AB12345']));

        $this->assertNull($entry->vehicle->doors);
        $this->assertNull($entry->vehicle->seats);
        $this->assertSame('Naked', $entry->vehicle->bodyLabel());
        // La stessa marca può esistere distinta per auto e moto.
        $this->create($this->complete(['make' => 'Ducati', 'vin' => null, 'plate' => null]));
        $this->assertSame(2, $this->inAlfa(fn () => VehicleMake::query()->where('name', 'Ducati')->count()));
    }

    public function test_make_and_model_are_reused_case_insensitively(): void
    {
        $this->create($this->complete());
        $this->create($this->complete(['make' => '  fiat ', 'model' => 'PANDA', 'vin' => null, 'plate' => null]));

        $this->assertSame(1, $this->inAlfa(fn () => VehicleMake::query()->where('category', 'car')->count()));
        $this->assertSame(1, $this->inAlfa(fn () => DB::table('vehicle_models')->count()));
    }

    public function test_model_must_belong_to_the_vehicle_make_at_database_level(): void
    {
        $entry = $this->create($this->complete());
        $other = $this->create($this->complete(['make' => 'Opel', 'model' => 'Corsa', 'vin' => null, 'plate' => null]));

        $this->expectException(QueryException::class);
        DB::table('vehicles')->where('id', $entry->vehicle_id)->update(['model_id' => $other->vehicle->model_id]);
    }

    public function test_same_vin_is_blocked_in_tenant_but_allowed_in_another_tenant(): void
    {
        $first = $this->create($this->complete());

        $this->post($this->url(), $this->complete(['vin' => 'ZFA 3120 0000 1234 56', 'plate' => null]))
            ->assertSessionHasErrors(['vin', 'vin_conflict' => (string) $first->id]);

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->post($this->url('', $beta), $this->complete())->assertSessionHasNoErrors();
    }

    public function test_same_plate_warns_and_requires_explicit_confirmation(): void
    {
        $this->create($this->complete());

        $this->post($this->url(), $this->complete(['vin' => null, 'plate' => 'AB-123-CD']))->assertSessionHasErrors('duplicates');
        $this->post($this->url(), $this->complete(['vin' => null, 'plate' => 'AB-123-CD', 'confirm_duplicates' => true]))->assertSessionHasNoErrors();

        $this->assertSame(2, $this->inAlfa(fn () => Vehicle::query()->where('plate_normalized', 'AB123CD')->count()));
    }

    public function test_editing_own_vehicle_does_not_trigger_duplicates(): void
    {
        $entry = $this->create($this->complete());
        $this->put($this->url("/{$entry->id}"), $this->complete(['color' => 'Rosso']))->assertSessionHasNoErrors();
        $this->assertSame('Rosso', $this->reload($entry)->vehicle->color);
    }

    public function test_ready_requires_publishing_requirements_and_losing_one_returns_to_draft(): void
    {
        $entry = $this->create($this->complete());
        // Senza foto non è pronta.
        $this->post($this->url("/{$entry->id}/pronta"))->assertSessionHas('error');

        $this->post($this->url("/{$entry->id}/foto"), ['photo' => $this->jpeg()])->assertRedirect();
        $this->post($this->url("/{$entry->id}/pronta"))->assertSessionHas('status');
        $this->assertSame(EditorialStatus::Ready, $this->reload($entry)->editorial_status);

        // Togliere il prezzo riporta la scheda in bozza, con avviso.
        $this->put($this->url("/{$entry->id}"), $this->complete(['base_price' => '']))->assertSessionHas('error');
        $this->assertSame(EditorialStatus::Draft, $this->reload($entry)->editorial_status);
    }

    public function test_commercial_status_cannot_be_set_to_sold_from_the_vehicle(): void
    {
        $entry = $this->create($this->complete());

        $this->post($this->url("/{$entry->id}/stato"), ['status' => 'negotiating'])->assertSessionHas('status');
        $this->assertSame(CommercialStatus::Negotiating, $this->reload($entry)->commercial_status);

        $this->post($this->url("/{$entry->id}/stato"), ['status' => 'sold'])->assertSessionHasErrors('status');
        $this->assertSame(CommercialStatus::Negotiating, $this->reload($entry)->commercial_status);
    }

    public function test_archive_hides_from_list_and_restore_returns_to_draft(): void
    {
        $entry = $this->create($this->complete());
        $this->post($this->url("/{$entry->id}/archivia"));

        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->has('vehicles.data', 0));
        $this->get($this->url().'?scheda=archived')->assertInertia(fn (AssertableInertia $p) => $p->has('vehicles.data', 1));

        $this->post($this->url("/{$entry->id}/ripristina"));
        $this->assertSame(EditorialStatus::Draft, $this->reload($entry)->editorial_status);
    }

    public function test_search_by_plate_vin_make_model_and_filters(): void
    {
        $this->create($this->complete());
        $this->create($this->complete(['type' => 'motorcycle', 'make' => 'Ducati', 'model' => 'Monster', 'body_type' => 'naked', 'vin' => 'ZDM1234', 'plate' => 'XY 98765', 'title' => null]));

        $count = fn (string $query) => $this->get($this->url().$query)->assertOk()->viewData('page')['props']['vehicles']['total'];

        $this->assertSame(1, $count('?q=ab123'));
        $this->assertSame(1, $count('?q=ab-123-cd'));
        $this->assertSame(1, $count('?q=zdm12'));
        $this->assertSame(1, $count('?q=Ducati+Monster'));
        $this->assertSame(1, $count('?q=panda'));
        $this->assertSame(1, $count('?tipo=motorcycle'));
        $this->assertSame(2, $count('?stato=for_sale'));
        $this->assertSame(0, $count('?q=100%25'));
    }

    public function test_only_one_open_stock_cycle_per_vehicle_and_repurchase_after_sale(): void
    {
        $entry = $this->create($this->complete());

        $this->post($this->url("/{$entry->id}/nuovo-ingresso"))->assertSessionHas('error');

        // Il vincolo di database impedisce due cicli aperti anche fuori dall'interfaccia.
        $this->inAlfa(function () use ($entry) {
            $this->expectException(QueryException::class);
            DB::table('stock_entries')->insert(['tenant_id' => $this->alfa->id, 'vehicle_id' => $entry->vehicle_id, 'commercial_status' => 'for_sale', 'editorial_status' => 'draft']);
        });
    }

    public function test_repurchase_opens_a_new_cycle_without_touching_the_previous_one(): void
    {
        $entry = $this->create($this->complete());
        DB::table('stock_entries')->where('id', $entry->id)->update(['commercial_status' => 'sold']); // la Fase 6 lo farà con la pratica

        $this->post($this->url("/{$entry->id}/nuovo-ingresso"))->assertRedirect();
        $cycles = $this->inAlfa(fn () => StockEntry::query()->where('vehicle_id', $entry->vehicle_id)->orderBy('id')->get());

        $this->assertCount(2, $cycles);
        $this->assertSame(650050, $cycles[0]->purchase_price_cents);
        $this->assertNull($cycles[1]->purchase_price_cents);
        $this->assertSame(CommercialStatus::ForSale, $cycles[1]->commercial_status);
    }

    public function test_operator_without_economics_cannot_see_or_set_purchase_data(): void
    {
        $entry = $this->create($this->complete());
        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator);

        $this->get($this->url("/{$entry->id}"))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('vehicle.purchase_price', null)
            ->where('documents', null)
            ->where('canEconomics', false));
        $this->get($this->url("/{$entry->id}/modifica"))->assertInertia(fn (AssertableInertia $p) => $p->where('vehicle.purchase_price', null));

        // Un valore inviato comunque viene ignorato.
        $this->put($this->url("/{$entry->id}"), $this->complete(['purchase_price' => '1,00']))->assertSessionHasNoErrors();
        $this->assertSame(650050, $this->reload($entry)->purchase_price_cents);

        $this->post($this->url("/{$entry->id}/documenti"), ['files' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertForbidden();

        // Con il permesso aggiuntivo concesso, li vede.
        DB::table('users')->where('id', $operator->id)->update(['permissions' => json_encode(['economics.view'])]);
        $this->loginTenantUser($this->inAlfa(fn () => User::query()->findOrFail($operator->id)));
        $this->get($this->url("/{$entry->id}"))->assertInertia(fn (AssertableInertia $p) => $p->where('vehicle.purchase_price', '€ 6.500,50'));
    }

    public function test_photos_upload_with_variants_cover_reorder_and_delete(): void
    {
        $entry = $this->create($this->complete());

        foreach (range(1, 3) as $i) {
            $this->post($this->url("/{$entry->id}/foto"), ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertCreated();
        }
        $photos = $this->inAlfa(fn () => $entry->photos()->get());
        $this->assertCount(3, $photos);
        $this->assertTrue($photos[0]->is_cover);
        $this->assertEqualsCanonicalizing(['thumb', 'medium', 'large'], array_keys($photos[0]->variants));
        foreach ($photos[0]->variants as $file) {
            Storage::disk('private')->assertExists($photos[0]->directory.'/'.$file);
        }
        $this->assertStringStartsWith("tenants/{$this->alfa->id}/photos/", $photos[0]->directory);

        // Variante servita solo tramite controller autorizzato.
        $this->get($this->url("/{$entry->id}/foto/{$photos[0]->id}/thumb"))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($this->url("/{$entry->id}/foto/{$photos[0]->id}/original"))->assertNotFound();

        // Copertina unica.
        $this->post($this->url("/{$entry->id}/foto/{$photos[2]->id}/copertina"));
        $this->assertSame([$photos[2]->id], $this->inAlfa(fn () => $entry->photos()->where('is_cover', true)->pluck('id')->all()));

        // Riordino: deve contenere esattamente le foto del ciclo.
        $this->put($this->url("/{$entry->id}/foto/ordine"), ['order' => [$photos[2]->id, $photos[0]->id, $photos[1]->id]])->assertSessionHas('status');
        $this->assertSame([$photos[2]->id, $photos[0]->id, $photos[1]->id], $this->inAlfa(fn () => $entry->photos()->pluck('id')->all()));
        $this->put($this->url("/{$entry->id}/foto/ordine"), ['order' => [$photos[2]->id, $photos[0]->id]])->assertSessionHas('error');

        // Eliminando la copertina, la prima foto rimasta diventa copertina e i file spariscono.
        $this->delete($this->url("/{$entry->id}/foto/{$photos[2]->id}"));
        Storage::disk('private')->assertMissing($photos[2]->directory.'/thumb.webp');
        $this->assertSame($photos[0]->id, $this->inAlfa(fn () => $entry->photos()->where('is_cover', true)->value('id')));
    }

    public function test_photo_validation_rejects_disguised_and_too_small_files(): void
    {
        $entry = $this->create($this->complete());

        $fake = $this->realFile('foto.jpg', '<?php echo "x";');
        $this->post($this->url("/{$entry->id}/foto"), ['photo' => $fake])->assertSessionHasErrors('photo');

        $this->post($this->url("/{$entry->id}/foto"), ['photo' => $this->jpeg(300, 200)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'troppo piccola'));
        $this->assertSame(0, $this->inAlfa(fn () => $entry->photos()->count()));
    }

    public function test_purchase_documents_are_private_and_downloaded_through_authorized_route(): void
    {
        $entry = $this->create($this->complete());

        $pdf = $this->realFile('contratto.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->post($this->url("/{$entry->id}/documenti"), ['files' => [$pdf], 'description' => 'Contratto'])->assertSessionHasNoErrors();

        $doc = $this->inAlfa(fn () => Document::query()->firstOrFail());
        $this->assertSame('application/pdf', $doc->mime);
        $this->assertStringStartsWith("tenants/{$this->alfa->id}/documents/", $doc->path);
        Storage::disk('private')->assertExists($doc->path);

        $this->get($this->url("/{$entry->id}/documenti/{$doc->id}"))->assertOk()->assertDownload('contratto.pdf');

        // Un PHP rinominato .pdf viene rifiutato sul contenuto reale.
        $php = $this->realFile('falso.pdf', '<?php phpinfo();');
        $this->post($this->url("/{$entry->id}/documenti"), ['files' => [$php]])->assertSessionHasErrors('files.0');
    }

    public function test_other_tenant_vehicles_photos_and_documents_are_unreachable(): void
    {
        $entry = $this->create($this->complete());
        $this->post($this->url("/{$entry->id}/foto"), ['photo' => $this->jpeg()]);
        $photo = $this->inAlfa(fn () => $entry->photos()->firstOrFail());
        $other = $this->create($this->complete(['vin' => null, 'plate' => null]));

        // Foto di un altro ciclo dello stesso tenant: binding annidato → 404.
        $this->get($this->url("/{$other->id}/foto/{$photo->id}/thumb"))->assertNotFound();

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->get($this->url("/{$entry->id}", $beta))->assertNotFound();
        $this->get($this->url("/{$entry->id}/foto/{$photo->id}/thumb", $beta))->assertNotFound();
        $this->put($this->url("/{$entry->id}", $beta), $this->complete())->assertNotFound();
    }

    public function test_composite_foreign_keys_prevent_cross_tenant_references(): void
    {
        $entry = $this->create($this->complete());
        $beta = $this->makeTenant('beta');

        $this->expectException(QueryException::class);
        DB::table('stock_entries')->insert(['tenant_id' => $beta->id, 'vehicle_id' => $entry->vehicle_id, 'commercial_status' => 'sold', 'editorial_status' => 'draft']);
    }

    public function test_audit_records_field_names_but_never_prices(): void
    {
        $entry = $this->create($this->complete());
        $this->put($this->url("/{$entry->id}"), $this->complete(['purchase_price' => '7.000']));

        $log = DB::table('audit_logs')->where('action', 'vehicle.updated')->first();
        $this->assertStringContainsString('purchase_price_cents', $log->metadata);
        $this->assertStringNotContainsString('700000', $log->metadata);
    }
}
