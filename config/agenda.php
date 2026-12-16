<?php

return [
    // Fuso degli orari dell'agenda: gli appuntamenti si salvano come data e ora locali.
    'timezone' => env('AGENDA_TIMEZONE', 'Europe/Rome'),

    // Limiti delle impostazioni modificabili dal rivenditore.
    'slot_minutes' => [15, 20, 30, 45, 60, 90, 120],
    'max_days_ahead' => 90,
    'max_notice_hours' => 168,
];
