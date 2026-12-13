<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5: lavorazioni e voci di costo del ciclo di stock. Una lavorazione genera al massimo
 * una voce di costo (UNIQUE su work_order_id); le voci «lavorazione» esistono solo collegate
 * a una lavorazione (CHECK), così nessun lavoro viene contato due volte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id');
            $table->unsignedBigInteger('supplier_id');
            $table->string('description', 500);
            $table->string('status', 12)->default('to_start'); // to_start | in_progress | completed | cancelled
            $table->date('assigned_on')->nullable(); // data di affidamento
            $table->date('expected_release_on')->nullable(); // data presunta di rilascio del veicolo
            $table->date('completed_on')->nullable(); // data effettiva di completamento
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status', 'expected_release_on']);
            $table->index(['tenant_id', 'supplier_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
        });

        Schema::create('cost_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id');
            $table->string('category', 12); // work | transfer | transport | other
            $table->unsignedBigInteger('work_order_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('description', 500)->nullable();
            $table->date('incurred_on')->nullable();
            $table->string('kind', 10)->default('actual'); // estimate | actual
            $table->string('vat_mode', 10); // plus_vat | no_vat
            $table->unsignedSmallInteger('vat_rate_bp')->nullable(); // aliquota in centesimi di punto: 2200 = 22%
            $table->unsignedBigInteger('amount_entered_cents');
            $table->unsignedBigInteger('net_cents');
            $table->unsignedBigInteger('vat_cents');
            $table->unsignedBigInteger('total_cents');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique('work_order_id'); // una lavorazione = una sola voce di costo
            $table->index(['stock_entry_id', 'category']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'work_order_id'])->references(['tenant_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE cost_entries ADD CONSTRAINT cost_entries_work_link CHECK ((category = 'work') = (work_order_id IS NOT NULL))");
            DB::statement("ALTER TABLE cost_entries ADD CONSTRAINT cost_entries_vat_mode CHECK ((vat_mode = 'plus_vat' AND vat_rate_bp IS NOT NULL) OR (vat_mode = 'no_vat' AND vat_rate_bp IS NULL AND vat_cents = 0))");
            DB::statement('ALTER TABLE cost_entries ADD CONSTRAINT cost_entries_total CHECK (total_cents = net_cents + vat_cents)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_entries');
        Schema::dropIfExists('work_orders');
    }
};
