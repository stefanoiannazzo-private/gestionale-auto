<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modalità assistente: il superadmin entra nel gestionale di un rivenditore con un utente
 * tecnico dedicato (users.is_support), tramite un link monouso valido pochi minuti.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_support')->default(false)->after('status');
        });

        Schema::create('support_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('platform_admin_id')->constrained()->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('target_path', 500)->nullable();
            $table->string('return_url', 500);
            $table->timestamp('expires_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_sessions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_support'));
    }
};
