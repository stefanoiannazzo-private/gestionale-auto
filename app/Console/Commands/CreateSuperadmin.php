<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Unico modo per creare un superadmin: da riga di comando sul server.
 * Nessuna password predefinita; con --generate la password viene mostrata una sola volta.
 */
class CreateSuperadmin extends Command
{
    protected $signature = 'platform:create-superadmin
        {email : Email del superadmin}
        {--name= : Nome visualizzato}
        {--generate : Genera una password casuale e la mostra una sola volta}';

    protected $description = 'Crea un superadmin della piattaforma (COMETOWEB)';

    public function handle(AuditLogger $audit): int
    {
        $email = strtolower((string) $this->argument('email'));
        $name = (string) ($this->option('name') ?: Str::before($email, '@'));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('Email non valida.');

            return self::FAILURE;
        }

        if (PlatformAdmin::query()->where('email', $email)->exists()) {
            $this->error('Esiste già un superadmin con questa email.');

            return self::FAILURE;
        }

        if ($this->option('generate')) {
            $password = Str::password(24);
        } else {
            $password = (string) $this->secret('Password (minimo 14 caratteri)');
            $confirm = (string) $this->secret('Ripeti la password');
            if ($password !== $confirm) {
                $this->error('Le password non coincidono.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(['password' => $password], [
            'password' => ['required', Password::min(14)->letters()->mixedCase()->numbers()],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }

        $admin = new PlatformAdmin(['name' => $name, 'email' => $email, 'password' => $password]);
        $admin->save();
        $audit->log('platform.superadmin_created', $admin, ['email' => $email]);

        $this->info("Superadmin creato: {$email}");
        if ($this->option('generate')) {
            $this->warn('Password generata (mostrata solo ora, conservala in un gestore di password):');
            $this->line($password);
        }

        return self::SUCCESS;
    }
}
