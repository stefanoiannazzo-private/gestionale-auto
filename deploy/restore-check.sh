#!/usr/bin/env bash
# Prova di ripristino NON distruttiva: carica un backup in un database temporaneo e ne verifica il contenuto.
# Uso: deploy/restore-check.sh <cartella_backup> <STAMP>
# Non tocca il database di produzione né i file in uso.
set -euo pipefail
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
DIR="$1"; STAMP="$2"
cd "$DIR" && sha256sum -c "checksums-$STAMP.sha256"

env_get() { grep -E "^$1=" "$APP_DIR/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_USER="$(env_get DB_USERNAME)"
export MYSQL_PWD="$(env_get DB_PASSWORD)"
TMP_DB="restore_check_${STAMP//-/_}"
M=(mysql -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USER")

"${M[@]}" -e "CREATE DATABASE \`$TMP_DB\`"
trap '"${M[@]}" -e "DROP DATABASE IF EXISTS \`$TMP_DB\`"' EXIT
gunzip -c "$DIR/db-$STAMP.sql.gz" | "${M[@]}" "$TMP_DB"
for t in tenants users stock_entries sales documents publications; do
  printf '%-16s %s righe\n' "$t" "$("${M[@]}" -N -e "SELECT COUNT(*) FROM \`$TMP_DB\`.\`$t\`")"
done
FILES=$(tar -tzf "$DIR/files-$STAMP.tar.gz" | grep -vc '/$' || true)
DOCS=$("${M[@]}" -N -e "SELECT COUNT(*) FROM \`$TMP_DB\`.documents")
echo "file privati nell'archivio: $FILES (documenti registrati: $DOCS, più foto e varianti)"
echo "Prova di ripristino riuscita per $STAMP. Il database temporaneo viene eliminato."
