<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 8: una pubblicazione per ciclo di stock e canale.
 * Stato desiderato (deciso dall'utente o dagli eventi) separato dallo stato osservato (esito
 * dell'ultima sincronizzazione). `version` cresce a ogni cambio: un job con versione vecchia non invia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id');
            $table->string('channel', 40);
            $table->string('desired_state', 12)->default('unpublished'); // published | unpublished
            $table->string('state', 20)->default('pending_publish'); // pending_publish | published | pending_removal | removed | error
            $table->unsignedBigInteger('price_override_cents')->nullable(); // null = eredita il prezzo base
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('synced_version')->nullable();
            $table->string('external_id', 120)->nullable();
            $table->string('external_url', 500)->nullable();
            $table->timestamp('first_published_at')->nullable(); // mai riscritta: ordina «ultime pubblicazioni»
            $table->timestamp('published_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 1000)->nullable();
            $table->unsignedSmallInteger('failures')->default(0); // errori consecutivi
            $table->string('withdrawn_reason', 255)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'stock_entry_id', 'channel']);
            $table->index(['tenant_id', 'channel', 'state']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
        });

        Schema::create('publication_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('publication_id');
            $table->unsignedInteger('version');
            $table->string('action', 12); // publish | update | unpublish
            $table->string('outcome', 12); // success | failure | skipped
            $table->string('message', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tenant_id', 'id']);
            $table->index('publication_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'publication_id'])->references(['tenant_id', 'id'])->on('publications')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_attempts');
        Schema::dropIfExists('publications');
    }
};
