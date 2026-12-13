<?php

use Illuminate\Support\Facades\Schedule;

// Recupero degli eventi di outbox non consegnati (crash tra commit e accodamento, errori temporanei).
Schedule::command('outbox:dispatch')->everyMinute()->withoutOverlapping();
