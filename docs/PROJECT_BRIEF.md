# Project brief

Gestionale SaaS per rivenditori italiani di veicoli usati (auto e moto), con sito pubblico per ogni rivenditore e pubblicazione multicanale. Sviluppo: COMETOWEB. Primo tenant: **Davide Gallo Garage / CarSolution**.

La specifica completa è `Prompt_Claude_Gestionale_Davide_Gallo.md` (v1.0, 13/12/2026), fornita dal committente e non inclusa nel repository: questo brief ne è la trascrizione operativa. In caso di dubbio prevale la specifica.

## Obiettivo

Un prodotto utilizzabile davvero: backend, database, interfacce, permessi, file privati, processi asincroni, sito pubblico, installazione e verifiche. Non un prototipo grafico.

## Attori

| Attore | Dove lavora | Può | Non può |
|---|---|---|---|
| Superadmin COMETOWEB | host centrale, `/admin` | creare/attivare/sospendere tenant, gestire domini, assegnare il primo admin | entrare nei dati operativi dei tenant (nessuna impersonificazione) |
| Admin tenant | dominio del rivenditore, `/gestionale` | gestire utenti, anagrafiche, veicoli, vendite, costi, pubblicazioni del proprio tenant | creare tenant, concedere privilegi globali |
| Operatore tenant | idem | attività operative secondo permessi; dati economici solo se autorizzato | gestire utenti/tenant |
| Visitatore | sito pubblico del tenant | consultare catalogo, inviare richieste | vedere dati privati |

## Matrice requisiti → task → verifica

Legenda tipo: **O** obbligatorio, **E** estensione dichiarata, **X** dipende da terzi (bloccabile).

| # | Requisito (sezione spec) | Tipo | Task | Verifica |
|---|---|---|---|---|
| R1 | Solo il superadmin crea/attiva tenant; nessuna registrazione pubblica (§2) | O | F1.2, F1.3 | `HostResolutionTest::test_no_public_registration…`, `SuperadminTenantManagementTest` |
| R2 | Tenant risolto da host registrato e verificato; host sconosciuti rifiutati (§2) | O | F1.2 | `HostResolutionTest` |
| R3 | Superadmin da host centrale, non raggiungibile dai domini tenant (§2) | O | F1.2, F1.3 | `HostResolutionTest::test_superadmin_area_is_not_reachable…` |
| R4 | Isolamento query, policy, storage, cache, job (§2, §5) | O | F1.4 | `TenantIsolationTest`, `JobTenantContextTest` |
| R5 | Sospensione amministrativa con politica documentata (§2, §3.8) | O | F1.2, F1.4 | `SuperadminTenantManagementTest::test_suspension…`, D-010 |
| R6 | Primo superadmin creato in modo sicuro, demo solo locale (§F1.5) | O | F1.5 | `CommandsTest` |
| R7 | Admin tenant gestisce utenti; ruoli admin/operatore; niente escalation (§2) | O | F2.2, F2.3 | Fase 2 |
| R8 | Audit azioni sensibili (§5) | O | F1 (piattaforma), F2.4 (tenant) | `tenant.created/suspended` in test |
| R9 | Clienti privati/aziende, domicilio coincidente, note, storico vendite (§3.1) | O | F3.1, F3.3 | Fase 3 |
| R10 | Telefono, email, codice fiscale clienti (§3.1) | E | F3.1 | Fase 3 |
| R11 | Nessun documento cliente fuori dalla pratica (§3.1) | O | F3.3, F6.2 | Fase 3/6, scenario 3 |
| R12 | Veicoli auto/moto, campi richiesti e consigliati, marca→modello (§3.2) | O | F4.1 | Fase 4, scenario 4 |
| R13 | Normalizzazione targa/VIN, duplicati, VIN non obbligatorio (§3.2) | O | F4.5 | Fase 4 |
| R14 | Veicolo ≠ ciclo di stock ≠ pratica (§3.3) | O | F0.4, F4.1, F6.1 | Fase 4/6 |
| R15 | Conferma vendita transazionale, no doppie vendite, outbox (§3.3) | O | F6.3 | scenari 8, 9, 13 |
| R16 | Rettifiche tracciate, niente cancellazioni distruttive (§3.3, §5) | O | F6.4 | Fase 6 |
| R17 | Documenti privati, un solo record per file, download autorizzato (§3.4) | O | F4.4, F6.2 | scenario 3, 12 |
| R18 | Foto: upload multiplo, riordino, copertina, varianti (§3.4) | O | F4.4 | Fase 4 |
| R19 | Fornitori e lavorazioni con date e ritardi, un solo costo (§3.5) | O | F3.2, F5.1, F5.3 | scenario 6 |
| R20 | Costi con/senza IVA, decimali fissi, riepilogo e differenza gestionale lorda (§3.6) | O | F5.2, F5.4, F6.5 | scenario 5 |
| R21 | Categoria costo «Altro» (§3.6) | E | F5.2 | Fase 5 |
| R22 | Motore pubblicazione: stati desiderato/osservato, prezzi base/override, idempotenza (§3.7) | O | F8.x | scenari 7, 9 |
| R23 | Canale sito interno (§3.7) | O | F8.3 | Fase 8 |
| R24 | Subito.it, AutoScout24 IT, Automobile.it (§3.7) | X | F10–F12 | bloccati fino a specifiche/abilitazioni |
| R25 | Sito pubblico: home, catalogo, filtri sticky/drawer, URL, dettaglio, richieste, SEO (§3.8) | O | F9.x | scenario 11, 12 |
| R26 | Identità visiva dal logo originale (§3.8) | O | F9.1 | **manca il logo** |
| R27 | Importazione documento di acquisto con revisione (§4) | O | F7.1–F7.3, F7.5 | scenario 10 |
| R28 | Parser del formato reale del documento di acquisto (§4) | X | F7.4 | **manca il campione** |
| R29 | Dashboard, collaudo, produzione, backup, guide (§F13) | O | F13.x | Fase 13 |

## Fuori perimetro (v1)

Fatturazione SaaS, firma digitale, pagamenti, fatturazione elettronica, contratti, permute/resi complessi, calcoli fiscali sul margine, website builder, DNS automatico, marketplace multi-tenant, scraping dei portali.

## Materiali mancanti (aggiornato al 13/12/2026)

| Materiale | Blocca | Stato |
|---|---|---|
| Logo originale «Davide Gallo Garage / CarSolution» | identità visiva del sito | non ricevuto (si carica da Impostazioni) |
| Campione del documento di acquisto | F7.4 | non ricevuto (atteso) |
| Dominio reale, hosting, accessi | F13.4, F13.6 | non ricevuti |
| Dati del rivenditore (contatti, sede, orari, testi) | F9.5 | non ricevuti |
| Specifiche e abilitazioni portali | F10–F12 | da richiedere (vedi `docs/INTEGRATIONS.md`) |
| Fornitore email (SMTP) | invio automatico inviti/notifiche (F2.2, F9.4) | non scelto; in locale `MAIL_MAILER=log` |
| Provider OCR/AI (facoltativo) | F7.2 adattatore esterno | non scelto, nessun invio esterno |
| Testi privacy/cookie | F9 pagine legali | non ricevuti (si incollano da Impostazioni) |
| Destinazione dei backup fuori dal server | F13.4 | da scegliere (può avere un costo) |
