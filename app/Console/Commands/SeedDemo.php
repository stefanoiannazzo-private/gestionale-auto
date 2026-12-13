<?php

namespace App\Console\Commands;

use App\Enums\CommercialStatus;
use App\Enums\DomainType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\PlatformAdmin;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Costs\CostService;
use App\Services\Outbox\OutboxDispatcher;
use App\Services\Platform\TenantProvisioner;
use App\Services\Publishing\ChannelRegistry;
use App\Services\Publishing\PublicationService;
use App\Services\Sales\SaleService;
use App\Services\Vehicles\DocumentService;
use App\Services\Vehicles\PhotoService;
use App\Services\Vehicles\VehicleService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

/**
 * Dati dimostrativi FITTIZI, solo per ambienti locali/test.
 * Rifiuta l'esecuzione in produzione. La password è scelta da chi esegue il comando.
 */
class SeedDemo extends Command
{
    protected $signature = 'demo:seed {--password= : Password per tutti gli accessi demo (minimo 12 caratteri)}';

    protected $description = 'Crea due tenant fittizi con accessi demo (solo locale)';

    public const TENANTS = [
        ['slug' => 'demo-alfa', 'name' => 'DEMO Alfa Auto (fittizio)', 'sub' => 'alfa'],
        ['slug' => 'demo-beta', 'name' => 'DEMO Beta Moto (fittizio)', 'sub' => 'beta'],
    ];

    public function handle(TenantProvisioner $provisioner, TenantContext $context): int
    {
        if (app()->isProduction() || ! app()->environment(['local', 'testing'])) {
            $this->error('demo:seed è consentito solo con APP_ENV=local o testing.');

            return self::FAILURE;
        }

        $password = (string) $this->option('password');
        if (strlen($password) < 12) {
            $this->error('Indica --password con almeno 12 caratteri (nessuna password predefinita).');

            return self::FAILURE;
        }

        $base = config('platform.base_domain');

        $superadmin = PlatformAdmin::query()->firstOrNew(['email' => 'superadmin@demo.invalid']);
        $superadmin->name = 'Superadmin DEMO';
        $superadmin->password = $password;
        $superadmin->save();

        foreach (self::TENANTS as $t) {
            if (Tenant::query()->where('slug', $t['slug'])->exists()) {
                $this->line("Tenant {$t['slug']} già presente: saltato.");

                continue;
            }

            $result = $provisioner->create([
                'name' => $t['name'],
                'slug' => $t['slug'],
                'host' => "{$t['sub']}.{$base}",
                'domain_type' => DomainType::PlatformSubdomain,
                'admin_name' => "Admin {$t['sub']} DEMO",
                'admin_email' => "admin@{$t['sub']}.demo.invalid",
            ], $superadmin);

            $tenant = $result['tenant'];
            $provisioner->activate($tenant);

            $context->run($tenant, function () use ($result, $password, $t) {
                $admin = $result['admin'];
                $admin->password = $password;
                $admin->status = UserStatus::Active;
                $admin->save();

                $operator = new User(['name' => "Operatore {$t['sub']} DEMO", 'email' => "operatore@{$t['sub']}.demo.invalid"]);
                $operator->role = UserRole::Operator;
                $operator->status = UserStatus::Active;
                $operator->password = $password;
                $operator->save();

                $this->seedRegistry($t['sub']);
                $this->seedVehicles($admin);
                $this->seedCatalog($admin);
                $this->seedSite($t['sub']);
            });

            // Consegna subito gli eventi (pubblicazioni, vendite) senza attendere worker o scheduler.
            app(OutboxDispatcher::class)->dispatch();
            $this->info("Creato {$t['name']} su http://{$t['sub']}.{$base}");
        }

        $this->newLine();
        $this->line('Accessi demo (password scelta con --password):');
        $this->line('  superadmin@demo.invalid  -> http://'.(config('platform.central_hosts')[0] ?? 'admin.localhost').'/admin');
        foreach (self::TENANTS as $t) {
            $this->line("  admin@{$t['sub']}.demo.invalid, operatore@{$t['sub']}.demo.invalid -> http://{$t['sub']}.{$base}/".config('platform.gestionale_path'));
        }

        return self::SUCCESS;
    }

    /** Anagrafiche fittizie, riconoscibili dal suffisso DEMO e da indirizzi/email non reali. */
    private function seedRegistry(string $sub): void
    {
        $people = [
            ['Mario', 'Rossi DEMO', 'Torino', true],
            ['Lucia', 'Verdi DEMO', 'Asti', false],
            ['Paolo', 'Bianchi DEMO', 'Cuneo', true],
        ];
        foreach ($people as $i => [$first, $last, $city, $same]) {
            $c = new Customer(['kind' => 'private', 'first_name' => $first, 'last_name' => $last, 'phone' => '+39 000 000000'.$i,
                'email' => strtolower($first).".{$sub}@demo.invalid", 'domicile_same_as_residence' => $same]);
            $c->save();
            $c->addresses()->save(new CustomerAddress(['type' => 'residence', 'street' => 'Via Esempio '.($i + 1), 'postal_code' => '00000', 'city' => $city, 'province' => 'XX']));
            if (! $same) {
                $c->addresses()->save(new CustomerAddress(['type' => 'domicile', 'street' => 'Corso Fittizio 9', 'postal_code' => '00000', 'city' => 'Alba', 'province' => 'XX']));
            }
        }
        $company = new Customer(['kind' => 'company', 'company_name' => 'Noleggi Esempio DEMO Srl', 'vat_number' => '00743110157', 'contact_name' => 'Giulia Neri DEMO', 'email' => "noleggi.{$sub}@demo.invalid"]);
        $company->save();
        $company->addresses()->save(new CustomerAddress(['type' => 'registered_office', 'street' => 'Via Industria 1', 'postal_code' => '00000', 'city' => 'Torino', 'province' => 'XX']));

        foreach (['Carrozzeria Esempio DEMO', 'Gommista Fittizio DEMO', 'Trasporti Demo DEMO'] as $j => $name) {
            (new Supplier(['company_name' => $name, 'street' => 'Via Officine '.($j + 1), 'postal_code' => '00000', 'city' => 'Torino', 'province' => 'XX', 'phone' => '+39 000 111111'.$j]))->save();
        }
    }

    /** Veicoli fittizi (targhe ZZ…DM, titoli con DEMO) e foto sintetiche generate al volo. */
    private function seedVehicles(User $admin): void
    {
        $service = app(VehicleService::class);
        $photos = app(PhotoService::class);
        $vehicles = [
            ['type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'version' => '1.2 Easy', 'plate' => 'ZZ 001 DM', 'fuel' => 'petrol', 'gearbox' => 'manual',
                'registration_year' => 2019, 'registration_month' => 4, 'displacement_cc' => 1242, 'power_kw' => 51, 'body_type' => 'city_car', 'doors' => 5, 'seats' => 5,
                'color' => 'Bianco', 'emission_class' => 'Euro 6d-TEMP', 'mileage_km' => 48000, 'title' => 'Fiat Panda 1.2 Easy DEMO', 'base_price_cents' => 890000,
                'purchase_price_cents' => 650000, 'purchase_date' => now()->subDays(20)->toDateString(),
                'public_description' => "Veicolo dimostrativo fittizio.\nTagliandi regolari, climatizzatore, radio Bluetooth.", 'features' => ['Climatizzatore', 'Bluetooth', 'Alzacristalli elettrici'], 'photos' => 3, 'ready' => true],
            ['type' => 'car', 'make' => 'Volkswagen', 'model' => 'Golf', 'version' => '2.0 TDI Style', 'plate' => 'ZZ 002 DM', 'fuel' => 'diesel', 'gearbox' => 'automatic',
                'registration_year' => 2021, 'mileage_km' => 62000, 'title' => 'Volkswagen Golf 2.0 TDI DEMO', 'base_price_cents' => 2190000, 'purchase_price_cents' => 1750000,
                'purchase_date' => now()->subDays(5)->toDateString(), 'photos' => 1],
            ['type' => 'motorcycle', 'make' => 'Ducati', 'model' => 'Monster', 'plate' => 'ZZ 03 DM', 'fuel' => 'petrol', 'registration_year' => 2018,
                'displacement_cc' => 821, 'body_type' => 'naked', 'mileage_km' => 15000, 'photos' => 0],
            ['type' => 'car', 'make' => 'Fiat', 'model' => '500', 'version' => '1.0 Hybrid', 'plate' => 'ZZ 004 DM', 'fuel' => 'hybrid_petrol', 'gearbox' => 'manual',
                'registration_year' => 2022, 'mileage_km' => 21000, 'title' => 'Fiat 500 Hybrid DEMO', 'base_price_cents' => 1350000, 'purchase_price_cents' => 1080000,
                'purchase_date' => now()->subDays(40)->toDateString(), 'photos' => 1],
        ];
        $palette = [[176, 58, 46], [40, 80, 140], [60, 60, 60]];
        $entries = [];

        foreach ($vehicles as $i => $data) {
            $entry = $service->save(null, $data, $admin, true)['entry'];
            for ($n = 1; $n <= $data['photos']; $n++) {
                $photos->upload($entry, $this->demoImage($palette[($i + $n) % 3], "FOTO DEMO {$n}"), $admin);
            }
            if ($data['ready'] ?? false) {
                $service->markReady($entry->refresh());
                // Pubblicata sul sito; sul simulatore (solo sviluppo) con un prezzo specifico.
                $publications = app(PublicationService::class);
                $publications->publish($entry, 'site', null, $admin);
                if ($i === 0 && app(ChannelRegistry::class)->simulatorEnabled()) {
                    $publications->publish($entry, 'simulator', 869000, $admin);
                }
            }
            $entries[] = $entry;
        }

        // Lavorazioni e spese fittizie: una consuntiva, una in ritardo, una stima, voltura e trasporto.
        $costs = app(CostService::class);
        $suppliers = Supplier::query()->orderBy('id')->get();
        $work = fn (array $d) => array_replace(['assigned_on' => null, 'expected_release_on' => null, 'completed_on' => null, 'notes' => null,
            'price_cents' => null, 'vat_mode' => 'plus_vat', 'vat_rate_bp' => 2200, 'price_final' => true], $d);
        $costs->saveWorkOrder($entries[0], null, $work(['supplier_id' => $suppliers[1]->id, 'description' => 'Sostituzione pneumatici DEMO', 'status' => 'completed',
            'assigned_on' => now()->subDays(15)->toDateString(), 'expected_release_on' => now()->subDays(12)->toDateString(), 'completed_on' => now()->subDays(12)->toDateString(), 'price_cents' => 32000]), $admin);
        $costs->saveCost($entries[0], null, ['category' => 'transfer', 'supplier_id' => null, 'description' => 'Passaggio di proprietà DEMO', 'incurred_on' => now()->subDays(18)->toDateString(),
            'kind' => 'actual', 'amount_cents' => 45000, 'vat_mode' => 'no_vat', 'vat_rate_bp' => null], $admin);
        $costs->saveCost($entries[0], null, ['category' => 'transport', 'supplier_id' => $suppliers[2]->id, 'description' => null, 'incurred_on' => now()->subDays(19)->toDateString(),
            'kind' => 'actual', 'amount_cents' => 10000, 'vat_mode' => 'plus_vat', 'vat_rate_bp' => 2200], $admin);
        $costs->saveWorkOrder($entries[1], null, $work(['supplier_id' => $suppliers[0]->id, 'description' => 'Riparazione paraurti posteriore DEMO', 'status' => 'in_progress',
            'assigned_on' => now()->subDays(6)->toDateString(), 'expected_release_on' => now()->subDays(2)->toDateString(), 'price_cents' => 50000]), $admin);
        $costs->saveWorkOrder($entries[1], null, $work(['supplier_id' => $suppliers[1]->id, 'description' => 'Tagliando completo DEMO', 'status' => 'to_start',
            'expected_release_on' => now()->addDays(4)->toDateString(), 'price_cents' => 28000, 'price_final' => false]), $admin);
        $costs->saveWorkOrder($entries[2], null, $work(['supplier_id' => $suppliers[0]->id, 'description' => 'Verniciatura serbatoio DEMO', 'status' => 'in_progress',
            'assigned_on' => now()->subDays(1)->toDateString()]), $admin);
        $costs->saveCost($entries[3], null, ['category' => 'transport', 'supplier_id' => $suppliers[2]->id, 'description' => null, 'incurred_on' => now()->subDays(38)->toDateString(),
            'kind' => 'actual', 'amount_cents' => 15000, 'vat_mode' => 'plus_vat', 'vat_rate_bp' => 2200], $admin);

        // Pratiche fittizie: la 500 venduta a Rossi DEMO con contratto finto, una bozza sulla Golf.
        $sales = app(SaleService::class);
        $rossi = Customer::query()->where('last_name', 'Rossi DEMO')->firstOrFail();
        $company = Customer::query()->where('company_name', 'Noleggi Esempio DEMO Srl')->firstOrFail();
        $sold = $sales->saveDraft(null, ['stock_entry_id' => $entries[3]->id, 'customer_id' => $rossi->id, 'sale_date' => now()->subDays(3)->toDateString(),
            'final_price_cents' => 1320000, 'notes' => 'Pratica dimostrativa fittizia.'], $admin);
        app(DocumentService::class)->uploadToSale($sold, $this->demoPdf('CONTRATTO DI VENDITA DEMO - DOCUMENTO FITTIZIO'), 'Contratto di vendita DEMO', $admin);
        $sales->confirm($sold->refresh(), $sold->version, $admin);
        $sales->saveDraft(null, ['stock_entry_id' => $entries[1]->id, 'customer_id' => $company->id, 'sale_date' => null,
            'final_price_cents' => 2100000, 'notes' => 'In attesa della fine lavori.'], $admin);
    }

    /** Altri veicoli fittizi pubblicati sul sito, per vedere home e catalogo con un po' di scelta. */
    private function seedCatalog(User $admin): void
    {
        $service = app(VehicleService::class);
        $photos = app(PhotoService::class);
        $publications = app(PublicationService::class);
        $list = [
            ['car', 'Toyota', 'Yaris', '1.5 Hybrid Active', 'hybrid_petrol', 'automatic', 2020, 52000, 1490000, 'city_car', [30, 110, 90]],
            ['car', 'Renault', 'Clio', '1.0 TCe Zen', 'petrol', 'manual', 2021, 34000, 1290000, 'city_car', [200, 150, 40]],
            ['car', 'Jeep', 'Renegade', '1.6 Mjt Limited', 'diesel', 'manual', 2019, 78000, 1690000, 'suv', [70, 90, 60]],
            ['car', 'BMW', 'Serie 1', '118d Business', 'diesel', 'automatic', 2018, 96000, 1790000, 'hatchback', [30, 30, 40]],
            ['car', 'Volkswagen', 'Polo', '1.0 TSI Comfortline', 'petrol', 'manual', 2022, 18000, 1650000, 'city_car', [90, 120, 170]],
            ['motorcycle', 'Yamaha', 'MT-07', null, 'petrol', 'manual', 2021, 9000, 650000, 'naked', [20, 40, 120]],
            ['motorcycle', 'Honda', 'CB500X', null, 'petrol', 'manual', 2020, 21000, 590000, 'adventure', [150, 30, 30]],
        ];
        foreach ($list as $k => [$type, $make, $model, $version, $fuel, $gearbox, $year, $km, $price, $body, $rgb]) {
            $entry = $service->save(null, [
                'type' => $type, 'make' => $make, 'model' => $model, 'version' => $version, 'fuel' => $fuel, 'gearbox' => $gearbox,
                'registration_year' => $year, 'mileage_km' => $km, 'base_price_cents' => $price, 'body_type' => $body,
                'plate' => sprintf('ZZ %03d DM', 10 + $k), 'title' => trim("{$make} {$model} {$version}").' DEMO',
                'displacement_cc' => $type === 'motorcycle' ? ($model === 'MT-07' ? 689 : 471) : null,
                'public_description' => "Veicolo dimostrativo fittizio, inserito solo per mostrare il sito.\nDati e foto non corrispondono a un mezzo reale.",
                'features' => $type === 'car' ? ['Climatizzatore', 'Bluetooth', 'Sensori di parcheggio'] : ['ABS'],
                'purchase_price_cents' => (int) ($price * 0.8), 'purchase_date' => now()->subDays(30 - $k)->toDateString(),
            ], $admin, true)['entry'];
            for ($n = 1; $n <= 2; $n++) {
                $photos->upload($entry, $this->demoImage($rgb, "FOTO DEMO {$n}"), $admin);
            }
            $service->markReady($entry->refresh());
            $pub = $publications->publish($entry, 'site', null, $admin);
            app(OutboxDispatcher::class)->dispatch();
            // Date di prima pubblicazione scaglionate, per un ordine «ultimi arrivi» realistico.
            $pub->refresh()->forceFill(['first_published_at' => now()->subDays(20 - 2 * $k)])->save();
            if ($k === 2) {
                $service->setCommercialStatus($entry->refresh(), CommercialStatus::Negotiating);
            }
        }
    }

    /** Dati del rivenditore fittizi e riconoscibili per le pagine del sito. */
    private function seedSite(string $sub): void
    {
        TenantSetting::current()->fill([
            'display_name' => 'DEMO '.ucfirst($sub).' Auto (fittizio)',
            'legal_name' => 'Rivenditore Dimostrativo '.ucfirst($sub).' DEMO Srl',
            'tagline' => 'Auto e moto usate selezionate — sito dimostrativo',
            'phone' => '+39 000 0000000',
            'whatsapp' => '+39 000 0000000',
            'email' => "info@{$sub}.demo.invalid",
            'address_street' => 'Via Esempio 1',
            'address_postal_code' => '00000',
            'address_city' => 'Città Demo',
            'address_province' => 'XX',
            'opening_hours' => "Lun–Ven 9:00–12:30 e 15:00–19:00\nSab 9:00–12:30 (orari fittizi)",
            'about' => "Questo è un rivenditore dimostrativo, con dati inventati.\nServe a mostrare come appariranno la presentazione, i contatti e il catalogo quando inseriremo i dati reali.",
        ])->save();
    }

    /** PDF minimale di una pagina con una riga di testo: solo per la demo. */
    private function demoPdf(string $text): UploadedFile
    {
        $stream = 'BT /F1 18 Tf 60 760 Td ('.$text.') Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $o) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        $path = tempnam(sys_get_temp_dir(), 'demo').'.pdf';
        file_put_contents($path, $pdf);

        return new UploadedFile($path, 'contratto-vendita-demo.pdf', 'application/pdf', null, true);
    }

    private function demoImage(array $rgb, string $label): UploadedFile
    {
        $img = imagecreatetruecolor(1200, 800);
        for ($y = 0; $y < 800; $y++) {
            $f = 0.6 + 0.4 * ($y / 800);
            imageline($img, 0, $y, 1199, $y, (int) imagecolorallocate($img, (int) ($rgb[0] * $f), (int) ($rgb[1] * $f), (int) ($rgb[2] * $f)));
        }
        // Scritta grande: testo disegnato in piccolo e ingrandito (nessun font esterno).
        $small = imagecreatetruecolor(120, 20);
        imagefill($small, 0, 0, (int) imagecolorallocate($small, 0, 0, 0));
        imagecolortransparent($small, (int) imagecolorallocate($small, 0, 0, 0));
        imagestring($small, 5, (int) ((120 - strlen($label) * 9) / 2), 2, $label, (int) imagecolorallocate($small, 255, 255, 255));
        imagecopyresized($img, $small, 120, 340, 0, 0, 960, 160, 120, 20);
        imagedestroy($small);
        $path = tempnam(sys_get_temp_dir(), 'demo').'.jpg';
        imagejpeg($img, $path, 85);
        imagedestroy($img);

        return new UploadedFile($path, strtolower(str_replace(' ', '-', $label)).'.jpg', 'image/jpeg', null, true);
    }
}
