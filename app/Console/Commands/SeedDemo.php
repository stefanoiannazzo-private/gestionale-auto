<?php

namespace App\Console\Commands;

use App\Enums\DomainType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\PlatformAdmin;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Costs\CostService;
use App\Services\Platform\TenantProvisioner;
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
            });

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
