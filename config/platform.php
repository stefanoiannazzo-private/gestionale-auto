<?php

return [
    /*
     * Host centrali (area superadmin). Qualsiasi altro host deve essere un dominio
     * tenant registrato e verificato, altrimenti la richiesta viene rifiutata (404).
     */
    'central_hosts' => array_values(array_filter(array_map(
        fn (string $host) => strtolower(trim($host)),
        explode(',', (string) env('PLATFORM_CENTRAL_HOSTS', 'admin.localhost'))
    ))),

    /*
     * Dominio base per i sottodomini della piattaforma (es. alfa.<base>).
     */
    'base_domain' => strtolower((string) env('PLATFORM_BASE_DOMAIN', 'localhost')),

    /*
     * Prefisso dell'area riservata sui domini tenant (sito alla radice).
     */
    'gestionale_path' => trim((string) env('PLATFORM_GESTIONALE_PATH', 'gestionale'), '/'),

    'invitation_ttl_hours' => (int) env('PLATFORM_INVITATION_TTL_HOURS', 72),

    /*
     * Politica per i tenant sospesi (documentata in docs/DECISIONS.md, D-010):
     * - gestionale: sessioni esistenti invalidate, nuovi accessi rifiutati;
     * - sito pubblico: pagina 503 "temporaneamente non disponibile", noindex, nessun dato veicolo;
     * - job in coda: rimandati (release) finché il tenant resta sospeso, salvo job marcati
     *   come eseguibili in sospensione (es. ritiro annunci, fasi successive).
     */
    'suspended_job_release_seconds' => 3600,
];
