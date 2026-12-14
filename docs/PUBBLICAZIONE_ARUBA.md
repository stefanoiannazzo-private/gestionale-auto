# Pubblicazione su hosting condiviso Aruba (Hosting Easy Linux)

Variante per l'hosting acquistato da Davide Gallo Garage: niente SSH, niente processi sempre attivi, niente cron.
Il rilascio parte da GitHub, carica i file via FTP e completa l'installazione chiamando due indirizzi protetti da token.
Per un server dedicato (VPS) vale invece `docs/PUBBLICAZIONE_VPS.md`.

| Dato | Valore |
|---|---|
| Dominio del sito | `www.davidegallogarage.it` (Aruba reindirizza `davidegallogarage.it` su `www`) |
| Area superadmin | `https://www.davidegallogarage.it/admin` (`PLATFORM_ADMIN_PATH_HOSTS`; nessun sottodominio né certificato in più) |
| Gestionale | `https://www.davidegallogarage.it/gestionale` |
| FTP | `ftp.davidegallogarage.it`, porta 21, cartella `/` |
| PHP | 8.3 |

## Come è organizzato sul server

```
/                      radice del sito (cartella pubblica)
├── index.php          avvio dell'applicazione
├── .htaccess          https, riscritture, blocco di laravel/ e dei file nascosti
├── .user.ini          limiti PHP (caricamento foto fino a 32 MB)
├── _installa.php      installatore del rilascio (risponde solo con il token)
├── build/             grafica compilata
└── laravel/           applicazione, configurazione (.env) e dati (storage/): mai raggiungibile dal web
```

Il caricamento via FTP di ~15.000 file richiederebbe molto tempo: il workflow carica invece **un solo archivio**
(`laravel/_rilascio.zip`), poi `_installa.php` lo estrae e sostituisce l'applicazione in blocco, conservando `.env`
e `storage/` (foto, documenti, log). Infine `/_sistema/aggiorna` esegue le migrazioni del database e rigenera le cache.

Se nella radice c'è la pagina di cortesia di Aruba (`index.html`), l'installatore non la cancella: la rinomina in
`index.html.segnaposto-aruba`.

## 1. Preparazione nel pannello Aruba (una volta)

1. **Database MySQL**: incluso nel piano (5 database MySQL 8.4). Pannello › Database mostra host
   (`zv7w3s85hd.zonezv.mysql-aruba.it`), nomi (`Sql1980208_1` … `_5`) e utente (`Sql1980208`); si usa `Sql1980208_1`.
   La password è quella impostata in Aruba (link "Non ricordi la password?" nella stessa pagina).
2. **Casella email** `noreply@davidegallogarage.it` per inviti e notifiche (facoltativa all'inizio: senza password
   le email vengono solo scritte nel log).
3. **Nessun sottodominio**: l'area superadmin è `www.davidegallogarage.it/admin`. `admin.<dominio>` è riservato da Aruba
   (CNAME verso `admin.redirect.aruba.it`) e il certificato incluso copre solo dominio e `www` (verificato il 14/12/2026:
   `piattaforma.` creato nei DNS ma senza certificato, il record può essere rimosso).
4. **Certificato SSL**: DV di Aruba già installato (scadenza 30/06/2027). Il proxy di Aruba forza https e `www`.
5. Verifica la **versione di MySQL** indicata nel pannello: servono MySQL 8.0 o MariaDB 10.6 o successivi.
   La diagnosi del primo rilascio la riporta comunque.

## 2. Chiavi da generare (una volta, sul proprio computer)

```bash
openssl rand -base64 32   # → APP_KEY: scrivere "base64:" seguito dal risultato
openssl rand -hex 32      # → SYSTEM_TOKEN
```

`APP_KEY` cifra sessioni e dati: **non va mai cambiata** dopo il primo rilascio. Conservare entrambe anche in un gestore di password.

## 3. Segreti su GitHub (li inserisce il titolare)

Repository › Settings › Secrets and variables › Actions › **New repository secret**:

| Segreto | Contenuto |
|---|---|
| `FTP_USERNAME` | utente FTP del pannello Aruba |
| `FTP_PASSWORD` | password FTP |
| `DB_HOST` | `zv7w3s85hd.zonezv.mysql-aruba.it` |
| `DB_DATABASE` | `Sql1980208_1` |
| `DB_USERNAME` | `Sql1980208` |
| `DB_PASSWORD` | password del database |
| `APP_KEY` | dal punto 2 (`base64:...`) |
| `SYSTEM_TOKEN` | dal punto 2 |
| `MAIL_PASSWORD` | password di `noreply@davidegallogarage.it` (facoltativa) |
| `SUPERADMIN_EMAIL` | email dell'account superadmin (solo primo rilascio) |
| `SUPERADMIN_PASSWORD` | almeno 14 caratteri, maiuscole, minuscole e numeri (solo primo rilascio) |

Variabili facoltative (stessa pagina, scheda **Variables**): `SITE_DOMAIN` (predefinito `davidegallogarage.it`),
`CENTRAL_HOST` (facoltativo: host dedicato all'area superadmin, serve un certificato),
`FTP_HOST` (predefinito `ftp.<dominio>`), `MAIL_USERNAME` (predefinito `noreply@<dominio>`), `TRUSTED_PROXIES`
(vedi diagnosi), `ARUBA_ATTIVO` (vedi punto 6).

Il file `.env` sul server viene riscritto a ogni rilascio da questi segreti: per cambiare una password basta
aggiornare il segreto e rilanciare il rilascio.

## 4. Primo rilascio

1. GitHub › Actions › **deploy-aruba** › Run workflow, ramo `fase-0-1`, spunta **Crea il primo superadmin**.
2. Il workflow esegue i test, prepara il pacchetto, lo carica via FTP, lo installa, esegue le migrazioni e crea il superadmin.
3. Leggi la **diagnosi** nel passo "Migrazioni, cache e diagnosi":
   - `extensions` e `gd_webp` tutti `true`;
   - `database`: versione MySQL/MariaDB;
   - `storage_writable: true`;
   - `limits`: se `upload_max_filesize` è ancora `2M`, l'hosting ignora `.user.ini` e va alzato dal pannello Aruba (PHP › impostazioni);
   - `https_detected`: se `false`, Aruba passa da un proxy: impostare la variabile `TRUSTED_PROXIES` a `*` e rilanciare.
   - Il workflow rileva da solo l'indirizzo effettivo (`www.`) e la cartella FTP del sito (`www.<dominio>/`).
4. Dopo il primo rilascio i segreti `SUPERADMIN_*` possono essere cancellati.

## 5. Attivazione del rivenditore

1. Accedi a `https://www.davidegallogarage.it/admin` con il superadmin.
2. Crea il rivenditore Davide Gallo Garage con dominio personalizzato `www.davidegallogarage.it`; aggiungi anche `davidegallogarage.it`.
3. Su entrambi i domini: **Segna verificato**; su `www.davidegallogarage.it`: **Rendi principale**. Il principale deve essere
   `www`, perché il proxy di Aruba manda già il dominio nudo su `www` (con il principale invertito si creerebbe un giro infinito).
4. **Attiva** il rivenditore e invia l'invito al titolare: il link porta a `https://www.davidegallogarage.it/gestionale/invito/...`.

## 6. Attività periodiche

Senza cron, le attività di recupero (eventi di pubblicazione da ritentare) girano con il workflow **attivita-aruba**
ogni 10 minuti. Si attiva creando la variabile `ARUBA_ATTIVO` con valore `si` dopo il primo rilascio.
Le code girano già subito nella richiesta (`QUEUE_CONNECTION=sync`).

## Diagnosi

Actions › **diagnosi-aruba** › Run workflow mostra gli ultimi errori registrati dall'applicazione sul server,
ripuliti da host, utenti, nomi del database, percorsi e IP (i log di GitHub di un repository pubblico sono visibili a tutti).

## Stato al 14/12/2026

Primo rilascio completato: PHP 8.3.37, MySQL 8.4, limiti di caricamento 32 MB da `.user.ini`, https riconosciuto.
Rivenditore Davide Gallo Garage creato e attivo (`www.davidegallogarage.it` principale, `davidegallogarage.it`
secondario), superadmin creato, invito consegnato al titolare, `ARUBA_ATTIVO=si` (attività ogni 10 minuti).
Email non ancora configurate (`MAIL_PASSWORD` assente: i messaggi finiscono nel log).

## 7. Rilasci successivi e copie di sicurezza

- Ogni aggiornamento: Actions › deploy-aruba › Run workflow (senza spunta superadmin). I dati non vengono toccati.
- **Prima di ogni rilascio con migrazioni**: esportare il database dal pannello Aruba (phpMyAdmin › Esporta) e
  scaricare via FTP `laravel/storage/app/private` (foto e documenti). Su questo piano non è possibile
  automatizzare `deploy/backup.sh`; verificare se il piano Aruba include il backup automatico.
- Ritorno a una versione precedente: rilanciare il workflow indicando il tag o commit precedente (le migrazioni non
  vengono annullate: se una versione ha modificato il database, ripristinare anche l'esportazione).

## Sicurezza

- `_installa.php` e `/_sistema/*` rispondono 404 senza il token corretto (confronto a tempo costante).
- `laravel/` e i file nascosti (`.env`, `.user.ini`) sono bloccati da `.htaccess` (403); `laravel/` ha anche un suo `.htaccess` che nega tutto.
- La password FTP passa a lftp da variabile d'ambiente, mai nella riga di comando né nel log.

## Verificato in locale

Apache 2.4 + PHP 8.3 con la stessa struttura di cartelle: installazione da archivio con storage conservato e pagina
segnaposto rinominata, migrazioni da `/_sistema/aggiorna`, primo superadmin, blocco di `laravel/`, `.env` e
`.user.ini` (403), token errato (404), sito del rivenditore, invito, accesso al gestionale e caricamento del logo.
Non ancora verificato sull'hosting reale: FTP con TLS di Aruba, lettura di `.user.ini`, proxy https, versione MySQL.
