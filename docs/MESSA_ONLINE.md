# Messa online, rilascio, backup e ripristino

Procedura pronta ma **non eseguita**: mancano dominio, hosting e accessi (F13.4, F13.6). Il primo rilascio reale si fa solo con l'autorizzazione del committente. I file di esempio sono in `deploy/`.

## 1. Server richiesto
- Linux con nginx, PHP-FPM 8.3 (`pdo_mysql`, `mbstring`, `intl`, `fileinfo`, `gd` con WebP, `zip`), MySQL 8, Composer 2, Node.js 22 (solo per la build), supervisor, cron, certbot.
- Facoltativi per le scansioni dei documenti: `tesseract-ocr`, `tesseract-ocr-ita`, `poppler-utils`.
- PHP: `upload_max_filesize` e `post_max_size` almeno pari ai limiti di `config/vehicles.php` e `config/imports.php` (consigliato 64M), `memory_limit` 256M per l'elaborazione delle foto.

## 2. DNS e domini
- `admin.DOMINIO-PIATTAFORMA` → area superadmin (in `PLATFORM_CENTRAL_HOSTS`).
- `*.DOMINIO-PIATTAFORMA` → sottodomini dei rivenditori (record DNS jolly e certificato jolly, che richiede la verifica DNS).
- Dominio personalizzato di un rivenditore (es. il dominio di Davide Gallo): si aggiunge dal superadmin, si fa puntare il DNS al server, si verifica, poi si emette il certificato e si aggiunge a `server_name`.

## 3. Prima installazione
```bash
sudo mkdir -p /var/www/gestionale-auto/{releases,shared/storage,shared/backups}
# shared/.env da deploy/env.production.example, compilato a mano; APP_KEY generata una sola volta e custodita
cp -r storage/* /var/www/gestionale-auto/shared/storage/     # struttura iniziale delle cartelle
DEPLOY_REPO=<url-repository> deploy/release.sh deploy <tag>
php artisan platform:create-superadmin ops@dominio --generate   # dalla cartella current
```
Poi: `deploy/supervisor-gestionale-worker.conf` in `/etc/supervisor/conf.d/`, `deploy/crontab` con `crontab -u www-data`, `deploy/nginx-gestionale.conf` in nginx con i certificati.

Database: utente dedicato con privilegi solo su `gestionale_auto`, più `GRANT ALL ON \`restore\_check\_%\`.*` per la prova di ripristino.

## 4. Processi che devono restare attivi
| Processo | Perché | Come |
|---|---|---|
| `queue:work` | email delle richieste, lettura documenti importati, sincronizzazione canali | supervisor, 2 processi |
| `schedule:run` ogni minuto | `outbox:dispatch`: riprende eventi in sospeso o falliti (es. ritiro annunci dopo una vendita) | cron |
| Backup notturno | database + file privati | cron, `deploy/backup.sh` |

## 5. Segreti
- Solo in `shared/.env` (permessi 600, proprietario l'utente dell'applicazione); mai nel repository, nei log o nei ticket.
- `APP_KEY` non va rigenerata: cifra sessioni e campi protetti dei moduli.
- Le credenziali dei portali, quando arriveranno, vanno nella configurazione del tenant/canale descritta in `INTEGRATIONS.md`.

## 6. Rilascio e rollback
- **Rilascio:** `deploy/release.sh deploy <tag>`. Clona in una nuova cartella, installa, compila, fa un backup, applica le migrazioni in manutenzione, sposta il link `current` in modo atomico e riavvia i worker. Conserva le ultime 5 release.
- **Rollback del codice:** `deploy/release.sh rollback` riporta `current` alla release precedente.
- **Rollback del database:** le migrazioni sono solo additive finché possibile. Se una release annullata aveva migrazioni non compatibili, si ripristina il backup preso dal rilascio (sezione 7) dopo aver messo il sito in manutenzione.
- Versione revisionabile: ogni rilascio parte da un tag Git; le note di rilascio elencano migrazioni e azioni manuali.

## 7. Backup e ripristino
- `deploy/backup.sh [cartella]`: `mysqldump --single-transaction` compresso, archivio di `storage/app/private` (documenti, foto, loghi), file di checksum, conservazione `BACKUP_KEEP_DAYS` (14 giorni).
- **Copia fuori dal server:** obbligatoria per un backup reale, ma la destinazione (storage esterno, altro server) va scelta con il committente perché può avere un costo.
- **Prova di ripristino non distruttiva:** `deploy/restore-check.sh <cartella> <timestamp>` verifica i checksum, carica il dump in un database temporaneo, conta le righe principali e i file, poi elimina il database temporaneo. Verificata in locale il 13/12/2026. Da ripetere ogni mese in produzione.
- **Ripristino reale:** manutenzione (`php artisan down`), `gunzip -c db-*.sql.gz | mysql gestionale_auto`, estrazione di `files-*.tar.gz` in `shared/storage/app/`, `php artisan up`. Solo con autorizzazione.

## 8. Controlli dopo il primo rilascio
1. `https://admin.DOMINIO/admin/login` raggiungibile; host sconosciuto → 404.
2. Creazione del tenant reale dal superadmin, invito dell'amministratore (serve lo SMTP).
3. Sito del tenant: home, catalogo, scheda, richiesta di prova con email ricevuta.
4. `php artisan queue:work` attivo (le richieste passano da «Email in invio» a «Email inviata»).
5. Backup notturno presente e prova di ripristino eseguita.
6. `APP_DEBUG=false`, `CHANNEL_SIMULATOR=false`, nessun file in `public/storage` con dati di tenant.
