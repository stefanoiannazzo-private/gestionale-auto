# Ripresa sessione

Ultimo aggiornamento: 13/12/2026, Fase 13 completata per tutto ciò che non richiede hosting e dominio.

## Stato reale
- Fase 0 completata: `PROJECT_BRIEF.md`, `ARCHITECTURE.md`, `DECISIONS.md`, `TASKS.md`, `INTEGRATIONS.md`.
- Fase 1 completata e verificata: 42 test PHPUnit su MySQL 8 passano; `tsc` e `npm run build` senza errori; Pint applicato. Avvio locale verificato con `php artisan serve` (host centrale, tenant, host sconosciuto → 404) e screenshot delle pagine di accesso.
- Fase 2 completata: gestione utenti (invito, modifica, disattivazione/riattivazione, link di accesso), recupero password in autonomia, cambio password, permessi con gate, registro attività, impostazioni del rivenditore, layout con menu laterale e drawer mobile, pagine di errore e messaggi di validazione in italiano. 62 test passano.
- Fase 3 completata: clienti privati/aziende con residenza, domicilio separato o coincidente, sede; fornitori; ricerca e filtri; archiviazione e ripristino (nessuna cancellazione); avviso possibili doppioni senza fusione automatica; controllo P.IVA italiana; schede con storico vendite/lavorazioni vuoto fino alle Fasi 5-6. 77 test passano.
- Fase 4 completata: veicoli auto/moto con ciclo di stock, catalogo marche/modelli del tenant, elenco con ricerca (titolo, targa, telaio, marca/modello) e filtri, scheda a sezioni (Costi, Vendita, Canali dichiarate come fasi future), galleria con varianti WebP, copertina, riordino ed eliminazione, documenti privati d'acquisto con download autorizzato, telaio doppio bloccante e targa doppia con avviso, requisiti di pubblicabilità separati dal salvataggio. Prezzo e documenti d'acquisto richiedono `economics.view`. 99 test passano.
- Fase 5 completata: lavorazioni con fornitore, stati e date (ritardi evidenziati, data di rilascio mancante segnalata), spese di voltura/trasporto/altro, costo + IVA o senza IVA con arrotondamento per voce, stime separate dai consuntivi, riepilogo economico con differenza gestionale lorda (attiva dalla Fase 6), elenco generale «Lavorazioni» e storico nel fornitore. 110 test passano.
- Fase 6 completata: pratiche di vendita in bozza con allegati multipli privati, conferma transazionale (lock, vincolo unico, snapshot, veicolo → venduto), rettifiche e annullamenti motivati con storico (permesso `sales.correct`), outbox con dispatcher idempotente e retry, storico vendite e allegati condivisi tra scheda cliente e scheda veicolo, differenza gestionale lorda attiva. 125 test passano.
- Fase 7 completata tranne F7.4: importazione del documento di acquisto con caricamento multiplo privato, lettura in coda (testo PDF in locale, OCR configurabile spento), riconoscimento generico di telaio/targa/km/immatricolazione, revisione con anteprima e confronto con la scheda esistente, conferma esplicita (nuovo veicolo, nuovo ingresso, aggiornamento solo dei campi scelti), gestione di scansioni, PDF danneggiati, file doppi e OCR non disponibile. 140 test passano.
- Fase 8 completata: pubblicazioni per ciclo e canale con prezzo base ereditato o specifico, stato desiderato/osservato e versioni, sincronizzazione via outbox con nuovi tentativi e diagnostica, canale sito interno con data di prima pubblicazione e invalidazione cache, ritiro automatico alla vendita, all'archiviazione o al ritorno in bozza, protezione dai job obsoleti, portali «non configurati», simulatore solo in sviluppo. Sezione «Pubblicazioni» e scheda veicolo › Canali. 152 test passano.
- Fase 9 completata: sito pubblico per tenant (home, catalogo con filtri fissi su desktop e pannello su mobile, scheda con galleria e richiesta, Chi siamo, Contatti, Privacy, Cookie), 410 per veicoli non più disponibili, sitemap e robots per tenant, richieste salvate prima della notifica con antispam, pagina «Richieste dal sito» e logo/testi legali nelle impostazioni. 164 test passano.
- Fasi 10–12 (portali) bloccate: mancano specifiche e accessi. F13.1 completata: bacheca con indicatori di stock, attività da fare, richieste, lavorazioni in ritardo, problemi di sincronizzazione, veicoli fermi da più tempo e dati economici solo con permesso. 168 test passano.
- F13.2–F13.5: scenari di collaudo §7 tutti coperti da test (checklist in `TASKS.md`), configurazione di produzione in `deploy/` (worker, cron, nginx, `.env` d'esempio, rilascio e rollback, backup e prova di ripristino verificati in locale), guide `MESSA_ONLINE.md` e `GUIDA_UTENTE.md`. 174 test passano.
- Pratica di vendita: veicolo e cliente si scelgono con una ricerca a tendina (`Components/SearchPicker.tsx`); se mancano si creano al volo in un pannello laterale (`Components/QuickCreate.tsx`, `SidePanel.tsx`) che usa gli stessi `store` di clienti e veicoli in JSON (`expectsJson`, risposta `{value, label}`). Il veicolo al volo chiede solo la marca e nasce in bozza.
- Schermate desktop/mobile verificate con Chrome headless (anche superadmin dopo il login).
- Pratiche annullate: dall'elenco Pratiche un amministratore (`sales.correct`) le cancella definitivamente con il cestino e una finestra di conferma (`Components/ConfirmDialog.tsx`, `SaleService::deleteCancelled`). Vanno via pratica, rettifiche, contratto e allegati (righe e file, i file dopo il commit); il veicolo non cambia stato. Resta la voce `sale.deleted` nel registro del rivenditore con cliente, veicolo, targa, prezzo, motivo dell'annullamento e nomi degli allegati.
- Tasto «Torna indietro» (`Components/BackButton.tsx`) in cima a ogni scheda e modulo (percorso con almeno due livelli, es. `/veicoli/12`, `/fornitori/3/modifica`, `/admin/tenants/1`), sia nel gestionale sia nella console superadmin. Torna alla pagina da cui si è arrivati (percorso salvato in `sessionStorage`), saltando i moduli già salvati e conservando i filtri dell'elenco; senza percorso va alla pagina madre (`/sezione/id` o `/sezione`).
- Superadmin › Statistiche (`/admin/statistiche`): statistiche di mercato aggregate (PlatformStatsService riusa ReportService per tenant). Periodo condiviso in `App\Support\ReportPeriod`.
- Non verificato: invio email reale (nessun SMTP configurato); verificato solo con `Mail::fake`.

## Come riprendere
1. Leggere la specifica completa e i file in `docs/`.
2. `composer install && npm install`, configurare `.env` (vedi README), `php artisan migrate`, `php artisan test`.
3. Prossimo task utile: **messa online su davidegallogarage.it** (Aruba), solo con autorizzazione e accessi del committente: il piano è Aruba Hosting Easy Linux (FTP, niente SSH): seguire `docs/PUBBLICAZIONE_ARUBA.md` (D-045). Online dal 14/12/2026 (www.davidegallogarage.it, superadmin su /admin, D-046). Rilasci: Actions › deploy-aruba; errori: Actions › diagnosi-aruba. Manca la casella email (MAIL_PASSWORD). F10–F12 restano bloccate. **F7.4** resta bloccato finché non arriva il campione reale del documento di acquisto: quando arriva, scrivere un parser dedicato in `app/Services/Imports/Parsers/`, metterlo in testa a `config/imports.php` e creare fixture anonimizzate.

## Punti di attenzione
- Lo stato commerciale «venduta» si imposta solo confermando una pratica; annullando la vendita torna «in vendita».
- In produzione servono `queue:work` e lo scheduler (`outbox:dispatch` ogni minuto).
- Le chiavi di `config/outbox.php` contengono il punto: leggerle con `config('outbox.handlers')[$type]`, non con la notazione puntata.
- Le foto vengono elaborate in modo sincrono (GD) una per richiesta; in produzione verificare `upload_max_filesize`/`post_max_size` ≥ limiti di `config/vehicles.php`.
- Ogni nuova tabella di tenant: `tenant_id`, `UNIQUE(tenant_id, id)`, FK composite, modello con `BelongsToTenant`, test di isolamento.
- Ogni nuovo job di tenant: `TenantAware` + `captureTenant()` nel costruttore.
- Mai `Cache::` o `Storage::` diretti per dati di tenant: usare `TenantCache` e `TenantStorage`.
- In produzione, per leggere le scansioni: installare `tesseract` (lingua `ita`) e `poppler-utils`, poi `IMPORT_OCR_DRIVER=tesseract`.
- D-010 decisa: alla sospensione del tenant gli annunci sui portali vengono ritirati (`PublicationService::withdrawForSuspension`); alla riattivazione vanno ripubblicati a mano.
- Le email di avviso delle richieste partono in coda: in locale `MAIL_MAILER=log`, serve `queue:work`.
- In locale `CHANNEL_SIMULATOR=true` mostra il portale simulato; un titolo con «ERRORE-SIM» fa fallire il simulatore per provare la diagnostica.

## Materiali mancanti
Logo originale, campione documento di acquisto, dominio/hosting, dati del rivenditore, specifiche portali, SMTP, testi privacy/cookie. Dettaglio in `PROJECT_BRIEF.md`.
