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
use App\Services\Platform\TenantProvisioner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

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
}
