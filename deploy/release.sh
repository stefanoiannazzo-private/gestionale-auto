#!/usr/bin/env bash
# Rilascio a cartelle versionate con passaggio atomico del link «current» e rollback.
#   deploy/release.sh deploy <git-ref>   prepara e attiva una nuova release
#   deploy/release.sh rollback           torna alla release precedente (codice; vedi docs/MESSA_ONLINE.md per il database)
# Da eseguire sul server come utente dell'applicazione. Non va mai eseguito senza autorizzazione.
set -euo pipefail
BASE="${DEPLOY_BASE:-/var/www/gestionale-auto}"
REPO="${DEPLOY_REPO:?Imposta DEPLOY_REPO con l\'URL del repository}"
KEEP=5

activate() { ln -sfn "$1" "$BASE/current.tmp" && mv -Tf "$BASE/current.tmp" "$BASE/current"; }

case "${1:-}" in
  deploy)
    REF="${2:?Indica il tag o il commit da rilasciare}"
    REL="$BASE/releases/$(date +%Y%m%d%H%M%S)"
    git clone --quiet "$REPO" "$REL" && git -C "$REL" checkout --quiet "$REF"
    ln -s "$BASE/shared/.env" "$REL/.env"
    rm -rf "$REL/storage" && ln -s "$BASE/shared/storage" "$REL/storage"
    cd "$REL"
    composer install --no-dev --optimize-autoloader --no-interaction --quiet
    npm ci --silent && npm run build --silent && rm -rf node_modules
    deploy/backup.sh "$BASE/shared/backups"   # backup prima delle migrazioni: base del rollback del database
    php artisan down --retry=30 || true
    php artisan migrate --force
    php artisan config:cache && php artisan route:cache && php artisan view:cache
    activate "$REL"
    php artisan queue:restart
    php artisan up
    ls -1dt "$BASE"/releases/* | tail -n +$((KEEP + 1)) | xargs -r rm -rf
    echo "Rilasciata $REF in $REL"
    ;;
  rollback)
    CUR="$(readlink -f "$BASE/current")"
    PREV="$(ls -1dt "$BASE"/releases/* | grep -vx "$CUR" | head -1)"
    [ -n "$PREV" ] || { echo "Nessuna release precedente"; exit 1; }
    activate "$PREV"
    cd "$PREV" && php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan queue:restart
    echo "Rollback del codice a $PREV. Se la release annullata aveva migrazioni, ripristinare il backup preso prima del rilascio."
    ;;
  *) echo "Uso: $0 deploy <git-ref> | rollback"; exit 1 ;;
esac
