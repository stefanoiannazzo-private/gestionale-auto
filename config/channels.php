<?php

/*
 * Canali di pubblicazione (Fase 8). Il sito è interno e sempre disponibile.
 * I portali restano «non configurati» finché non arrivano specifica tecnica e abilitazione
 * (docs/INTEGRATIONS.md): nessun invio, nessun esito simulato in produzione.
 */
return [
    // Simulatore di portale: considerato solo con APP_ENV local o testing, mai in produzione.
    'simulator' => (bool) env('CHANNEL_SIMULATOR', false),

    'portals' => [
        'subito' => ['name' => 'Subito.it', 'note' => 'In attesa del percorso di integrazione (gestionale autorizzato o intermediario).'],
        'autoscout24_it' => ['name' => 'AutoScout24 Italia', 'note' => 'In attesa di specifica tecnica e abilitazione per il mercato italiano.'],
        'automobile_it' => ['name' => 'Automobile.it', 'note' => 'In attesa di conferma del percorso tecnico.'],
    ],

    // Nuovi tentativi dopo un errore: attese crescenti, poi si ferma e chiede un intervento.
    'retry_minutes' => [1, 5, 15, 60, 180],
];
