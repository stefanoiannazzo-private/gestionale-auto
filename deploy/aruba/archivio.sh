#!/usr/bin/env bash
# Crea l'archivio del rilascio per _installa.php a partire dalla cartella prodotta da package.sh.
# Struttura: laravel/ (applicazione) e public/ (file della radice del sito).
# Uso: deploy/aruba/archivio.sh <cartella-pacchetto> <file.zip>
set -euo pipefail
PKG="$(cd "${1:?Cartella del pacchetto}" && pwd)"
ZIP="$(realpath -m "${2:?File zip di destinazione}")"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/public"
ln -s "$PKG/laravel" "$STAGE/laravel"
( cd "$PKG" && for f in $(ls -A); do [ "$f" = laravel ] || ln -s "$PKG/$f" "$STAGE/public/$f"; done )
rm -f "$ZIP"
( cd "$STAGE" && zip -qr -9 "$ZIP" laravel/ public/ )
echo "Archivio pronto: $ZIP ($(du -h "$ZIP" | cut -f1))"
