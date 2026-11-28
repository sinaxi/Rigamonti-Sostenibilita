#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

npm run build

OUT="$ROOT/ftp-deploy"
rm -rf "$OUT"
mkdir -p "$OUT"
cp -R "$ROOT/dist/." "$OUT/"

# PHP handlers (invio.php = endpoint principale anti-WAF; send-report.php alias)
cp "$ROOT/invio.php" "$OUT/"
cp "$ROOT/send-report.php" "$OUT/"
cp "$ROOT/config.example.php" "$OUT/"

if [[ -f "$ROOT/config.php" ]]; then
  cp "$ROOT/config.php" "$OUT/"
else
  echo "ATTENZIONE: config.php assente. Copia config.example.php → config.php e inserisci la API key."
fi

# Copia anche il JS con nome stabile (oltre all'hash Vite)
if compgen -G "$OUT/assets/index-*.js" > /dev/null; then
  cp "$OUT"/assets/index-*.js "$OUT/assets/report.js"
fi

echo "Pacchetto FTP pronto in: $OUT"
echo "Carica TUTTO il contenuto di ftp-deploy/ (inclusa cartella assets/) nella root del sito."
ls -la "$OUT"
ls -la "$OUT/assets" 2>/dev/null || true
