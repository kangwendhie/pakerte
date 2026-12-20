#!/bin/sh
# Menjalankan PakRT di komputer sendiri (Linux/macOS). Butuh PHP 8.1+.
cd "$(dirname "$0")"
PORT="${1:-8000}"
echo "PakRT berjalan di http://localhost:$PORT  (tekan Ctrl+C untuk berhenti)"
php -S "0.0.0.0:$PORT" -t public
