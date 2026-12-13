# Istruzioni per agenti

Prima di lavorare leggi `docs/SESSION_HANDOFF.md`, poi `docs/ARCHITECTURE.md`, `docs/DECISIONS.md` e `docs/TASKS.md`. La specifica funzionale completa è fornita dal committente (`Prompt_Claude_Gestionale_Davide_Gallo.md`) e prevale su questi documenti.

Regole del progetto:
- Lavora una fase alla volta, aggiornando `docs/TASKS.md` e `docs/SESSION_HANDOFF.md` a fine fase.
- Ogni dato di tenant: modello con `App\Support\Tenancy\BelongsToTenant`, `tenant_id` + `UNIQUE(tenant_id, id)`, FK composite, test di isolamento.
- Job di tenant: trait `TenantAware` con `captureTenant()` nel costruttore. File: `TenantStorage`. Cache: `TenantCache`.
- Denaro in centesimi interi; mai float.
- Risposte pubbliche con liste esplicite di campi.
- Nessuna integrazione esterna dichiarata `done` senza verifica sul canale reale; nessun annuncio, email a clienti o deploy reale senza autorizzazione.
- Test su MySQL: `php artisan test`. Frontend: `npm run typecheck && npm run build`. Stile PHP: `./vendor/bin/pint`.
- Lingua dell'interfaccia e della documentazione: italiano.
