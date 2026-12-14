# Architettura

Stato: progetto tecnico della Fase 0; le parti marcate **[F1 ✓]** sono implementate e testate, le altre sono il disegno di riferimento per le fasi successive.

## 1. Stack

| Livello | Scelta | Versione verificata il 13/12/2026 |
|---|---|---|
| Backend | Laravel (monolite modulare) | 13.46, PHP 8.3 |
| Database | MySQL (InnoDB, utf8mb4) | 8.0.46 in sviluppo/test |
| Gestionale e superadmin | React + TypeScript con Inertia | React 19.3, Inertia 3 (adapter Laravel 3.8), TypeScript 7 |
| Stili | Tailwind CSS | 4.3 |
| Build | Vite | 8.4 |
| Sito pubblico | Blade con rendering server (SEO) | Fase 9 |
| Code, cache, sessioni | driver `database` (nessun Redis obbligatorio) | — |
| File | disco `private` locale (`storage/app/private`), mai servito dal web server | — |

Motivazioni in `DECISIONS.md` (D-001, D-002).

## 2. Moduli e confini

```
app/
  Support/Tenancy/      contesto tenant, scope, storage e cache confinati, trait per job      [F1 ✓]
  Services/Platform/    provisioning tenant, domini, inviti                                   [F1 ✓]
  Services/Audit/       audit eventi                                                          [F1 ✓]
  Http/Middleware/      risoluzione host, area centrale/tenant, utente del tenant, noindex   [F1 ✓]
  Http/Controllers/Admin       area superadmin                                                [F1 ✓]
  Http/Controllers/Gestionale  area riservata del tenant                                      [F1 ✓ accesso/attivazione]
  Http/Controllers/Site        sito pubblico                                                  [segnaposto, F9]
  Domain/ (dalla Fase 3)
    Customers/ Suppliers/ Vehicles/ Stock/ Costs/ Sales/ Documents/ Media/ Publishing/ Imports/ Leads/
resources/js/           pagine Inertia (Admin/*, Gestionale/*), layout, componenti
resources/views/site/   sito pubblico Blade
```

Regola: controller sottili; la logica di dominio sta in servizi applicativi usati sia dal gestionale sia dal sito, con risorse pubbliche a **lista esplicita di campi** (mai il JSON del modello interno).

## 3. Tenancy [F1 ✓]

**Modello:** database condiviso con colonna `tenant_id` su ogni tabella di tenant (stesso principio di RicettaQuadra, che usa `company_id`). Motivi in D-003.

**Contesto (`TenantContext`):** istanza *scoped* (azzerata a ogni richiesta e a ogni job). Viene impostata solo da:
- `ResolveTenantFromHost` (HTTP, dall'host);
- `WithTenantContext` (job, dal `tenantId` catturato alla creazione);
- `TenantContext::run($tenant, fn)` (servizi di piattaforma e comandi), che ripristina sempre il contesto precedente.

**Fail-closed:** i modelli con `BelongsToTenant` applicano `TenantScope`; senza contesto la query solleva `MissingTenantContextException`. In creazione `tenant_id` viene dal contesto e un valore diverso solleva `CrossTenantViolationException`; `tenant_id` non è modificabile. `tenant_id`, ruolo e stato non sono mass-assignable; in sviluppo i modelli sono *strict*.

**Riferimenti tra entità (dalla Fase 3):** ogni tabella di tenant avrà `UNIQUE (tenant_id, id)` e le chiavi esterne verso altre entità del tenant saranno **composite** `(tenant_id, x_id) → x(tenant_id, id)`. Così il database stesso impedisce che una pratica, una lavorazione o un documento puntino a dati di un altro tenant, anche passando ID validi. In più le regole di validazione verificano l'esistenza nel tenant corrente. UUID non sostituisce l'autorizzazione.

**Storage:** `TenantStorage` confina i percorsi in `tenants/{id}/…` sul disco `private`, rifiuta `..`, percorsi assoluti, byte nulli; `owns()` verifica che un percorso memorizzato appartenga al tenant corrente. Download solo tramite controller autorizzati (Fase 4/6).

**Cache:** `TenantCache` prefissa ogni chiave con `t{id}:`. La cache pubblica del sito (Fase 9) userà la stessa regola e conterrà solo payload a campi espliciti, indipendenti dal ruolo.

**Job:** trait `TenantAware` (cattura il tenant alla creazione, fallisce se assente) + middleware `WithTenantContext` (azzera, imposta, esegue, azzera). Ulteriore azzeramento sugli eventi `JobProcessing/JobProcessed/JobExceptionOccurred`. Verificato con un worker reale che esegue in sequenza job di due tenant e un job senza tenant (`JobTenantContextTest`); un test di mutazione ha confermato che il test fallisce se il contesto non viene azzerato.

**Ricerche, esportazioni, OCR, connettori (fasi successive):** stessi strumenti; ogni job di import/OCR/pubblicazione usa `TenantAware`; le credenziali dei canali stanno in tabelle di tenant cifrate (`encrypted` cast) e non compaiono in log/risposte.

## 4. Domini e aree [F1 ✓]

| Host | Area | Percorsi |
|---|---|---|
| uno degli host in `PLATFORM_CENTRAL_HOSTS` | centrale | `/admin/*` (superadmin); `/` → `/admin/tenants` |
| host in `tenant_domains` verificato, tenant non *pending* | tenant | `/` sito pubblico, `/gestionale/*` area riservata |
| qualsiasi altro | — | 404 |

- Il tenant non viene mai letto da parametri, header personalizzati (`X-Tenant-Id`, `X-Forwarded-Host` non fidati) o input del browser: solo dall'`Host` confrontato con la tabella. In produzione configurare i *trusted proxies* in modo che `Host` sia quello originale.
- Tipi di dominio: `platform_subdomain` (sotto `PLATFORM_BASE_DOMAIN`, verificato alla creazione perché il DNS è della piattaforma) e `custom` (verificato manualmente dal superadmin dopo controllo DNS/HTTPS, D-005). Nessun DNS automatico.
- `/admin` sui domini tenant risponde 404 anche con una sessione superadmin; `/gestionale` sull'host centrale risponde 404. I middleware d'area hanno priorità sull'autenticazione.
- Cookie di sessione *host-only* (`SESSION_DOMAIN` vuoto): una sessione di un host non viene inviata agli altri. Non impostare `SESSION_DOMAIN` a un dominio padre.
- Per il primo cliente: dominio del rivenditore come `custom`, sito alla radice e gestionale in `/gestionale`.

## 5. Autenticazione e ruoli [F1 ✓ base]

- Guard `platform` → tabella `platform_admins` (superadmin), guard `web` → `users` (utenti dei tenant). Tabelle separate: un utente di tenant non può diventare superadmin modificando un campo.
- Utente di tenant: appartiene a un solo tenant, email unica nel tenant (la stessa email può esistere in due tenant come account distinti). Ruoli `admin`/`operator`; stati `invited`/`active`/`disabled`.
- Login: query limitata dal TenantScope (credenziali di altri tenant non trovate), solo utenti attivi, rate limit 5/min per email+host+IP, rigenerazione sessione, marcatore `tenant_id` in sessione. `EnsureTenantUser` chiude la sessione se utente, tenant o marcatore non coincidono.
- Primo admin: creato dal superadmin come *invited*, con link di attivazione monouso (token salvato solo come SHA-256, scadenza configurabile, valido solo sull'host del proprio tenant, uso bloccato con `lockForUpdate`). Il link viene mostrato una volta al superadmin; l'invio via email arriva con la Fase 2.
- Superadmin: creato solo con `php artisan platform:create-superadmin` (password richiesta a terminale o generata e mostrata una volta, minimo 14 caratteri). Nessuna password predefinita.
- Accesso del superadmin ai dati dei tenant (D-047): vista di piattaforma in sola lettura (`/admin/panoramica`, `/admin/veicoli`, `/admin/clienti`, `/admin/pratiche`, `/admin/attivita`) con query trasversali dichiarate in `Admin\PlatformDataController`, e **modalità assistente** (`SupportAccess`): link monouso (SHA-256, 2 minuti) verso il dominio del rivenditore, sessione con l'utente tecnico `users.is_support` (admin, senza login con password, escluso da elenchi e conteggi), banner giallo con uscita, durata massima 4 ore, ogni azione nel registro con il nome del superadmin (`metadata.assistente`).
- Permessi granulari (es. `economics.view`) e policy per risorsa: Fase 2.

## 6. Code, scheduler, email

- `QUEUE_CONNECTION=database`; worker `php artisan queue:work`. Scheduler `php artisan schedule:work` (o cron `schedule:run` ogni minuto): dalla Fase 6 esegue `outbox:dispatch` ogni minuto. In produzione **worker e scheduler sono obbligatori**: senza, gli eventi di vendita restano in coda (nessuna perdita, solo ritardo).
- Un job sulla coda `sync` gira dentro il chiamante: il contesto tenant viene sospeso all'inizio e ripristinato alla fine (AppServiceProvider), mentre sui worker viene sempre azzerato tra un job e l'altro.
- Email: driver configurabile; in locale `log`. Le richieste dal sito e le pratiche vengono salvate prima di qualsiasi invio (Fase 9).

## 7. Modello dati (disegno F0.4)

Tabelle in **grassetto** già create in Fase 1. Tutte le tabelle di tenant hanno `tenant_id` e `UNIQUE(tenant_id, id)`.

| Entità | Tabella | Note chiave |
|---|---|---|
| **Tenant** | `tenants` | `status` pending/active/suspended, date e motivo sospensione |
| **Dominio** | `tenant_domains` | host unico globale, tipo, principale, `verified_at` |
| Impostazioni tenant | `tenant_settings` (F2.4) | contatti, testi, colori, flag (es. badge trattativa sul sito) |
| **Superadmin** | `platform_admins` | separato dagli utenti |
| **Utente** | `users` | `tenant_id`, ruolo, stato, unico (tenant, email) |
| **Invito** | `user_invitations` | token hash, scadenza, usato/revocato |
| **Audit** | `audit_logs` | attore, azione, soggetto, metadata senza segreti |
| Cliente | `customers` (F3) | `kind` private/company; nome/cognome o ragione sociale + P.IVA (stringa); referente; note; contatti facoltativi; `archived_at` |
| Indirizzo | `customer_addresses` (F3) | `type` residence/domicile/registered_office; `domicile_same_as_residence` sul cliente, nessuna copia obbligatoria |
| Fornitore | `suppliers` (F3) | ragione sociale, indirizzo strutturato, P.IVA/telefono/email/note facoltativi, `archived_at` |
| Marca / Modello | `vehicle_makes`, `vehicle_models` (F4 ✓) | catalogo **del tenant** per categoria auto/moto (D-021), marche iniziali caricate alla creazione del tenant; nuove voci create digitandole, confronto senza maiuscole; FK `(make_id, model_id) → vehicle_models(make_id, id)` garantisce che il modello appartenga alla marca |
| Veicolo fisico | `vehicles` (F4 ✓) | tipo auto/moto, marca/modello/versione, targa e telaio come inseriti + forme normalizzate (`plate_normalized`, `vin_normalized`); `UNIQUE(tenant_id, vin_normalized)` (più NULL ammessi), targa solo indicizzata; dati tecnici e optional (JSON) |
| Ciclo di stock | `stock_entries` (F4 ✓) | veicolo, data e prezzo d'acquisto in **centesimi** (nessuna IVA aggiunta), km all'ingresso, stato commerciale `for_sale/negotiating/sold`, stato editoriale `draft/ready/archived`, titolo, descrizione pubblica, prezzo base in centesimi, note interne; colonna generata `open_vehicle_id` + `UNIQUE(tenant_id, open_vehicle_id)`: al massimo un ciclo non venduto per veicolo |
| Documento privato | `documents` (F4 ✓ / F6) | F4: `stock_entry_id` obbligatorio, categoria `purchase`, path privato, mime reale, dimensione, sha256, autore. F6 aggiunge `sale_id` e il vincolo CHECK «esattamente uno» |
| Foto | `stock_photos` (F4 ✓) | posizione, copertina unica per ciclo (colonna generata `cover_stock_entry_id` + UNIQUE), cartella privata con originale e varianti WebP `thumb/medium/large`, dimensioni, sha256 |
| Lavorazione | `work_orders` (F5 ✓) | ciclo di stock e fornitore con FK composite, descrizione, stato `to_start/in_progress/completed/cancelled`, date affidamento / rilascio previsto / completamento; ritardo = aperta con rilascio previsto passato; «in corso» senza data = da completare |
| Voce di costo | `cost_entries` (F5 ✓) | ciclo di stock, categoria `work/transfer/transport/other`, `UNIQUE(work_order_id)` e CHECK «categoria work ⇔ work_order_id presente» (1 lavorazione = 1 voce, mai a mano), `kind` estimate/actual, `vat_mode` plus_vat/no_vat, aliquota in centesimi di punto, importo inserito, imponibile, IVA e totale in **centesimi interi** (CHECK totale = imponibile + IVA) |
| Pratica di vendita | `sales` (F6) | ciclo di stock, cliente, stato `draft/confirmed/cancelled`, data e prezzo definitivo (centesimi), snapshot cliente/veicolo alla conferma, `version` per concorrenza; **indice unico su `confirmed_stock_entry_id`** (colonna valorizzata solo se confermata) per impedire due vendite confermate |
| Rettifica | `sale_amendments` (F6) | chi, quando, prima/dopo, motivo |
| Canale | `channel_accounts` (F8) | tenant × canale, configurazione e credenziali cifrate, copertura auto/moto, responsabile del canale (software/intermediario), stato abilitazione |
| Pubblicazione | `publications` (F8) | ciclo × canale, override prezzo, stato desiderato, stato osservato, id/URL esterni, versione inviata, ultima sync, tentativi, ultimo errore, `first_published_at` |
| Outbox | `outbox_events` (F6/F8) | evento persistente scritto nella stessa transazione della modifica; dispatcher ritenta fino a consegna |
| Importazione | `document_imports` (F7) | file privato, stato (`uploaded/extracting/review/confirmed/failed`), testo estratto, campi proposti con riferimento pagina/testo, esito |
| Richiesta informazioni | `leads` (F9) | tenant, ciclo di stock (facoltativo), nome, recapito, messaggio, chiave di idempotenza, stato notifica |

Denaro: interi in centesimi (`*_cents`), calcoli con aritmetica intera; arrotondamento *half-up* per singola voce (IVA calcolata sulla voce), totali come somma delle voci arrotondate (D-007).

Nessuna cancellazione a cascata di entità con storico economico: archiviazione (`archived_at`) e rettifiche tracciate.

## 8. Stati

| Ambito | Stati | Note |
|---|---|---|
| Tenant | pending → active ⇄ suspended | solo superadmin |
| Commerciale (ciclo stock) | in vendita, in trattativa, venduta | «venduta» solo tramite conferma pratica |
| Editoriale (ciclo stock) | bozza, pronta, archiviata | separato dal commerciale; incompleto = bozza salvabile |
| Pratica | bozza, confermata, annullata | annullamento tracciato e motivato |
| Lavorazione | `work_orders` (F5 ✓) | ciclo di stock e fornitore con FK composite, descrizione, stato `to_start/in_progress/completed/cancelled`, date affidamento / rilascio previsto / completamento; ritardo = aperta con rilascio previsto passato; «in corso» senza data = da completare |
| Pubblicazione (osservato) | non configurato, non pubblicato, da completare, in coda, in elaborazione, inviato/in attesa di conferma, pubblicato, aggiornamento pendente, rimozione pendente, rimosso, errore | lo stato desiderato è separato |

## 9. Flusso di vendita [F6 ✓]

1. Pratica in bozza: cliente, ciclo di stock, data, prezzo; allegati caricati sulla pratica.
2. Conferma (una transazione): `SELECT … FOR UPDATE` del ciclo di stock; verifica che non esista altra pratica confermata (vincolo unico come ultima difesa); pratica → confermata con snapshot; ciclo → venduta; per ogni pubblicazione attiva stato desiderato → rimosso; scrittura evento `sale.confirmed` in outbox; audit.
3. Dopo il commit: il dispatcher legge l'outbox e accoda i job di ritiro (idempotenti). Crash tra commit e accodamento: l'evento resta in outbox e viene ripreso.
4. Errore del portale: la vendita resta confermata, la pubblicazione mostra «rimozione pendente/errore», retry con backoff, notifica interna.
5. Job di pubblicazione obsoleti: prima dell'invio rileggono stato desiderato e versione; se il ciclo è venduto o la versione è superata, non inviano nulla.

Implementazione (F6):
- Tabelle `sales` (bozza/confermata/annullata, `version` per il controllo di modifiche concorrenti, `snapshot` JSON di cliente e veicolo alla conferma), `sale_revisions` (rettifiche e annullamenti con valori prima/dopo e motivo), `outbox_events` (tabella di piattaforma con `tenant_id`).
- Colonna generata `confirmed_stock_entry_id` + `UNIQUE(tenant_id, confirmed_stock_entry_id)`: al massimo una vendita confermata per ciclo di stock, anche aggirando il servizio.
- `documents` ha un solo proprietario: ciclo di stock (acquisto) **oppure** pratica (vendita), CHECK `documents_single_owner`. Cliente e veicolo mostrano gli stessi record della pratica, senza copie.
- `SaleService`: `saveDraft`, `confirm`, `cancelDraft`, `correct`, `cancelConfirmed`; tutto in transazione con lock su pratica e ciclo.
- Outbox: `Outbox::record()` scrive nella transazione e chiede `ProcessOutbox` dopo il commit; `OutboxDispatcher` usa `FOR UPDATE SKIP LOCKED`, esegue l'handler nel contesto del tenant, segna `processed_at` (idempotenza) e in caso di errore ritenta con attesa crescente (2, 4, 8… fino a 60 minuti). Handler in `config/outbox.php`: oggi `sale.confirmed` registra che non ci sono pubblicazioni da ritirare (canali dalla Fase 8), `sale.cancelled` non fa nulla (nessuna ripubblicazione automatica).

## 9b. Importazione documenti di acquisto [F7 ✓, parser reale in attesa]

- Tabella `document_imports` (tenant): file privato in `tenants/{id}/imports/`, `sha256` per segnalare lo stesso file caricato due volte, stato `queued → processing → needs_review | failed → confirmed | discarded`, testo estratto, proposte in `fields` (chiave → `{value, source}`), avvisi, errore.
- `ProcessDocumentImport` (job di tenant, `TenantAware`) chiama `DocumentImportService::process()`: blocco della riga per evitare doppie letture; `TextExtractor` legge il testo dei PDF in locale (smalot/pdfparser); senza testo usa l'adattatore `OcrEngine` (`config/imports.php`: `none` predefinito, `tesseract` locale con `pdftoppm` per i PDF scansionati). Nessun invio a servizi esterni.
- Parser in `config('imports.parsers')`, interfaccia `PurchaseDocumentParser`: restituiscono solo valori presenti nel testo. Oggi c'è solo `GenericIdentifiersParser` (telaio, targa italiana, km con etichetta, data di prima immatricolazione con etichetta; più valori diversi → avviso, nessuna scelta). Il parser del documento reale (F7.4) si aggiunge in testa all'elenco.
- Errori spiegabili (`ImportException`): stato `failed`, compilazione manuale sempre possibile, «Riprova» rimette in coda.
- Conferma esplicita (`confirm`): nuovo veicolo (bloccata se il telaio esiste; targa uguale richiede conferma «veicolo diverso»), nuovo ingresso di un veicolo venduto, oppure aggiornamento dell'ingresso aperto **solo nei campi spuntati**. La scheda resta in bozza; il file viene copiato tra i documenti d'acquisto. Prezzo e data d'acquisto solo con `economics.view`.
- Scarto: file e testo eliminati.

## 9c. Pubblicazioni e canali [F8 ✓]

- `publications` (tenant): una riga per ciclo di stock e canale (`UNIQUE(tenant, stock_entry_id, channel)`), stato desiderato (`published`/`unpublished`) separato dallo stato osservato (`pending_publish`, `published`, `pending_removal`, `removed`, `error`), `version`/`synced_version`, `price_override_cents` (null = eredita il prezzo base, calcolato al momento), `first_published_at` mai riscritta, approvazione (`approved_by/at`), errori consecutivi. `publication_attempts`: diagnostica di ogni tentativo.
- Canali da `ChannelRegistry`: `site` (interno: lo stato è la pubblicazione; a ogni cambio aggiorna la chiave `site.catalog.version` in `TenantCache` per invalidare la cache del sito), `simulator` (solo `APP_ENV` local/testing con `CHANNEL_SIMULATOR=true`, esiti etichettati «[Simulato]»), portali `subito`, `autoscout24_it`, `automobile_it` come `PortalChannel` «non configurato»: la pubblicazione viene rifiutata e nessun invio è simulato.
- `PublicationService`: `publish` (scheda pronta e non venduta, requisiti del canale), `changePrice`, `unpublish`, `retry`, `entryChanged` (chiamato da `VehicleService` e `PhotoService`: aggiorna i canali o ritira se la scheda non è più pronta, archiviata o venduta; una scheda pronta rimasta senza foto torna in bozza), `withdrawSold` (dall'evento `sale.confirmed`).
- Ogni cambio incrementa `version` e scrive l'evento outbox `publication.sync`. `PublicationSyncHandler`: versione superata → nessun invio («skipped»); prima di pubblicare rilegge la scheda e il tenant, e se il veicolo è venduto, non pronto o il tenant sospeso ritira invece di pubblicare; errore → stato `error` e nuovo evento rimandato (1, 5, 15, 60, 180 minuti), poi si ferma chiedendo un intervento.

## 9d. Sito pubblico [F9 ✓]
- Blade server-side sotto i domini tenant (`routes/web.php`, gruppo `site.`), asset separati `resources/css/site.css` e `resources/js/site.ts`.
- `SiteCatalog`: unica query pubblica (pubblicazione `site` pubblicata + ingresso pronto, in vendita o in trattativa se abilitato), filtri normalizzati, facette in `TenantCache` con chiave legata a `site.catalog.version`.
- `SiteVehiclePresenter` e `SiteProfile`: liste esplicite di campi pubblici (mai prezzo d'acquisto, telaio, targa, note).
- Foto pubbliche servite solo se l'ingresso è nel catalogo; logo del tenant da `TenantStorage`.
- Richieste: `InquiryController` (sito) → tabella `inquiries` → job `NotifyInquiry`; gestione da `/gestionale/richieste`.
- SEO: canonical, noindex per combinazioni di filtri e pagine oltre la prima, JSON-LD, `sitemap.xml` e `robots.txt` per tenant.

## 10. Sicurezza trasversale

Noindex su gestionale e superadmin (header e meta). DevTools di Inertia disattivati (registrerebbero le props su disco). Nessun file privato sotto `public/`. Audit senza password/token. CSRF di Laravel attivo sulle rotte web.
