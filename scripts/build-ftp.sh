#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

npm run build

OUT="$ROOT/ftp-deploy"
rm -rf "$OUT"
mkdir -p "$OUT"
cp -R "$ROOT/dist/." "$OUT/"
cp "$ROOT/send-report.php" "$OUT/"
cp "$ROOT/config.example.php" "$OUT/"

if [[ -f "$ROOT/config.php" ]]; then
  cp "$ROOT/config.php" "$OUT/"
else
  echo "ATTENZIONE: config.php assente. Copia config.example.php → config.php e inserisci la API key."
fi

echo "Pacchetto FTP pronto in: $OUT"
echo "Carica tutto il contenuto di ftp-deploy/ nella root del sito sul server PHP."
