#!/usr/bin/env bash
# Backup di database e file privati (documenti, foto, loghi). Legge le credenziali dal .env, non le stampa.
# Uso: deploy/backup.sh [cartella_destinazione]   (default: ../shared/backups)
set -euo pipefail
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
DEST="${1:-$APP_DIR/../shared/backups}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"
mkdir -p "$DEST"
umask 077

env_get() { grep -E "^$1=" "$APP_DIR/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_NAME="$(env_get DB_DATABASE)"
DB_USER="$(env_get DB_USERNAME)"; export MYSQL_PWD="$(env_get DB_PASSWORD)"

DB_FILE="$DEST/db-$STAMP.sql.gz"
FILES_FILE="$DEST/files-$STAMP.tar.gz"
mysqldump --single-transaction --routines --triggers --no-tablespaces -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USER" "$DB_NAME" | gzip -9 > "$DB_FILE"
tar -czf "$FILES_FILE" -C "$APP_DIR/storage/app" private
( cd "$DEST" && sha256sum "$(basename "$DB_FILE")" "$(basename "$FILES_FILE")" > "checksums-$STAMP.sha256" )

find "$DEST" -type f \( -name 'db-*' -o -name 'files-*' -o -name 'checksums-*' \) -mtime +"$KEEP_DAYS" -delete
echo "$(date -Is) backup completato: $STAMP"
# Copia fuori dal server: da configurare con la destinazione scelta (non inclusa, potrebbe essere a pagamento).
