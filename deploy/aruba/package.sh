#!/usr/bin/env bash
# Prepara la cartella da caricare via FTP su un hosting condiviso (Aruba Hosting Linux).
# Prerequisiti: composer install --no-dev e npm run build già eseguiti nella radice del repository.
# Uso: deploy/aruba/package.sh <cartella-destinazione>
set -euo pipefail
SRC="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="${1:?Indica la cartella di destinazione}"
[ -f "$SRC/public/build/manifest.json" ] || { echo "Manca public/build: esegui npm run build"; exit 1; }
[ -d "$SRC/vendor" ] || { echo "Manca vendor: esegui composer install --no-dev"; exit 1; }

rm -rf "$OUT" && mkdir -p "$OUT/laravel"
# Applicazione (senza test, sorgenti frontend, dati locali, segreti)
tar -C "$SRC" -cf - \
  --exclude='./.git' --exclude='./.github' --exclude='./node_modules' --exclude='./tests' --exclude='./public' \
  --exclude='./deploy' --exclude='./docs' --exclude='./.env' --exclude='./.env.*' \
  --exclude='./storage/app/private/*' --exclude='./storage/app/public/*' --exclude='./storage/logs/*' \
  --exclude='./storage/framework/cache/data/*' --exclude='./storage/framework/sessions/*' --exclude='./storage/framework/views/*' \
  --exclude='./bootstrap/cache/*.php' --exclude='./resources/js' --exclude='./resources/css' \
  . | tar -C "$OUT/laravel" -xf -
mkdir -p "$OUT/laravel/storage/app/private" "$OUT/laravel/storage/framework/cache/data" "$OUT/laravel/storage/framework/sessions" \
  "$OUT/laravel/storage/framework/views" "$OUT/laravel/storage/logs" "$OUT/laravel/bootstrap/cache"
cp "$SRC/deploy/aruba/htaccess-deny" "$OUT/laravel/.htaccess"
# Meno file da caricare via FTP: niente repository git né campioni nelle dipendenze
find "$OUT/laravel/vendor" -name .git -type d -prune -exec rm -rf {} +
rm -rf "$OUT/laravel/vendor/smalot/pdfparser/samples"

# Cartella pubblica alla radice
cp -R "$SRC/public/." "$OUT/"
rm -f "$OUT/index.php" "$OUT/.htaccess" "$OUT/hot"
cp "$SRC/deploy/aruba/index.php" "$OUT/index.php"
cp "$SRC/deploy/aruba/htaccess-root" "$OUT/.htaccess"
cp "$SRC/deploy/aruba/user.ini" "$OUT/.user.ini"
cp "$SRC/deploy/aruba/installa.php" "$OUT/_installa.php"

echo "Pacchetto pronto in $OUT ($(du -sh "$OUT" | cut -f1))"
