<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 7: importazione assistita del documento di acquisto.
 * Il file resta privato; i valori estratti sono solo proposte finché l'utente non conferma.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('status', 16)->default('queued'); // queued | processing | needs_review | failed | confirmed | discarded
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('text_source', 12)->nullable(); // pdf_text | ocr | none
            $table->longText('extracted_text')->nullable();
            $table->string('parser', 60)->nullable();
            $table->json('fields')->nullable(); // proposte: chiave => {value, source}
            $table->json('warnings')->nullable();
            $table->string('error', 1000)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedBigInteger('stock_entry_id')->nullable(); // risultato della conferma
            $table->unsignedBigInteger('document_id')->nullable(); // documento d'acquisto creato alla conferma
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'sha256']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
            // FK semplice: una FK composita non può azzerarsi (tenant_id è obbligatorio). Il valore lo scrive solo il servizio.
            $table->foreign('document_id')->references('id')->on('documents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_imports');
    }
};
