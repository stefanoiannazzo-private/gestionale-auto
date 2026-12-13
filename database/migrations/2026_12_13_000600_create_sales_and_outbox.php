<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6: pratiche di vendita, rettifiche tracciate, documenti della pratica e outbox.
 * - Al massimo una pratica confermata per ciclo di stock (colonna generata + UNIQUE).
 * - Un documento appartiene esattamente a un ciclo (acquisto) oppure a una pratica (CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('status', 12)->default('draft'); // draft | confirmed | cancelled
            $table->date('sale_date')->nullable();
            $table->unsignedBigInteger('final_price_cents')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1); // concorrenza ottimistica sulle modifiche
            $table->json('snapshot')->nullable(); // dati essenziali di cliente e veicolo alla conferma
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unsignedBigInteger('confirmed_stock_entry_id')->nullable()
                ->storedAs("case when status = 'confirmed' then stock_entry_id end");

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'confirmed_stock_entry_id']); // mai due vendite confermate dello stesso stock
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'customer_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });

        Schema::create('sale_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sale_id');
            $table->string('action', 20); // correction | cancellation
            $table->json('before');
            $table->json('after');
            $table->string('reason', 1000);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tenant_id', 'id']);
            $table->index('sale_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'sale_id'])->references(['tenant_id', 'id'])->on('sales')->restrictOnDelete();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('stock_entry_id')->nullable()->change();
            $table->unsignedBigInteger('sale_id')->nullable()->after('stock_entry_id');
            $table->index(['sale_id']);
            $table->foreign(['tenant_id', 'sale_id'])->references(['tenant_id', 'id'])->on('sales')->restrictOnDelete();
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('type', 60);
            $table->string('aggregate_type', 40);
            $table->unsignedBigInteger('aggregate_id');
            $table->json('payload')->nullable();
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error', 1000)->nullable();
            $table->string('result', 500)->nullable();
            $table->timestamps();

            $table->index(['processed_at', 'available_at']);
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE documents ADD CONSTRAINT documents_single_owner CHECK ((stock_entry_id IS NULL) <> (sale_id IS NULL))');
            DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_confirmed_complete CHECK (status <> 'confirmed' OR (sale_date IS NOT NULL AND final_price_cents IS NOT NULL AND snapshot IS NOT NULL))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE documents DROP CHECK documents_single_owner');
        }
        Schema::dropIfExists('outbox_events');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'sale_id']);
            $table->dropIndex(['sale_id']);
            $table->dropColumn('sale_id');
        });
        Schema::dropIfExists('sale_revisions');
        Schema::dropIfExists('sales');
    }
};
