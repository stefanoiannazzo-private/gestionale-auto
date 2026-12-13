# Pubblicare il gestionale su davidegallogarage.com (server VPS con Docker)

Stessa impostazione di RicettaQuadra: un server Linux con Docker, HTTPS automatico, backup giornalieri. Con `deploy/docker/docker-compose.yml` partono insieme:

| Servizio | Cosa fa |
|---|---|
| `web` | Caddy: riceve il traffico dei domini e gestisce da solo i certificati HTTPS (Let's Encrypt, gratuito) |
| `app` | PHP-FPM con il gestionale; all'avvio aggiorna il database |
| `worker` | coda: email delle richieste, lettura dei documenti importati, pubblicazioni |
| `scheduler` | ogni minuto riprende gli eventi in sospeso (es. ritiro annunci dopo una vendita) |
| `db` | MySQL 8.4, non esposto su internet |
| `backup` | ogni 24 ore copia database e file privati in `deploy/docker/backups/` (ultime 14) |

Indirizzi finali:
- `https://davidegallogarage.com`: sito pubblico (`www.` porta qui)
- `https://davidegallogarage.com/gestionale`: gestionale del rivenditore
- `https://admin.davidegallogarage.com/admin`: area COMETOWEB (superadmin)

## 1. Cosa serve
1. **Server VPS Linux** (es. Aruba Cloud VPS): Ubuntu 24.04, 2 vCPU, 4 GB RAM, 40 GB disco, IP pubblico e accesso SSH come root.
2. **Il dominio** `davidegallogarage.com`, attivo.
3. **Una casella email del dominio** per l'invio (es. `noreply@davidegallogarage.com` su Aruba: server `smtps.aruba.it`, porta 465).

> Se sullo stesso server gira già RicettaQuadra, le porte 80 e 443 sono occupate dal suo Caddy: vedi la sezione 11 prima di continuare.

## 2. DNS (pannello Aruba › Gestione DNS del dominio)

| Tipo | Nome | Valore |
|---|---|---|
| A | `@` (davidegallogarage.com) | IP del server |
| A | `www` | IP del server |
| A | `admin` | IP del server |

Lasciare invariati i record MX della posta. Verifica: `ping davidegallogarage.com` risponde con l'IP del server (da pochi minuti a qualche ora).

## 3. Preparare il server (una sola volta)
```bash
ssh root@IP-DEL-SERVER
apt update && apt upgrade -y
curl -fsSL https://get.docker.com | sh
ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443/tcp && ufw allow 443/udp && ufw --force enable
# utente dedicato all'applicazione (anche per i rilasci da GitHub)
adduser --disabled-password --gecos "" deploy && usermod -aG docker deploy
install -d -o deploy -g deploy /opt/gestionale-auto
```
Da qui in poi i comandi si eseguono come `deploy`: `su - deploy`.

## 4. Scaricare il codice (deploy key in sola lettura)
Sul server, come utente `deploy`:
```bash
ssh-keygen -t ed25519 -N "" -f ~/.ssh/github_gestionale -C "server-davidegallogarage"
cat ~/.ssh/github_gestionale.pub
printf 'Host github.com\n  IdentityFile ~/.ssh/github_gestionale\n' >> ~/.ssh/config
```
Su GitHub › repository `gestionale-auto` › Settings › **Deploy keys** › Add deploy key: incolla la chiave pubblica, **senza** «Allow write access». Poi:
```bash
git clone git@github.com:stefanoiannazzo-private/gestionale-auto.git /opt/gestionale-auto
```

## 5. Configurare
```bash
cd /opt/gestionale-auto/deploy/docker
cp env.example .env
docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"   # → APP_KEY
openssl rand -base64 32 | tr -d '/+='    # → DB_PASSWORD
openssl rand -base64 32 | tr -d '/+='    # → DB_ROOT_PASSWORD
nano .env
```
Compilare `ACME_EMAIL`, `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD` e i dati SMTP. **Conservare `APP_KEY` e le password in un posto sicuro**: senza `APP_KEY` le sessioni e alcuni dati cifrati non si leggono più.

## 6. Avviare
```bash
docker compose up -d --build
docker compose ps        # app, worker, scheduler, web, db, backup: "running"
```
La prima costruzione richiede alcuni minuti. I certificati HTTPS vengono emessi al primo accesso.

## 7. Primo accesso COMETOWEB e creazione del rivenditore
```bash
docker compose exec app php artisan platform:create-superadmin tua-email@cometoweb.it --name="Nome Cognome"
```
La password viene chiesta e non compare a schermo. Poi su `https://admin.davidegallogarage.com/admin`:
1. **Nuovo tenant**: nome «Davide Gallo Garage», tipo dominio **personalizzato**, host `davidegallogarage.com`, email dell'amministratore (Davide). Parte il link di attivazione.
2. Nella scheda del tenant: aggiungi `www.davidegallogarage.com`, «Segna verificato» su entrambi i domini, `davidegallogarage.com` come principale, poi **Attiva**.
3. Davide attiva l'account dal link, entra su `/gestionale`, compila Impostazioni (dati, logo, testi privacy e cookie) e inserisce i veicoli.

## 8. Controlli
- `https://davidegallogarage.com` mostra il sito; `https://www.davidegallogarage.com` porta all'indirizzo senza www.
- Una richiesta dal sito arriva in «Richieste dal sito» e per email («Email inviata»).
- `docker compose logs worker --tail=50` senza errori.
- Il giorno dopo: un backup in `deploy/docker/backups/`.

## 9. Aggiornare
**Da GitHub (consigliato):** Actions › **deploy** › Run workflow, indicando ramo o tag. Il workflow esegue prima tutti i test, poi si collega al server, fa una copia di sicurezza e aggiorna. Una volta sola, configurare:
1. Sul server, come utente `deploy`, una chiave SSH usata solo da GitHub per entrare:
   ```bash
   ssh-keygen -t ed25519 -N "" -f ~/actions_key -C "github-actions"
   cat ~/actions_key.pub >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys
   cat ~/actions_key            # da copiare nel segreto DEPLOY_SSH_KEY, poi: rm ~/actions_key
   ssh-keyscan -t ed25519 localhost | sed "s/^localhost/IP-DEL-SERVER/"   # → DEPLOY_KNOWN_HOSTS
   ```
2. GitHub › Settings › Secrets and variables › Actions › New repository secret: `DEPLOY_HOST` (IP), `DEPLOY_USER` (`deploy`), `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`.
3. Facoltativo: Settings › Environments › `production` › Required reviewers, per approvare ogni rilascio.

**A mano dal server:**
```bash
cd /opt/gestionale-auto && git pull
cd deploy/docker && docker compose up -d --build
```
Le modifiche al database si applicano all'avvio di `app`. Prima di un aggiornamento importante: copia manuale (sezione 10).

**Tornare indietro:** `git checkout <versione precedente>` e di nuovo `docker compose up -d --build`. Se la versione annullata aveva modificato il database, ripristinare la copia presa prima dell'aggiornamento.

## 10. Copie di sicurezza
- Automatiche in `/opt/gestionale-auto/deploy/docker/backups/`: `db-*.sql.gz`, `files-*.tar.gz` (documenti e foto), `checksums-*.sha256`.
- **Scaricarle regolarmente fuori dal server**: `scp root@IP:/opt/gestionale-auto/deploy/docker/backups/* .`
- Copia manuale immediata: `docker compose restart backup` (ne esegue una subito).
- Ripristino (sostituisce i dati attuali, solo dopo aver deciso):
  ```bash
  docker compose stop app worker scheduler
  gunzip -c backups/db-AAAAMMGG-HHMM.sql.gz | docker compose exec -T db sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" gestionale_auto'
  docker compose run --rm -v "$PWD/backups:/backups" --entrypoint sh app -c 'tar -xzf /backups/files-AAAAMMGG-HHMM.tar.gz -C /var/www/html/storage/app'
  docker compose start app worker scheduler
  ```

## 11. Stesso server di RicettaQuadra
Due applicazioni non possono ascoltare entrambe sulle porte 80/443. Le strade possibili:
- **Server separato** (consigliato: nessuna modifica a RicettaQuadra).
- **Stesso server**: un solo Caddy deve ricevere il traffico e smistarlo per dominio. Serve una piccola configurazione dedicata, da preparare sul server reale, che tocca anche il `Caddyfile` di RicettaQuadra: si fa solo con l'autorizzazione esplicita del committente.
