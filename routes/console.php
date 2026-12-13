<?php

use Illuminate\Support\Facades\Schedule;

// Recupero degli eventi di outbox non consegnati (crash tra commit e accodamento, errori temporanei).
Schedule::command('outbox:dispatch')->everyMinute()->withoutOverlapping();

// Hosting senza processi sempre attivi (es. hosting condiviso): il cron dello scheduler svuota anche la coda.
// Con un worker dedicato (supervisor) lasciare QUEUE_WORK_VIA_SCHEDULER=false.
if (config('queue.work_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5);
}
