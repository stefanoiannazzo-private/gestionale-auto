<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda appuntamenti: fasce orarie settimanali, giorni di chiusura e appuntamenti richiesti
 * dal sito (o inseriti dal gestionale). Orari sempre nell'ora locale del rivenditore (Europe/Rome).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->boolean('appointments_enabled')->default(true)->after('cookie_text');
            $table->unsignedSmallInteger('appointment_slot_minutes')->default(30)->after('appointments_enabled');
            $table->unsignedSmallInteger('appointment_min_notice_hours')->default(12)->after('appointment_slot_minutes');
            $table->unsignedSmallInteger('appointment_days_ahead')->default(30)->after('appointment_min_notice_hours');
        });

        Schema::create('availability_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedTinyInteger('weekday'); // 1 = lunedì … 7 = domenica (ISO)
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'weekday']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });

        Schema::create('availability_closures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('note', 120)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'ends_on']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('stock_entry_id')->nullable();
            $table->string('vehicle_title')->nullable(); // titolo al momento della richiesta
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('name', 120);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->string('source', 8)->default('site'); // site | manual
            $table->string('status', 12)->default('requested'); // requested | confirmed | declined | cancelled
            $table->uuid('submission_key')->nullable();
            $table->timestamp('privacy_acknowledged_at')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('notification_status', 12)->default('pending'); // avviso al rivenditore
            $table->string('notification_error', 500)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->string('customer_mail_status', 12)->nullable(); // email al cliente: pending | sent | failed | skipped
            $table->string('customer_mail_error', 500)->nullable();
            $table->timestamp('customer_notified_at')->nullable();
            $table->text('decision_message')->nullable(); // messaggio al cliente con rifiuto o annullamento
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'submission_key']);
            $table->index(['tenant_id', 'date', 'status']);
            $table->index(['tenant_id', 'status']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'stock_entry_id'])->references(['tenant_id', 'id'])->on('stock_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('availability_closures');
        Schema::dropIfExists('availability_rules');
        Schema::table('tenant_settings', fn (Blueprint $t) => $t->dropColumn(['appointments_enabled', 'appointment_slot_minutes', 'appointment_min_notice_hours', 'appointment_days_ahead']));
    }
};
