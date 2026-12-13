<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 9: contenuti del sito nelle impostazioni (logo, testi privacy/cookie forniti dal titolare,
 * frase di presentazione) e richieste di informazioni dal sito, salvate prima di ogni notifica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('about');
            $table->string('tagline', 255)->nullable()->after('logo_path');
            $table->longText('privacy_text')->nullable()->after('tagline');
            $table->longText('cookie_text')->nullable()->after('privacy_text');
        });

        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id')->nullable(); // null = richiesta generica dalla pagina Contatti
            $table->string('vehicle_title')->nullable(); // titolo al momento della richiesta
            $table->string('name', 120);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('message');
            $table->uuid('submission_key'); // generata nel form: un nuovo invio dello stesso form non duplica
            $table->timestamp('privacy_acknowledged_at');
            $table->string('ip_hash', 64)->nullable(); // hash con chiave dell'IP: limiti anti-abuso senza conservare l'IP
            $table->string('status', 12)->default('new'); // new | handled
            $table->string('notification_status', 12)->default('pending'); // pending | sent | failed | skipped
            $table->string('notification_error', 500)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'submission_key']);
            $table->index(['tenant_id', 'status']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
        Schema::table('tenant_settings', fn (Blueprint $t) => $t->dropColumn(['logo_path', 'tagline', 'privacy_text', 'cookie_text']));
    }
};
