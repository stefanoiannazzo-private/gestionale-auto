<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Permessi aggiuntivi concessi a un utente oltre al ruolo (solo dal catalogo App\Enums\Permission).
        Schema::table('users', function (Blueprint $table) {
            $table->json('permissions')->nullable()->after('role');
            $table->timestamp('disabled_at')->nullable()->after('status');
        });

        // Lo stesso meccanismo di link monouso serve per attivazione e recupero accesso.
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->string('purpose', 20)->default('activation')->after('user_id'); // activation | password_reset
        });

        // Impostazioni essenziali del tenant (1:1). Contatti e testi usati dal sito in Fase 9.
        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->string('display_name')->nullable();
            $table->string('legal_name')->nullable();
            $table->string('vat_number', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->string('address_street')->nullable();
            $table->string('address_city', 120)->nullable();
            $table->string('address_province', 4)->nullable();
            $table->string('address_postal_code', 10)->nullable();
            $table->text('opening_hours')->nullable();
            $table->text('about')->nullable();
            // Regola commerciale §3.7: "in trattativa" visibile sul sito con badge, salvo diversa configurazione.
            $table->boolean('show_negotiating_on_site')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_settings');
        Schema::table('user_invitations', fn (Blueprint $t) => $t->dropColumn('purpose'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['permissions', 'disabled_at']));
    }
};
