# Gestionale Auto — SaaS per rivenditori di veicoli usati

Gestionale multi-tenant con sito pubblico per rivenditori italiani di auto e moto. Sviluppo COMETOWEB; primo tenant Davide Gallo Garage / CarSolution.

**Stato:** Fasi 0, 1 e 2 completate (fondazioni SaaS, superadmin, isolamento, utenti e permessi del rivenditore). I moduli operativi arrivano nelle fasi successive: vedi [`docs/TASKS.md`](docs/TASKS.md).

| Documento | Contenuto |
|---|---|
| [`docs/PROJECT_BRIEF.md`](docs/PROJECT_BRIEF.md) | obiettivi, requisiti → task → verifiche, materiali mancanti |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | stack, tenancy, domini, auth, modello dati, stati, flusso vendita |
| [`docs/DECISIONS.md`](docs/DECISIONS.md) | decisioni e assunzioni |
| [`docs/TASKS.md`](docs/TASKS.md) | backlog con stati e blocchi |
| [`docs/INTEGRATIONS.md`](docs/INTEGRATIONS.md) | schede di verifica Subito, AutoScout24 Italia, Automobile.it |
| [`docs/SESSION_HANDOFF.md`](docs/SESSION_HANDOFF.md) | come riprendere il lavoro |

## Requisiti

- PHP 8.3+ con estensioni `pdo_mysql`, `mbstring`, `intl`, `fileinfo`
- Composer 2, Node.js 22+ con npm
- MySQL 8.0 (o compatibile)

## Avvio in locale

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Crea database e utente MySQL (esempio):

```sql
CREATE DATABASE gestionale_auto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE gestionale_auto_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gestionale'@'localhost' IDENTIFIED BY 'scegli-una-password';
GRANT ALL ON gestionale_auto.* TO 'gestionale'@'localhost';
GRANT ALL ON gestionale_auto_test.* TO 'gestionale'@'localhost';
```

Imposta `DB_PASSWORD` in `.env`, poi:

```bash
php artisan migrate
# dati FITTIZI solo locali: superadmin e due tenant demo, password scelta da te
php artisan demo:seed --password="scegli-una-password-locale"
npm run build            # oppure: npm run dev
php artisan serve --port=8000
php artisan queue:work   # in un altro terminale, quando serviranno job
```

Gli host `*.localhost` puntano a 127.0.0.1 nei browser moderni, quindi non serve modificare il file hosts:

| Indirizzo | Cosa c'è | Accesso demo |
|---|---|---|
| http://admin.localhost:8000/admin | area superadmin | `superadmin@demo.invalid` |
| http://alfa.localhost:8000/ | sito pubblico del tenant DEMO Alfa (catalogo con 8 veicoli fittizi) | — |
| http://alfa.localhost:8000/gestionale | gestionale DEMO Alfa | `admin@alfa.demo.invalid`, `operatore@alfa.demo.invalid` |
| http://beta.localhost:8000/gestionale | gestionale DEMO Beta | `admin@beta.demo.invalid`, `operatore@beta.demo.invalid` |
| qualsiasi altro host | 404 | — |

I tenant demo contengono anche veicoli fittizi con lavorazioni e spese (una in ritardo, una stima) (targhe `ZZ … DM`, foto sintetiche «FOTO DEMO»), clienti e fornitori fittizi (nomi con "DEMO", email `.invalid`, telefoni `+39 000 ...`).

Tutte le password demo sono quella passata a `demo:seed`. Il comando rifiuta `APP_ENV` diverso da `local`/`testing`.

### Primo superadmin (ambienti reali)

```bash
php artisan platform:create-superadmin ops@esempio.it --name="Nome"            # chiede la password
php artisan platform:create-superadmin ops@esempio.it --generate               # genera e mostra una volta
```

### Cosa provare

1. Entra come superadmin, crea un tenant con sottodominio `prova.localhost`: viene mostrato una sola volta il link di attivazione del primo admin.
2. Attiva il tenant, apri il link, scegli la password: entri nel gestionale di `prova.localhost`.
3. Prova le stesse credenziali su `alfa.localhost/gestionale`: vengono rifiutate.
4. Nel gestionale di Alfa, come admin: Utenti → Invita utente (operatore, con o senza «dati economici»); senza SMTP il link di attivazione viene mostrato a schermo.
5. Entra come operatore: il menu non mostra Utenti/Impostazioni e gli indirizzi diretti rispondono 403.
6. Pratiche di vendita: apri la bozza sulla Golf, aggiungi la data e conferma; il veicolo diventa «venduta» e la pratica compare nella scheda del cliente e in quella del veicolo. Come operatore la rettifica non è disponibile.
7. Importa documento: carica un PDF con testo; dopo la lettura (`php artisan queue:work` in locale) controlla i dati proposti, scegli se creare o aggiornare la scheda e conferma.
8. Pubblicazioni: nella scheda della Panda › Canali cambia il prezzo del sito o del simulatore (con `CHANNEL_SIMULATOR=true`), poi confermane la vendita: viene ritirata da tutti i canali.
9. Sito: apri http://alfa.localhost:8000/, filtra il catalogo e invia una richiesta da una scheda (attendi qualche secondo prima di inviare: protezione antispam). La trovi in Gestionale › Richieste dal sito; con `php artisan queue:work` l'avviso finisce nel log email.
10. Sospendi il tenant dal superadmin: la sessione aperta viene chiusa e il sito risponde «temporaneamente non disponibile».

## Variabili d'ambiente della piattaforma

| Variabile | Default | Significato |
|---|---|---|
| `PLATFORM_CENTRAL_HOSTS` | `admin.localhost` | host (separati da virgola) dell'area superadmin |
| `PLATFORM_BASE_DOMAIN` | `localhost` | dominio base dei sottodomini tenant |
| `PLATFORM_GESTIONALE_PATH` | `gestionale` | percorso dell'area riservata sui domini tenant |
| `PLATFORM_INVITATION_TTL_HOURS` | `72` | validità dei link di attivazione |
| `INERTIA_DEVTOOLS_ENABLED` | `false` | lasciare spento: registrerebbe dati di tenant su disco |
| `IMPORT_OCR_DRIVER` | `none` | `tesseract` per leggere le scansioni (richiede tesseract e poppler sul server) |
| `TRUSTED_PROXIES` | vuoto | `*` dietro il reverse proxy HTTPS del server |
| `QUEUE_WORK_VIA_SCHEDULER` | `false` | `true` solo su hosting senza worker: lo scheduler svuota la coda ogni minuto |
| `CHANNEL_SIMULATOR` | `false` | portale simulato, solo in locale e nei test; in produzione non esiste |

Messa online: `docs/PUBBLICAZIONE_ARUBA.md` (hosting condiviso Aruba via GitHub e FTP, scelta per davidegallogarage.it), `docs/PUBBLICAZIONE_VPS.md` (server con Docker) oppure `docs/MESSA_ONLINE.md` (server tradizionale, cartella `deploy/`). Guida per superadmin, amministratori e operatori: `docs/GUIDA_UTENTE.md`.

`SESSION_DOMAIN` deve restare vuoto (cookie legati al singolo host).

## Verifiche

```bash
php artisan test        # PHPUnit su MySQL (database gestionale_auto_test)
npm run typecheck       # TypeScript
npm run build           # bundle Vite
./vendor/bin/pint --test
```
