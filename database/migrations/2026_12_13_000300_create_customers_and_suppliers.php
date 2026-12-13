<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('kind', 10); // private | company
            // Privato
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            // Azienda
            $table->string('company_name')->nullable();
            $table->string('contact_name')->nullable(); // referente, se disponibile
            $table->string('vat_number', 20)->nullable(); // stringa: zeri iniziali e prefissi esteri
            // Estensioni operative facoltative
            $table->string('tax_code', 16)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('domicile_same_as_residence')->default(true);
            $table->text('notes')->nullable(); // note interne, mai pubbliche
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']); // destinazione delle FK composite
            $table->index(['tenant_id', 'archived_at']);
            $table->index(['tenant_id', 'last_name', 'first_name']);
            $table->index(['tenant_id', 'company_name']);
            $table->index(['tenant_id', 'vat_number']);
            $table->index(['tenant_id', 'tax_code']);
            $table->index(['tenant_id', 'email']);
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('type', 20); // residence | domicile | registered_office
            $table->string('street');
            $table->string('postal_code', 10)->nullable();
            $table->string('city', 120);
            $table->string('province', 4)->nullable();
            $table->string('country', 2)->default('IT');
            $table->timestamps();

            $table->unique(['customer_id', 'type']);
            $table->unique(['tenant_id', 'id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            // FK composita: l'indirizzo e il cliente devono appartenere allo stesso tenant.
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('company_name');
            $table->string('street')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('province', 4)->nullable();
            $table->string('country', 2)->default('IT');
            $table->string('vat_number', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'archived_at']);
            $table->index(['tenant_id', 'company_name']);
            $table->index(['tenant_id', 'vat_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customers');
    }
};
