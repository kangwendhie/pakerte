#!/bin/sh
# Membuat paket instalasi siap unggah: dist/pakerte-v<versi>.zip
set -e
cd "$(dirname "$0")/.."
VERSION=$(php -r 'require "app/bootstrap.php"; echo APP_VERSION;' 2>/dev/null || sed -n "s/.*APP_VERSION', '\([^']*\)'.*/\1/p" app/bootstrap.php)
NAME="pakerte-v$VERSION"
OUT="dist/$NAME"
rm -rf "$OUT" "dist/$NAME.zip"
mkdir -p "$OUT/data" "$OUT/scripts"

cp -r app public "$OUT/"
cp index.php .htaccess config.sample.php jalankan.sh jalankan.bat README.md PANDUAN-INSTALASI.md "$OUT/"
cp data/.htaccess "$OUT/data/"
: > "$OUT/data/.gitkeep"
cp scripts/.htaccess scripts/demo.php scripts/reset-password.php "$OUT/scripts/"
chmod +x "$OUT/jalankan.sh"
chmod 775 "$OUT/data"

# Pastikan tidak ada database/konfigurasi lokal yang ikut terbawa.
find "$OUT" \( -name '*.sqlite*' -o -name 'config.php' -o -name '.DS_Store' \) -delete

for f in $(find "$OUT" -name '*.php'); do php -l "$f" >/dev/null; done

(cd dist && zip -qr9 "$NAME.zip" "$NAME")
rm -rf "$OUT"
echo "Paket dibuat: dist/$NAME.zip ($(du -h "dist/$NAME.zip" | cut -f1))"
