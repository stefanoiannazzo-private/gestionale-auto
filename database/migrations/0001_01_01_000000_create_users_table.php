<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tenant: un rivenditore. Creato solo dal superadmin, nessuna registrazione pubblica.
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 63)->unique();
            $table->string('name');
            // pending = creato, non ancora attivo; active; suspended.
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->timestamps();
        });

        // Host registrati per ciascun tenant. Un host appartiene a un solo tenant.
        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('host', 253)->unique();
            // platform_subdomain (sotto PLATFORM_BASE_DOMAIN) oppure custom (dominio del rivenditore).
            $table->string('type', 30);
            $table->boolean('is_primary')->default(false);
            // Solo gli host verificati vengono risolti.
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'is_primary']);
        });

        // Superadmin COMETOWEB: tabella separata dagli utenti dei tenant.
        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        // Utenti dei tenant: appartengono a un solo tenant; email unica nel tenant.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('role', 20); // admin | operator
            $table->string('status', 20)->default('invited'); // invited | active | disabled
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable(); // null finché l'invito non viene accettato
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->unique(['tenant_id', 'email']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('platform_admins');
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
    }
};
