# Backlog

Stati: `todo`, `in_progress`, `done`, `blocked`. Un'integrazione esterna non verificata sul canale reale non può essere `done`.

## Fase 0 — Analisi e progetto tecnico

| ID | Task | Dip. | Stato | Note |
|---|---|---|---|---|
| F0.1 | Analisi repository, ambiente, RicettaQuadra | — | done | repo vuoto; RicettaQuadra (PROGETTO_FOOD_COST, confermato) letto in sola lettura, mai modificato (D-012) |
| F0.2 | Brief e matrice requisiti → task → verifica | F0.1 | done | `PROJECT_BRIEF.md` |
| F0.3 | Stack, moduli, tenancy, auth, domini, storage, code | F0.1 | done | `ARCHITECTURE.md` §1–6 |
| F0.4 | Modello dati, stati, flusso vendita, decisioni | F0.3 | done | `ARCHITECTURE.md` §7–9, `DECISIONS.md` |
| F0.5 | Schede verifica Subito / AutoScout24 IT / Automobile.it | — | done | `INTEGRATIONS.md` (le integrazioni restano `blocked`) |

## Fase 1 — Fondazioni SaaS e superadmin

| ID | Task | Dip. | Stato | Note |
|---|---|---|---|---|
| F1.1 | App, DB, config locale, qualità codice, autenticazione | F0 | done | Laravel 13, MySQL 8, Pint, `tsc`, build Vite, guard `web`/`platform` |
| F1.2 | Tenant e domini, risoluzione host, provisioning, attivo/sospeso | F1.1 | done | `ResolveTenantFromHost`, `TenantProvisioner` |
| F1.3 | Area superadmin: elenco, creazione, attivazione/sospensione, primo admin | F1.2 | done | pagine `Admin/*`, link attivazione monouso |
| F1.4 | Isolamento query/policy/storage/cache/job; regole pubbliche tenant sospesi | F1.2 | done | `Support/Tenancy/*`, D-010 |
| F1.5 | Seed due tenant fittizi solo locale; creazione sicura superadmin | F1.2 | done | `demo:seed`, `platform:create-superadmin` |

## Fase 2 — Utenti, permessi e struttura del gestionale

| ID | Task | Dip. | Stato | Note |
|---|---|---|---|---|
| F2.1 | Layout responsive, navigazione, liste/dettagli, componenti form | F1 | done | menu laterale + drawer mobile; pagine errore in italiano |
| F2.2 | Invito, modifica, disattivazione, recupero accesso utenti; email configurabile | F1 | done | senza SMTP il link è mostrato all'admin (D-016); invio email reale non verificato: manca un SMTP |
| F2.3 | Permessi backend (incl. dati economici), anti-escalation, ultimo admin attivo | F2.2 | done | catalogo permessi + gate (D-015) |
| F2.4 | Audit azioni sensibili del tenant; impostazioni base tenant | F2.3 | done | registro attività e impostazioni (contatti, sede, orari, testi, badge trattativa) |

## Fase 3 — Clienti e fornitori

| ID | Task | Dip. | Stato |
|---|---|---|---|
| F3.1 | Clienti privati/aziende, indirizzi, domicilio coincidente, note, ricerca | F2 | done |
| F3.2 | Fornitori: dati base, ricerca, paginazione | F2 | done |
| F3.3 | Viste storico vendite/lavorazioni (vuote finché F5/F6); niente upload sul cliente | F3.1, F3.2 | done |
| F3.4 | Archiviazione anagrafiche usate, segnalazione duplicati senza fusioni automatiche | F3.1 | done |

## Fase 4 — Veicoli, acquisti e galleria

| ID | Task | Dip. | Stato |
|---|---|---|---|
| F4.1 | Veicoli auto/moto + cicli di stock, prezzo acquisto senza IVA aggiunta | F3 | done |
| F4.2 | Elenco con ricerca titolo/targa/VIN/marca-modello e filtri | F4.1 | done |
| F4.3 | Scheda a sezioni (le non sviluppate dichiarate) | F4.1 | done |
| F4.4 | Galleria, copertina, riordino, varianti, documento privato d'acquisto | F4.1 | done |
| F4.5 | Duplicati, campi mancanti, requisiti di pubblicabilità separati dal salvataggio | F4.1 | done |

## Fase 5 — Lavorazioni e costi

| ID | Task | Dip. | Stato |
|---|---|---|---|
| F5.1 | Lavorazioni con fornitore, ciclo stock, stati e date | F4 | done |
| F5.2 | Costi lavorazione/voltura/trasporto con/senza IVA (+ «Altro» come estensione) | F5.1 | done |
| F5.3 | Storico nel fornitore e nel veicolo, indicatori di ritardo | F5.1 | done |
| F5.4 | Riepilogo economico, stime vs consuntivi, nessun doppio conteggio | F5.2 | done |

## Fase 6 — Pratiche di vendita, storico e documenti

| ID | Task | Dip. | Stato |
|---|---|---|---|
| F6.1 | Pratica: cliente, ciclo, data, prezzo, bozza/confermata | F5 | done |
| F6.2 | Upload multiplo privato per pratica, viste condivise cliente/veicolo | F6.1 | done |
| F6.3 | Conferma transazionale, concorrenza, stato commerciale, outbox | F6.1 | done |
| F6.4 | Rettifiche autorizzate e tracciate, protezione storico | F6.3 | done |
| F6.5 | Differenza gestionale lorda con definizione esplicita | F6.3, F5.4 | done |

## Fase 7 — Importazione documenti

| ID | Task | Dip. | Stato | Note |
|---|---|---|---|---|
| F7.1 | Upload, coda, stati, conservazione privata | F4 | done | |
| F7.2 | Astrazione parser, estrazione testo, adattatore OCR configurabile | F7.1 | done | testo PDF in locale; OCR `none`/`tesseract` locale; nessun provider esterno |
| F7.3 | Anteprima, correzioni, confronto con scheda esistente, conferma | F7.2 | done | |
| F7.4 | Parser del documento reale del cliente | F7.2 | done | contratto AUTO1 (`Auto1ContractParser`): campi veicolo, data e prezzo, riepilogo contratto, prezzo = totale con commissioni; scansioni lette nel browser (tesseract.js servito dal gestionale) |
| F7.5 | Documenti illeggibili, campi assenti, duplicati, provider indisponibile | F7.3 | done | |

## Fase 8 — Motore di pubblicazione e canale sito

| ID | Task | Dip. | Stato |
|---|---|---|---|
| F8.1 | Modello pubblicazione/canale, prezzo base/override, stati, versioni | F4, F6 | done |
| F8.2 | Servizi publish/update/unpublish, outbox, job idempotenti, retry, diagnostica | F8.1 | done |
| F8.3 | Canale sito: approvazione, prima data di pubblicazione, ritiro, invalidazione cache | F8.2 | done |
| F8.4 | Eventi di vendita e protezione da job obsoleti | F8.2, F6.3 | done |
| F8.5 | Adattatori esterni «non configurati» + simulatore solo dev/test | F8.2 | done |

Decisione D-010 sugli annunci esterni dei tenant sospesi: ritiro alla sospensione (deciso il 13/12/2026, implementato e testato).

## Fase 9 — Sito pubblico

| ID | Task | Dip. | Stato | Note |
|---|---|---|---|---|
| F9.1 | Direzione grafica (2 proposte), token, tipografia, logo | F8 | done | scelta «Vetrina chiara» (D-039); caricamento logo dalle impostazioni, **logo originale ancora da ricevere** |
| F9.2 | Home con ultime pubblicazioni | F8.3 | done | ricerca rapida, ultimi 8 arrivi per prima pubblicazione |
| F9.3 | Catalogo, filtri sticky desktop, drawer mobile, URL condivisibili | F8.3 | done | parametri italiani validati, valori non validi ignorati |
| F9.4 | Dettaglio, galleria, contatti, richieste con salvataggio e notifiche | F8.3 | done | invio email reale non verificato (manca SMTP) |
| F9.5 | Chi siamo, Contatti, pagine informative, impostazioni contenuti | F2.4 | done | dati reali del rivenditore e testi privacy/cookie mancanti |
| F9.6 | SEO, sitemap, accessibilità, immagini, cache, verifica campi privati | F9.2–F9.4 | done | 410 per venduti/ritirati, JSON-LD, test sui campi privati |

## Fasi 10–12 — Connettori portali

| ID | Task | Dip. | Stato | Blocco |
|---|---|---|---|---|
| F10.1–F10.4 | Subito.it | F8 | blocked | percorso autorizzato, specifica, account (vedi `INTEGRATIONS.md`) |
| F11.1–F11.4 | AutoScout24 Italia | F8 | blocked | specifica italiana e abilitazione |
| F12.1–F12.4 | Automobile.it | F8 | blocked | interfaccia/intermediario da confermare |

La struttura del connettore (mapping, configurazione, diagnostica) può essere fatta in F8.5 senza sbloccare queste fasi.

## Fase 13 — Dashboard, collaudo, messa online

| ID | Task | Dip. | Stato | Note |
|---|---|---|---|---|
| F13.1 | Dashboard | F5, F6, F8, F9 | done | blocchi per permesso, dati economici solo con `economics.view` (D-043) |
| F13.2 | Test critici (isolamento, documenti, concorrenza, costi, pubblicazione, esposizione) | tutte | done | checklist sotto, 174 test |
| F13.3 | Scenari reali desktop/mobile | F9 | done | schermate Chrome di ogni fase con dati fittizi; da ripetere sul dominio reale |
| F13.4 | Configurazione produzione, worker, scheduler, segreti, HTTPS, backup e ripristino | — | blocked | predisposta per **Aruba Hosting Easy Linux** (scelta del committente, D-045): `deploy/aruba/`, workflow `deploy-aruba` e `attivita-aruba`, guida `PUBBLICAZIONE_ARUBA.md`, verificata in locale con Apache + PHP 8.3; **online dal 14/12/2026** su www.davidegallogarage.it (rivenditore attivo); da completare: casella email e `MAIL_PASSWORD`. Alternative: Docker su VPS (`PUBBLICAZIONE_VPS.md`) o server tradizionale (`MESSA_ONLINE.md`). Immagine Docker non costruita in questo ambiente (mirror Debian non raggiungibile): compose e Caddyfile validati |
| F13.5 | README installazione, guide, variabili, attivazione portali, materiali mancanti | — | done | `MESSA_ONLINE.md`, `GUIDA_UTENTE.md`, `INTEGRATIONS.md`, `PROJECT_BRIEF.md` |
| F13.6 | Versione revisionabile, rilascio e rollback | F13.4 | blocked | `deploy/release.sh` (rilascio a cartelle, rollback); deploy solo con autorizzazione e accessi |

## Checklist scenari di collaudo (spec §7)

| # | Scenario | Stato | Test |
|---|---|---|---|
| 1 | Tenant A/B: nessun accesso incrociato (HTTP, pubblico, job) | done | `Tenancy/*`, `Acceptance/SpecScenariosTest::scenario_1` (26 URL con ID di A da B), isolamento in ogni test di modulo |
| 2 | Operatore non diventa superadmin né cambia tenant | done | `UserManagementTest` |
| 3 | Un cliente compra dieci veicoli, file distinti per pratica | done | `SaleTest::a_customer_with_ten_purchases…`, `the_same_document_record_appears…` |
| 4 | Auto e moto incomplete salvate; i requisiti bloccano solo la pubblicazione | done | `VehicleTest` (bozza incompleta, moto, requisiti), `PublicationTest::requirements…` |
| 5 | Economia 10.000 + 610 + 200 + 300 = 11.110; vendita 13.000 → 1.890 | done | `SpecScenariosTest::scenario_5` |
| 6 | Fornitore: lavori su due mezzi, ritardo | done | `CostTest::supplier_page…`, `overdue…` |
| 7 | Base 12.900, specifico 13.200; base → 12.500 | done | `SpecScenariosTest::scenario_7_and_11`, `PublicationTest::inherited_price…` |
| 8 | Vendita: venduto, sito non disponibile, ritiri accodati; portale indisponibile non annulla la vendita | done | `SpecScenariosTest::scenario_8`, `PublicationTest::confirmed_sale…` |
| 9 | Due conferme contemporanee → una vendita; job vecchio non ripubblica | done | `SaleTest::double_confirmation…`, `PublicationTest::an_old_publish_job…` |
| 10 | Import senza anno/km, ripresa senza doppioni | done | `DocumentImportTest` |
| 11 | Home reale, cambio prezzo non riporta in cima, filtri fissi su desktop e accessibili su mobile | done | `SpecScenariosTest::scenario_7_and_11`, `SiteTest`; filtri verificati con Chrome (pannello fermo a 96 px durante lo scroll, schermate Fase 9) |
| 12 | Riservatezza di HTML, JSON, sitemap, file pubblici | done | `SiteTest::public_pages_never_expose…`, `SpecScenariosTest::scenario_12`, `DashboardTest::operator_never_receives_economics` |
| 13 | Arresto dopo conferma e prima del job: ripresa dall'outbox | done | `SpecScenariosTest::scenario_13`, `SaleTest::outbox_events…` |

## Statistiche di mercato del superadmin (14/12/2026)
- [x] `/admin/statistiche`: indicatori aggregati di tutti i rivenditori con filtro per rivenditore, periodo e tipo (auto/moto); riassunto in parole, grafici a colonne e confronto tra rivenditori. Le vendite riusano `ReportService` nel contesto di ogni tenant (`PlatformStatsService`); ingressi, stock e richieste con query dirette per `tenant_id`. Test in `tests/Feature/Platform/PlatformStatsTest.php`.

## Importa documento: contratti auto e fatture fornitori (16/12/2026)
- [x] Sezione divisa in due schede («Contratti auto», «Fatture fornitori») con la tendina del tipo/layout prima del file (D-048).
- [x] Primo layout fattura: FI.BE. Ricambi (`FibeRicambiInvoiceParser`): righe, codici, sconti, IVA, descrizioni su più righe, gruppi per targa, controllo righe/totale imponibile.
- [x] Conferma: righe con targa → spese «Ricambi» sul veicolo (anche assegnazione manuale), fornitore trovato per P. IVA o creato, avviso di fattura già confermata.
- [x] Lista prodotti per fornitore (D-049), popolata dalle fatture o a mano. Test in `tests/Feature/Gestionale/SupplierInvoiceImportTest.php`.
- [ ] Altri fornitori: un parser in `app/Services/Imports/Parsers/Invoices/` e una voce in `config/imports.php`, con una fattura di esempio.

## Agenda appuntamenti (17/12/2026)
- [x] Disponibilità: fasce settimanali, giorni di chiusura, durata, preavviso, giorni prenotabili, interruttore per sospendere (D-050).
- [x] Sito: «Contattaci» con le schede «Richiedi informazioni» e «Fissa un appuntamento» (giorno › orario › dati › conferma), funziona anche senza JavaScript.
- [x] Gestionale › Agenda: da confermare, in programma, archivio, nuovo appuntamento a mano, conferma/rifiuto/annullamento con email al cliente (conferma con .ics), reinvio dopo un errore; voce in bacheca.
- [x] Calendario (vista predefinita): giorno, settimana, mese, con fasce di apertura e chiusure; clic su uno spazio → nuovo appuntamento, clic su un appuntamento → conferma/rifiuto (`Components/AgendaCalendar.tsx`).
- [x] Test in `tests/Feature/Site/AgendaTest.php`.
- [ ] Invio email reale: richiede `MAIL_PASSWORD` della casella noreply su Aruba.
