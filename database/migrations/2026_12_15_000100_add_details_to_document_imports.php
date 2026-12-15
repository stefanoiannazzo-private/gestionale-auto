<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dati del documento che non sono campi della scheda (fornitore, numero d'ordine, righe e totale
 * del contratto AUTO1). Solo additiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_imports', function (Blueprint $table) {
            $table->json('details')->nullable()->after('fields');
        });
    }

    public function down(): void
    {
        Schema::table('document_imports', function (Blueprint $table) {
            $table->dropColumn('details');
        });
    }
};
