<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contratto di vendita (proposta d'acquisto) e stato d'uso del veicolo.
 * - sales: voci economiche del contratto (accessori, voltura, consulenza esente IVA, permuta, caparra);
 * - customers: luogo e data di nascita (richiesti dal contratto);
 * - tenant_settings: IBAN in intestazione;
 * - condition_reports: stato d'uso compilato nella scheda del veicolo (uno per ciclo di stock);
 * - contracts: contratto generato da una pratica (uno per pratica), con PDF generato e copia firmata.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('accessories_description')->nullable()->after('final_price_cents');
            $table->unsignedBigInteger('accessories_cents')->nullable()->after('accessories_description');
            $table->unsignedBigInteger('transfer_fee_cents')->nullable()->after('accessories_cents');
            $table->unsignedBigInteger('consulting_cents')->nullable()->after('transfer_fee_cents');
            $table->string('trade_in_description')->nullable()->after('consulting_cents');
            $table->unsignedBigInteger('trade_in_value_cents')->nullable()->after('trade_in_description');
            $table->unsignedBigInteger('deposit_cents')->nullable()->after('trade_in_value_cents');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('birth_place', 120)->nullable()->after('tax_code');
            $table->date('birth_date')->nullable()->after('birth_place');
        });

        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->string('iban', 34)->nullable();
        });

        Schema::create('condition_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id');
            $table->string('revision_due', 7)->nullable(); // MM/AAAA
            $table->string('bodywork', 500)->nullable();
            $table->string('glass', 500)->nullable();
            $table->string('tyres', 500)->nullable();
            $table->string('interior', 500)->nullable();
            $table->char('engine_grade', 1)->nullable();
            $table->char('gearbox_grade', 1)->nullable();
            $table->char('differential_grade', 1)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique('stock_entry_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('total_cents');
            $table->unsignedBigInteger('listing_total_cents'); // prezzo di vendita + consulenza
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('signed_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('generated_at');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique('sale_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'sale_id'])->references(['tenant_id', 'id'])->on('sales')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('condition_reports');
        Schema::table('tenant_settings', fn (Blueprint $t) => $t->dropColumn('iban'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['birth_place', 'birth_date']));
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn([
            'accessories_description', 'accessories_cents', 'transfer_fee_cents', 'consulting_cents',
            'trade_in_description', 'trade_in_value_cents', 'deposit_cents',
        ]));
    }
};
