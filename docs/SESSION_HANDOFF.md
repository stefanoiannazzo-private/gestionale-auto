# Ripresa sessione

Ultimo aggiornamento: 13/12/2026, fine Fasi 0 e 1.

## Stato reale
- Fase 0 completata: `PROJECT_BRIEF.md`, `ARCHITECTURE.md`, `DECISIONS.md`, `TASKS.md`, `INTEGRATIONS.md`.
- Fase 1 completata e verificata: 42 test PHPUnit su MySQL 8 passano; `tsc` e `npm run build` senza errori; Pint applicato. Avvio locale verificato con `php artisan serve` (host centrale, tenant, host sconosciuto → 404) e screenshot delle pagine di accesso.
- Non verificato visivamente: le pagine superadmin dopo il login (coperte da test Inertia sulle props, non da screenshot).

## Come riprendere
1. Leggere la specifica completa e i file in `docs/`.
2. `composer install && npm install`, configurare `.env` (vedi README), `php artisan migrate`, `php artisan test`.
3. Prossimo task utile: **F2.1 / F2.2** (layout gestionale con navigazione, gestione utenti del tenant con inviti riusando `InvitationService`).

## Punti di attenzione
- Ogni nuova tabella di tenant: `tenant_id`, `UNIQUE(tenant_id, id)`, FK composite, modello con `BelongsToTenant`, test di isolamento.
- Ogni nuovo job di tenant: `TenantAware` + `captureTenant()` nel costruttore.
- Mai `Cache::` o `Storage::` diretti per dati di tenant: usare `TenantCache` e `TenantStorage`.
- Decisione aperta da chiedere prima della Fase 8: annunci esterni alla sospensione del tenant (D-010).

## Materiali mancanti
Logo originale, campione documento di acquisto, dominio/hosting, dati del rivenditore, specifiche portali, SMTP, testi privacy/cookie. Dettaglio in `PROJECT_BRIEF.md`.
