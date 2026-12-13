<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4: catalogo marche/modelli del tenant, veicolo fisico, ciclo di stock (acquisto),
 * foto e documenti privati d'acquisto. Importi in centesimi interi (D-007).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_makes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('category', 12); // car | motorcycle
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['tenant_id', 'category', 'name']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('make_id');
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['make_id', 'name']);
            $table->unique(['make_id', 'id']); // destinazione della FK (make_id, model_id) dei veicoli
            $table->unique(['tenant_id', 'id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'make_id'])->references(['tenant_id', 'id'])->on('vehicle_makes')->restrictOnDelete();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('type', 12); // car | motorcycle
            $table->unsignedBigInteger('make_id');
            $table->unsignedBigInteger('model_id')->nullable();
            $table->string('version', 120)->nullable(); // versione / allestimento
            // Identificativi: valore come inserito + forma normalizzata per ricerca e unicità.
            $table->string('plate', 20)->nullable();
            $table->string('plate_normalized', 20)->nullable();
            $table->string('vin', 40)->nullable();
            $table->string('vin_normalized', 40)->nullable(); // non vincolato a 17 caratteri (veicoli storici)
            // Caratteristiche
            $table->string('color', 60)->nullable();
            $table->string('fuel', 20)->nullable();
            $table->unsignedInteger('displacement_cc')->nullable();
            $table->unsignedSmallInteger('registration_year')->nullable();
            $table->unsignedTinyInteger('registration_month')->nullable();
            $table->string('gearbox', 20)->nullable();
            $table->unsignedSmallInteger('power_kw')->nullable();
            $table->string('body_type', 30)->nullable(); // carrozzeria (auto) o categoria (moto)
            $table->unsignedTinyInteger('doors')->nullable();
            $table->unsignedTinyInteger('seats')->nullable();
            $table->string('emission_class', 12)->nullable();
            $table->json('features')->nullable(); // optional e dotazioni
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'vin_normalized']); // più NULL ammessi: telaio non ancora noto
            $table->index(['tenant_id', 'plate_normalized']); // non unica: la targa non è un'identità immutabile
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'make_id'])->references(['tenant_id', 'id'])->on('vehicle_makes')->restrictOnDelete();
            // Il modello deve appartenere alla marca del veicolo.
            $table->foreign(['make_id', 'model_id'])->references(['make_id', 'id'])->on('vehicle_models')->restrictOnDelete();
        });

        Schema::create('stock_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vehicle_id');
            // Acquisto (dato economico: visibile solo con economics.view)
            $table->date('purchase_date')->nullable();
            $table->unsignedBigInteger('purchase_price_cents')->nullable(); // importo pagato, nessuna IVA aggiunta
            $table->unsignedInteger('mileage_km')->nullable(); // km all'ingresso
            // Stati separati: commerciale (venduta solo via pratica, Fase 6) ed editoriale.
            $table->string('commercial_status', 12)->default('for_sale'); // for_sale | negotiating | sold
            $table->string('editorial_status', 12)->default('draft'); // draft | ready | archived
            // Pubblicazione
            $table->string('title', 160)->nullable();
            $table->text('public_description')->nullable();
            $table->unsignedBigInteger('base_price_cents')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Al massimo un ciclo non venduto per veicolo: l'eventuale riacquisto apre un nuovo ciclo.
            $table->unsignedBigInteger('open_vehicle_id')->nullable()
                ->storedAs("case when commercial_status <> 'sold' then vehicle_id end");

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'open_vehicle_id']);
            $table->index(['tenant_id', 'commercial_status']);
            $table->index(['tenant_id', 'editorial_status']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'vehicle_id'])->references(['tenant_id', 'id'])->on('vehicles')->restrictOnDelete();
        });

        Schema::create('stock_photos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_cover')->default(false);
            $table->string('directory'); // cartella privata del tenant con originale e varianti
            $table->string('original_name')->nullable();
            $table->string('mime', 60);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('sha256', 64);
            $table->json('variants');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Una sola copertina per ciclo di stock.
            $table->unsignedBigInteger('cover_stock_entry_id')->nullable()
                ->storedAs('case when is_cover then stock_entry_id end');

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'cover_stock_entry_id']);
            $table->index(['stock_entry_id', 'position']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // Appartenenza esplicita. Fase 4: documento d'acquisto del ciclo di stock.
            // La Fase 6 aggiunge sale_id con vincolo "esattamente uno dei due".
            $table->unsignedBigInteger('stock_entry_id');
            $table->string('category', 20); // purchase
            $table->string('description')->nullable();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['stock_entry_id', 'category']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('stock_photos');
        Schema::dropIfExists('stock_entries');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('vehicle_models');
        Schema::dropIfExists('vehicle_makes');
    }
};
