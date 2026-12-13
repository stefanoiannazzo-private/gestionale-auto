<?php

namespace App\Console\Commands;

use App\Enums\DomainType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\PlatformAdmin;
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
}
