# Ripresa sessione

Ultimo aggiornamento: 13/12/2026, fine Fase 5 (in attesa del via del committente sulle schermate).

## Stato reale
- Fase 0 completata: `PROJECT_BRIEF.md`, `ARCHITECTURE.md`, `DECISIONS.md`, `TASKS.md`, `INTEGRATIONS.md`.
- Fase 1 completata e verificata: 42 test PHPUnit su MySQL 8 passano; `tsc` e `npm run build` senza errori; Pint applicato. Avvio locale verificato con `php artisan serve` (host centrale, tenant, host sconosciuto → 404) e screenshot delle pagine di accesso.
- Fase 2 completata: gestione utenti (invito, modifica, disattivazione/riattivazione, link di accesso), recupero password in autonomia, cambio password, permessi con gate, registro attività, impostazioni del rivenditore, layout con menu laterale e drawer mobile, pagine di errore e messaggi di validazione in italiano. 62 test passano.
- Fase 3 completata: clienti privati/aziende con residenza, domicilio separato o coincidente, sede; fornitori; ricerca e filtri; archiviazione e ripristino (nessuna cancellazione); avviso possibili doppioni senza fusione automatica; controllo P.IVA italiana; schede con storico vendite/lavorazioni vuoto fino alle Fasi 5-6. 77 test passano.
- Fase 4 completata: veicoli auto/moto con ciclo di stock, catalogo marche/modelli del tenant, elenco con ricerca (titolo, targa, telaio, marca/modello) e filtri, scheda a sezioni (Costi, Vendita, Canali dichiarate come fasi future), galleria con varianti WebP, copertina, riordino ed eliminazione, documenti privati d'acquisto con download autorizzato, telaio doppio bloccante e targa doppia con avviso, requisiti di pubblicabilità separati dal salvataggio. Prezzo e documenti d'acquisto richiedono `economics.view`. 99 test passano.
- Fase 5 completata: lavorazioni con fornitore, stati e date (ritardi evidenziati, data di rilascio mancante segnalata), spese di voltura/trasporto/altro, costo + IVA o senza IVA con arrotondamento per voce, stime separate dai consuntivi, riepilogo economico con differenza gestionale lorda (attiva dalla Fase 6), elenco generale «Lavorazioni» e storico nel fornitore. 110 test passano.
- Schermate desktop/mobile verificate con Chrome headless (anche superadmin dopo il login).
- Non verificato: invio email reale (nessun SMTP configurato); verificato solo con `Mail::fake`.

## Come riprendere
1. Leggere la specifica completa e i file in `docs/`.
2. `composer install && npm install`, configurare `.env` (vedi README), `php artisan migrate`, `php artisan test`.
3. Prossimo task utile: **F6.1** (pratiche di vendita), dopo il via del committente sulle schermate della Fase 5.

## Punti di attenzione
- Lo stato commerciale «venduta» non è impostabile dalla scheda: la Fase 6 lo imposta confermando la pratica (e il vincolo `open_vehicle_id` consente poi un nuovo ciclo).
- Le foto vengono elaborate in modo sincrono (GD) una per richiesta; in produzione verificare `upload_max_filesize`/`post_max_size` ≥ limiti di `config/vehicles.php`.
- Ogni nuova tabella di tenant: `tenant_id`, `UNIQUE(tenant_id, id)`, FK composite, modello con `BelongsToTenant`, test di isolamento.
- Ogni nuovo job di tenant: `TenantAware` + `captureTenant()` nel costruttore.
- Mai `Cache::` o `Storage::` diretti per dati di tenant: usare `TenantCache` e `TenantStorage`.
- Decisione aperta da chiedere prima della Fase 8: annunci esterni alla sospensione del tenant (D-010).

## Materiali mancanti
Logo originale, campione documento di acquisto, dominio/hosting, dati del rivenditore, specifiche portali, SMTP, testi privacy/cookie. Dettaglio in `PROJECT_BRIEF.md`.
