<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Costi aziendali per il bilancio (affitto, carburante, utenze…): una tantum o periodici
 * (mensili o annuali, dal/al). Importi per singola occorrenza già calcolati e salvati.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->string('category', 20);
            $table->string('kind', 10); // one_off | recurring
            $table->string('frequency', 10)->nullable(); // monthly | annual (solo periodici)
            $table->date('incurred_on')->nullable(); // una tantum
            $table->date('starts_on')->nullable(); // periodici
            $table->date('ends_on')->nullable(); // periodici, vuoto = senza scadenza
            $table->unsignedBigInteger('amount_cents'); // importo come inserito
            $table->string('vat_mode', 12); // add | included | exempt
            $table->unsignedSmallInteger('vat_rate')->nullable(); // percentuale intera
            $table->unsignedBigInteger('net_cents');
            $table->unsignedBigInteger('vat_cents');
            $table->unsignedBigInteger('total_cents');
            $table->unsignedTinyInteger('deductible_percent');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_costs');
    }
};
