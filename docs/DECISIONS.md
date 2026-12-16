# Decisioni e assunzioni

Ogni voce: contesto, decisione, conseguenze. Le decisioni reversibili sono marcate come tali.

## D-001 — Laravel + MySQL + React/Inertia/TypeScript (13/12/2026)
**Contesto.** Repository `gestionale-auto` vuoto; la specifica suggerisce Laravel, MySQL, TypeScript, React con Inertia. A differenza del progetto RicettaQuadra (che era passato a TypeScript/PostgreSQL perché Packagist non era raggiungibile), in questo ambiente Packagist, npm e MySQL 8 sono disponibili.
**Decisione.** Stack della specifica: Laravel 13.46 (PHP 8.3), MySQL 8.0, React 19 + Inertia 3 + TypeScript per gestionale e superadmin, Tailwind 4, Vite 8. Sito pubblico in Blade (Fase 9).
**Conseguenze.** I test girano su MySQL reale (`gestionale_auto_test`), non su SQLite, per verificare vincoli e lock reali.

## D-002 — Nessun Redis obbligatorio
Code, cache e sessioni con driver `database`. Redis resta un'opzione di produzione documentabile, non un prerequisito. Reversibile.

## D-003 — Tenancy a database condiviso con `tenant_id`
**Contesto.** RicettaQuadra usa database condiviso con `company_id`, scope dalla sessione e 404 su ID estranei. Qui il volume previsto è basso (pochi rivenditori), le migrazioni devono restare semplici e le code uniche.
**Decisione.** Database condiviso, `tenant_id` su ogni tabella di tenant, scope globale *fail-closed*, chiavi esterne composite `(tenant_id, id)` dalle entità della Fase 3. Differenza da RicettaQuadra: il tenant deriva dall'**host**, non da una scelta in sessione; un utente appartiene a un solo tenant.
**Conseguenze.** Un solo schema e una sola coda; l'isolamento dipende da scope + vincoli + test, tutti già presenti.

## D-004 — Superadmin in tabella e guard separati
`platform_admins` + guard `platform`, raggiungibile solo dagli host centrali. Evita escalation tramite un campo `is_superadmin` sugli utenti dei tenant.

## D-005 — Verifica manuale dei domini personalizzati
I sottodomini della piattaforma sono verificati alla creazione. I domini personalizzati restano non risolti finché il superadmin non li segna come verificati dopo aver controllato DNS e HTTPS. Nessuna verifica DNS automatica (fuori perimetro). Reversibile: si può aggiungere una verifica TXT.

## D-006 — Primo admin tramite link di attivazione monouso
Nessuna password generata o comunicata dal superadmin. Il link (token SHA-256, 72 h di default) viene mostrato una sola volta; senza SMTP va consegnato a mano (come in RicettaQuadra). Dalla Fase 2 l'invio sarà via email.

## D-007 — Denaro in centesimi interi, arrotondamento per voce
Importi in centesimi (`BIGINT`), IVA calcolata e arrotondata *half-up* per singola voce, totali come somma delle voci. Esempio di riferimento: 500,00 € + IVA 22% = 110,00 € di IVA, 610,00 € totali. (Implementato in Fase 5: `VatCalculator`.)

## D-008 — Ciclo di stock come entità distinta dal veicolo
Veicolo fisico (`vehicles`) ≠ ciclo di stock (`stock_entries`, acquisto/costi/pubblicazione/stato commerciale) ≠ pratica (`sales`). Un riacquisto crea un nuovo ciclo senza toccare lo storico.

## D-009 — Documenti con un solo proprietario esplicito
`documents` appartiene a un ciclo di stock (acquisto) oppure a una pratica, mai a un cliente direttamente. Le schede cliente e veicolo mostrano i documenti passando dalla pratica: nessuna copia.

## D-010 — Politica per i tenant sospesi
- Gestionale: sessioni database degli utenti eliminate alla sospensione; ogni richiesta successiva (anche con sessione ancora valida) riceve 503 e logout; nuovi accessi rifiutati.
- Sito pubblico: 503 «temporaneamente non disponibile», `noindex`, `Retry-After`, nessun dato del rivenditore o dei veicoli, anche su URL diretti.
- Job: rimandati di un'ora finché il tenant resta sospeso (non persi); i job marcati `runWhenTenantSuspended` (es. ritiro annunci, Fase 8) vengono eseguiti.
- Annunci esterni: **deciso dal committente il 13/12/2026: ritiro**. Alla sospensione tutte le pubblicazioni sui canali diversi dal sito passano a «da ritirare» (motivo «Rivenditore sospeso») nella stessa transazione, con eventi outbox. Le pubblicazioni del sito restano, perché il sito è già bloccato dal 503.
- Riattivazione: il sito torna visibile; gli utenti rientrano con le proprie credenziali. Gli annunci sui portali non tornano online da soli: vanno ripubblicati in modo esplicito.

## D-011 — Tenant «pending» invisibile
Un tenant creato ma non attivato non risolve nessun host (404), così si possono preparare domini e admin prima del go-live.

## D-012 — RicettaQuadra = repository `PROGETTO_FOOD_COST` (confermato dal committente il 13/12/2026)
Il repository analizzato in sola lettura è `stefanoiannazzo-private/PROGETTO_FOOD_COST` (README «Food Cost», COMETOWEB). Confermato che è RicettaQuadra: va usato solo come spunto, in sola lettura, e non va mai modificato né eliminato. Tutto il codice di questo progetto sta in `gestionale-auto`; nessun file, dato o credenziale è stato copiato. Principi ripresi: database condiviso con ID azienda, 404 su ID di altre aziende, nessuna registrazione pubblica, amministratore di piattaforma che crea le aziende, link d'invito consegnabile a mano senza SMTP, seed demo che rifiuta la produzione, coda su database, documento di verifiche con esiti reali. Differenze: tenant da host (non da sessione), superadmin in tabella separata, Laravel/MySQL invece di Fastify/PostgreSQL.

## D-013 — Gestionale e superadmin non indicizzabili
Header `X-Robots-Tag: noindex, nofollow` e meta robots. Il sito pubblico avrà SEO propria in Fase 9; fino ad allora anche il segnaposto è `noindex`.

## D-014 — Laravel Boost non installato
Lo scheletro Laravel 13 propone in `AGENTS.md` l'installazione di Laravel Boost. Non è necessario al progetto e non è stato installato; `AGENTS.md` è stato sostituito con le istruzioni del progetto. Reversibile.

## D-015 — Permessi: ruoli predefiniti + catalogo chiuso di permessi aggiuntivi
Ruoli `admin` (tutti i permessi del tenant) e `operator` (operatività: clienti, fornitori, veicoli, costi, vendite, pubblicazioni, importazioni). A un operatore l'admin può concedere solo `audit.view` ed `economics.view`; `users.manage` e `settings.manage` restano agli admin. I permessi sono verificati sul server con un gate per permesso (`can:users.manage` ecc.); il menu li usa solo per la visibilità. Valori estranei nel database vengono ignorati. Nessun editor visuale di policy (non richiesto). Reversibile: il catalogo è un enum.

## D-016 — Link di accesso senza SMTP
Inviti e reset avviati dall'admin: con un mailer reale il link parte via email e non viene mostrato; con `MAIL_MAILER=log` o in caso di errore d'invio il link viene mostrato una volta all'admin, che lo consegna a mano. Il recupero in autonomia («Password dimenticata») risponde sempre con lo stesso messaggio (nessuna enumerazione degli utenti), vale 2 ore ed è limitato a 3 richieste ogni 15 minuti per email. I link non vengono mai scritti nei log applicativi (con il mailer `log` di sviluppo l'email intera finisce nel log locale, come previsto da Laravel).

## D-017 — Utenti mai eliminati
Gli utenti si disattivano (sessioni chiuse, link revocati), non si cancellano: l'audit e, dalle fasi successive, lo storico operativo restano attribuibili. Deve restare sempre almeno un amministratore attivo; nessuno può disattivarsi o cambiarsi ruolo/permessi. Le modifiche agli admin bloccano le righe admin del tenant (`SELECT … FOR UPDATE`) per evitare che due richieste concorrenti rimuovano entrambi gli ultimi admin.

## D-018 — Anagrafiche archiviate, non cancellate
Clienti e fornitori si archiviano e si ripristinano; non esiste la cancellazione. Le pratiche di vendita e le lavorazioni future devono restare collegate all'anagrafica originale. Gli archiviati sono nascosti dagli elenchi salvo filtro dedicato.

## D-019 — Doppioni segnalati, mai uniti
Al salvataggio si cercano anagrafiche simili (stessa P.IVA, codice fiscale, email o nominativo). Se ce ne sono, il salvataggio si ferma e mostra l'elenco: l'utente conferma esplicitamente che si tratta di un soggetto diverso. Nessuna fusione automatica.

## D-020 — Controllo P.IVA
P.IVA italiana: 11 cifre con verifica della cifra di controllo. P.IVA estera: ammessa con prefisso paese di due lettere, senza verifica (nessun servizio esterno VIES usato). Codice fiscale: solo controllo del formato.

## D-021 — Catalogo marche/modelli per tenant
Marche e modelli appartengono al tenant (nessuna riga globale): niente eccezioni allo scope fail-closed. Alla creazione del tenant si caricano le marche di uso comune (`config/vehicles.php`); modelli e nuove marche si aggiungono digitandoli, con confronto che ignora maiuscole e spazi. Un catalogo esterno ufficiale potrà sostituirlo se arriverà con le specifiche dei portali.

## D-022 — Identificativi del veicolo
Targa e telaio si conservano come inseriti (in maiuscolo) e in forma normalizzata (solo lettere e cifre). Il telaio è unico nel tenant e un doppione blocca il salvataggio con collegamento alla scheda esistente; la targa genera solo un avviso con conferma, perché non è un'identità immutabile. Nessun obbligo di 17 caratteri (veicoli storici).

## D-023 — Pubblicabilità separata dal salvataggio
Qualunque scheda con tipo e marca si salva, in bozza. «Pronta» richiede: titolo, modello, anno, km, alimentazione, prezzo di pubblicazione, descrizione pubblica, almeno una foto con copertina. Una scheda pronta che perde un requisito torna automaticamente in bozza. «Pronta» non pubblica nulla: la pubblicazione è della Fase 8, che aggiungerà i requisiti di ciascun canale.

## D-024 — Dati d'acquisto riservati
Prezzo, data e documenti d'acquisto sono visibili e modificabili solo con `economics.view` (amministratori; operatori solo se concesso). Il registro attività annota i nomi dei campi cambiati, mai i valori.

## D-025 — Foto private finché non pubblicate
Originale e varianti stanno sul disco privato; il gestionale le serve tramite controller autorizzato. Le varianti WebP sono ricodificate (EXIF e posizione GPS rimossi, orientamento applicato). Il sito (Fase 9) esporrà solo le varianti dei veicoli pubblicati.

## D-026 — Lavorazioni e costi: chi vede cosa
Chi ha `costs.manage` (anche gli operatori) registra lavorazioni e spese e ne vede gli importi, perché li inserisce. Il riepilogo economico (prezzo d'acquisto, costo complessivo, differenza gestionale lorda) richiede `economics.view`.

## D-027 — Stime e consuntivi
Il prezzo di una lavorazione è una stima finché non viene segnato «definitivo»; le spese scelgono stima o consuntivo. Il riepilogo somma solo i consuntivi e mostra a parte le stime aperte. Le lavorazioni annullate restano visibili ma escluse dai totali. Il prezzo della lavorazione è la sua unica voce di costo: le voci «lavorazione» non si creano né modificano come spese (vincoli UNIQUE e CHECK nel database).

## D-028 — Differenza gestionale lorda
Calcolata solo con il prezzo definitivo della pratica (Fase 6): prezzo definitivo − prezzo d'acquisto − costi consuntivi. L'interfaccia la definisce esplicitamente come non utile netto, non margine fiscale, non liquidazione IVA. Nessun automatismo fiscale.

## D-029 — Snapshot alla conferma
Confermando, la pratica fissa i dati di cliente (nome, P.IVA/CF, indirizzo) e veicolo (titolo, targa, telaio, km). Le modifiche successive all'anagrafica non riscrivono le vendite passate; la scheda mostra comunque il collegamento al cliente attuale. Una rettifica che cambia cliente aggiorna lo snapshot del cliente.

## D-030 — Vendite confermate: rettifica solo motivata
Una vendita confermata non si modifica direttamente. Data, prezzo e cliente si correggono con una rettifica, l'annullamento rimette il veicolo in vendita: entrambi richiedono il nuovo permesso `sales.correct` (solo amministratori, non concedibile agli operatori) e un motivo, e restano in `sale_revisions` e nel registro attività. Gli allegati di una vendita confermata si eliminano solo con lo stesso permesso.

## D-031 — Eventi di vendita onesti
L'evento `sale.confirmed` viene sempre scritto e consegnato, ma finché non esistono canali (Fase 8) il suo esito dichiara «nessuna pubblicazione attiva da ritirare». Nessun ritiro viene simulato. L'annullamento di una vendita non ripubblica nulla in automatico.

## D-033 — Importazione: nessun provider esterno, OCR locale opzionale
Il testo dei PDF si legge sul server (libreria PHP, nessun servizio). Le scansioni richiedono OCR: l'adattatore è spento per impostazione predefinita e può usare Tesseract installato sul server. Un provider OCR esterno (a pagamento o no) richiede approvazione esplicita perché trasmette dati personali a terzi.

## D-034 — Proposte, non dati
Ciò che si legge dal documento è una proposta etichettata «dal documento». Un campo non trovato resta vuoto («da inserire»), mai stimato. Valori ambigui (più telai, più chilometraggi) non vengono scelti. Su una scheda esistente si scrivono solo i campi spuntati: di default solo quelli vuoti sulla scheda (più km e acquisto per un nuovo ingresso).

## D-035 — Parser generico dichiarato
Fino all'arrivo del campione reale (F7.4) è attivo solo un riconoscimento generico di identificativi standard, dichiarato come tale nell'interfaccia. Le fixture di test sono documenti sintetici senza dati personali.

## D-036 — Pubblicazione: prezzi, approvazione, data
Il prezzo di un canale eredita il prezzo base (letto al momento) finché non se ne imposta uno specifico, che nessun cambio del prezzo base sovrascrive. Pubblicare è un'azione esplicita di chi ha `publications.manage` e vale come approvazione (utente e ora registrati). La data di prima pubblicazione non cambia con aggiornamenti, cambi di prezzo o ritiro e ripubblicazione dello stesso ingresso.

## D-037 — Sincronizzazione tramite outbox, con protezioni
Tutti i passaggi verso i canali partono da eventi outbox nella stessa transazione della modifica. Il gestore invia solo l'ultima versione e rilegge lo stato reale prima di pubblicare: un evento vecchio non rimette mai online un veicolo venduto, non pronto o di un rivenditore sospeso. Un errore resta visibile sulla pubblicazione con la diagnostica dei tentativi.

## D-038 — Portali esterni non simulati
Subito, AutoScout24 Italia e Automobile.it sono predisposti come canali «non configurati»: la pubblicazione è rifiutata con la spiegazione, nessun file o esito fittizio. Il simulatore esiste solo in sviluppo e test, mai in produzione, ed è etichettato come tale.

## D-032 — Visibilità dei prezzi di vendita
Chi gestisce le pratiche (anche gli operatori) vede il prezzo definitivo perché lo inserisce. Il riepilogo con acquisto, costi e differenza gestionale lorda resta riservato a `economics.view`.

## D-039 — Sito pubblico: direzione «Vetrina chiara»
Due direzioni valutate: A «Officina» (fasce rosse e antracite, tono deciso) e B «Vetrina chiara» (fondo chiaro, schede bianche, rosso solo per prezzo e azioni). Scelta B: foto e prezzi si leggono meglio, regge bene molti annunci e un logo ancora sconosciuto. Il sito è Blade renderizzato dal server (SEO, funziona senza JavaScript), con piccoli miglioramenti progressivi.

## D-040 — Veicoli non più disponibili: 410
La scheda di un veicolo venduto o ritirato risponde 410 con una pagina che rimanda al catalogo (noindex); le sue foto non sono più servite. Un indirizzo mai esistito o di un altro rivenditore risponde 404. Lo slug dell'indirizzo è cosmetico: quello sbagliato reindirizza (301) al canonico.

## D-041 — Richieste dal sito
Ogni richiesta viene salvata prima di qualunque notifica; l'email al rivenditore parte in coda e un errore resta visibile sulla richiesta. Antispam senza servizi esterni: campo trappola, tempo minimo di compilazione, limite per IP (memorizzato solo come hash). Una chiave d'invio impedisce doppioni. Le richieste sono gestite dal gestionale («Richieste dal sito», permesso clienti).

## D-042 — Nessun cookie di tracciamento
Il sito usa solo cookie tecnici (sessione e protezione dei moduli): nessuna analisi, mappa incorporata o pixel, quindi nessun banner di consenso. Aggiungere strumenti di tracciamento richiederà banner e aggiornamento dell'informativa cookie.

## D-043 — Bacheca per permessi
Ogni blocco della bacheca viene calcolato e inviato solo se l'utente ha il permesso della sezione collegata. Il costo del magazzino (acquisto + costi consuntivi IVA inclusa, stime escluse) e la differenza gestionale lorda del mese richiedono `economics.view`: agli operatori questi dati non arrivano nemmeno nella risposta. Una sincronizzazione ferma da oltre 15 minuti conta come problema, insieme agli errori.

## D-044 — Produzione su VPS con Docker, come RicettaQuadra
Il gestionale richiede processi sempre attivi (coda, scheduler) e accesso SSH: per davidegallogarage.it si usa un server VPS Linux con Docker (Caddy con HTTPS automatico, PHP-FPM, worker, scheduler, MySQL 8.4, backup giornaliero), stessa impostazione già scelta per RicettaQuadra. Un hosting condiviso resta possibile solo come ripiego (`QUEUE_WORK_VIA_SCHEDULER=true` con un cron ogni minuto). Il dominio secondario `www.` reindirizza (301) al principale; dietro il proxy `TRUSTED_PROXIES` fa riconoscere HTTPS e IP reali.

## D-045 — Hosting condiviso Aruba: rilascio da archivio e comandi via HTTPS
Il committente ha scelto Aruba Hosting Easy Linux (PHP 8.3, solo FTP, niente SSH né cron). Il workflow `deploy-aruba` costruisce il pacchetto su GitHub, carica via FTP un solo archivio e lo installa con `_installa.php` (sostituzione in blocco della cartella `laravel/`, `.env` e `storage/` conservati); migrazioni e cache passano da `POST /_sistema/aggiorna`, il primo superadmin da `/_sistema/primo-superadmin`, le attività periodiche da `/_sistema/attivita` chiamato ogni 10 minuti dal workflow `attivita-aruba`. Tutti gli indirizzi di sistema rispondono 404 senza `SYSTEM_TOKEN` (≥ 40 caratteri, confronto a tempo costante). Coda `sync`: email e sincronizzazioni girano nella richiesta, gli errori restano ritentabili dall'outbox. Il `.env` viene riscritto a ogni rilascio dai segreti di GitHub. La variante VPS (D-044) resta disponibile se il carico lo richiederà.

## D-046 — Area superadmin su <sito>/admin per l'hosting condiviso
Su Aruba `admin.<dominio>` è riservato e il certificato incluso copre solo dominio e `www`: l'area superadmin risponde a `/admin` sugli host elencati in `PLATFORM_ADMIN_PATH_HOSTS` (qui `www.davidegallogarage.it`). Su quel percorso non viene mai risolto il tenant (area "central", guard `platform`); il resto dell'host resta sito e gestionale del rivenditore; gli altri domini tenant continuano a rispondere 404 su `/admin`. Sessione condivisa con il gestionale sullo stesso host: uscire da un'area può chiudere anche l'altra. Dominio principale del tenant: `www.` (il proxy Aruba reindirizza il dominio nudo su `www`).

## D-047 — Il superadmin vede tutti i dati e può entrare come assistente
Richiesta del committente (SaaS): dall'account COMETOWEB si consultano i dati di tutti i rivenditori e si entra nel gestionale di uno di loro per aiutarlo. Supera la scelta iniziale "nessun accesso ai dati dei tenant". Vista di piattaforma in sola lettura con query trasversali esplicite (mai senza la colonna del rivenditore). Per lavorare sui dati si usa la modalità assistente: domini diversi, quindi nessuna sessione condivisa ma un link monouso di 2 minuti generato dall'area superadmin; sul dominio del rivenditore si entra con un utente tecnico dedicato (non con l'account di una persona), così le azioni non risultano fatte dal rivenditore. Barra gialla sempre visibile, uscita con un clic, chiusura automatica dopo 4 ore, ingresso/uscita/azioni nel registro con il nome del superadmin. Da indicare nel contratto con i rivenditori (COMETOWEB come responsabile del trattamento con accesso per assistenza).

## D-048 — Fatture fornitori: righe con targa come spese «Ricambi», non come lavorazioni
Importa documento è diviso in «Contratti auto» e «Fatture fornitori»; il tipo/layout si sceglie da una tendina prima del caricamento (`config/imports.php` › `layouts`, un parser per layout; contratti senza layout: riconoscimento automatico come prima). Le righe di una fattura che stanno sotto una targa presente in archivio diventano, solo dopo la conferma, spese della nuova categoria `parts` («Ricambi»), una per riga, con fornitore, data, aliquota IVA della fattura e `document_import_id`. Non lavorazioni: una lavorazione è un lavoro affidato con stati e date di rilascio, mentre un pezzo comprato è un costo già sostenuto; 18 righe come lavorazioni riempirebbero elenco lavorazioni e ritardi. Targa non trovata: nessuna spesa, salvo veicolo scelto a mano. Le fatture mostrano importi e registrano spese: servono `economics.view` e `costs.manage`. Le fatture si leggono solo dal PDF con testo (su Aruba niente OCR; il layout delle scansioni non è affidabile).

## D-049 — Lista prodotti per fornitore
Tabella `supplier_products` (tenant, fornitore, codice, descrizione, unità, ultimo prezzo netto, ultima aliquota, data e numero acquisti, origine manual/invoice). Un prodotto si riconosce dal codice articolo normalizzato (o dalla descrizione se manca): la stessa riga in fatture successive aggiorna ultimo prezzo e conteggio invece di creare doppioni; una fattura più vecchia non cambia il prezzo. Si gestisce anche a mano dalla scheda fornitore; i prezzi solo con `economics.view`.

## D-050 — Agenda appuntamenti dal sito
Il rivenditore imposta fasce orarie settimanali (anche più fasce al giorno), giorni di chiusura, durata degli appuntamenti, preavviso minimo e giorni prenotabili; il sito propone solo gli orari liberi, calcolati al momento (orari locali, `config/agenda.php` › Europe/Rome, salvati come data e ora). Dalla scheda veicolo il cliente sceglie giorno e orario e lascia nome, email (obbligatoria: lì arriva la conferma) e telefono facoltativo. La richiesta nasce «da confermare», è collegata al veicolo e occupa subito l'orario, così due clienti non chiedono lo stesso; il controllo avviene con un blocco sulla riga delle impostazioni del tenant. Stesse difese antispam del modulo richieste. Al rivenditore arriva un'email di avviso (come le richieste). Confermando, il cliente riceve un'email con l'evento da aggiungere al calendario (.ics); rifiutando o annullando riceve un'email con un messaggio facoltativo e l'orario torna libero. Le email usano lo stesso sistema degli inviti e delle richieste (coda `sync` su Aruba, casella `MAIL_*`); lo stato di ogni invio resta sull'appuntamento ed è ritentabile. Agenda con il permesso clienti; disponibilità modificabili solo dagli amministratori (`settings.manage`). Appuntamenti presi al telefono si inseriscono a mano, già confermati.
