# Ripresa sessione

Ultimo aggiornamento: 13/12/2026, fine Fase 3 (in attesa del via del committente sulle schermate).

## Stato reale
- Fase 0 completata: `PROJECT_BRIEF.md`, `ARCHITECTURE.md`, `DECISIONS.md`, `TASKS.md`, `INTEGRATIONS.md`.
- Fase 1 completata e verificata: 42 test PHPUnit su MySQL 8 passano; `tsc` e `npm run build` senza errori; Pint applicato. Avvio locale verificato con `php artisan serve` (host centrale, tenant, host sconosciuto → 404) e screenshot delle pagine di accesso.
- Fase 2 completata: gestione utenti (invito, modifica, disattivazione/riattivazione, link di accesso), recupero password in autonomia, cambio password, permessi con gate, registro attività, impostazioni del rivenditore, layout con menu laterale e drawer mobile, pagine di errore e messaggi di validazione in italiano. 62 test passano.
- Fase 3 completata: clienti privati/aziende con residenza, domicilio separato o coincidente, sede; fornitori; ricerca e filtri; archiviazione e ripristino (nessuna cancellazione); avviso possibili doppioni senza fusione automatica; controllo P.IVA italiana; schede con storico vendite/lavorazioni vuoto fino alle Fasi 5-6. 77 test passano.
- Schermate desktop/mobile verificate con Chrome headless (anche superadmin dopo il login).
- Non verificato: invio email reale (nessun SMTP configurato); verificato solo con `Mail::fake`.

## Come riprendere
1. Leggere la specifica completa e i file in `docs/`.
2. `composer install && npm install`, configurare `.env` (vedi README), `php artisan migrate`, `php artisan test`.
3. Prossimo task utile: **F4.1** (veicoli), dopo il via del committente sulle schermate della Fase 3.

## Punti di attenzione
- Ogni nuova tabella di tenant: `tenant_id`, `UNIQUE(tenant_id, id)`, FK composite, modello con `BelongsToTenant`, test di isolamento.
- Ogni nuovo job di tenant: `TenantAware` + `captureTenant()` nel costruttore.
- Mai `Cache::` o `Storage::` diretti per dati di tenant: usare `TenantCache` e `TenantStorage`.
- Decisione aperta da chiedere prima della Fase 8: annunci esterni alla sospensione del tenant (D-010).

## Materiali mancanti
Logo originale, campione documento di acquisto, dominio/hosting, dati del rivenditore, specifiche portali, SMTP, testi privacy/cookie. Dettaglio in `PROJECT_BRIEF.md`.
