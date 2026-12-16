<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Importa documento diviso in contratti auto e fatture fornitori, ciascuno con il suo layout;
 * righe delle fatture registrate come spese «Ricambi» sul veicolo della targa; lista prodotti
 * per fornitore, compilata a mano o dalle fatture confermate. Solo additiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_imports', function (Blueprint $table) {
            $table->string('kind', 20)->default('vehicle_contract')->after('status'); // vehicle_contract | supplier_invoice
            $table->string('layout', 40)->nullable()->after('kind'); // layout scelto prima del caricamento (es. auto1, fibe_ricambi)
            $table->index(['tenant_id', 'kind', 'status']);
        });

        Schema::create('supplier_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('supplier_id');
            $table->string('code', 60)->nullable(); // codice articolo del fornitore
            $table->string('description', 255);
            $table->string('match_key', 120); // codice normalizzato, o descrizione se manca: evita doppioni
            $table->string('unit', 10)->nullable();
            $table->unsignedBigInteger('last_price_cents')->nullable(); // ultimo prezzo unitario netto (senza IVA)
            $table->unsignedSmallInteger('last_vat_rate_bp')->nullable();
            $table->date('last_purchased_on')->nullable();
            $table->unsignedInteger('times_purchased')->default(0);
            $table->string('source', 10)->default('manual'); // manual | invoice
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'supplier_id', 'match_key']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
        });

        Schema::table('cost_entries', function (Blueprint $table) {
            // Fattura da cui nasce la spesa: serve a riconoscere una fattura già registrata.
            $table->unsignedBigInteger('document_import_id')->nullable()->after('supplier_id');
            $table->index(['tenant_id', 'document_import_id']);
            $table->foreign(['tenant_id', 'document_import_id'])->references(['tenant_id', 'id'])->on('document_imports')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cost_entries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'document_import_id']);
            $table->dropIndex(['tenant_id', 'document_import_id']);
            $table->dropColumn('document_import_id');
        });
        Schema::dropIfExists('supplier_products');
        Schema::table('document_imports', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'kind', 'status']);
            $table->dropColumn(['kind', 'layout']);
        });
    }
};
