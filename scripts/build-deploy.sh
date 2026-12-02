#!/usr/bin/env bash
# Membuat paket zip untuk diunggah ke server toko.
# Isi paket: kode yang sudah di-commit (HEAD), vendor tanpa paket dev,
# dan aset front-end yang sudah di-build. File .env TIDAK ikut —
# buat .env di server dari .env.production.example.
#
# Pemakaian: scripts/build-deploy.sh [nama-file.zip]
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/smart-kasir-POS-deploy.zip}"
case "$OUT" in /*) ;; *) OUT="$PWD/$OUT" ;; esac
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

cd "$ROOT"
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "Peringatan: ada perubahan yang belum di-commit; paket hanya berisi commit terakhir ($(git rev-parse --short HEAD))." >&2
fi

echo "› Menyalin kode dari commit $(git rev-parse --short HEAD)"
git archive HEAD | tar -x -C "$STAGE"

echo "› Build aset front-end"
npm run build --silent >/dev/null
mkdir -p "$STAGE/public/build"
cp -R public/build/. "$STAGE/public/build/"

# Menu photos are kept out of git; ship the local copies for menu:attach-photos.
if compgen -G "resources/menu-photos/*.jpg" >/dev/null; then
    echo "› Menyalin foto menu ($(ls resources/menu-photos/*.jpg | wc -l | tr -d ' ') file)"
    mkdir -p "$STAGE/resources/menu-photos"
    cp resources/menu-photos/*.jpg "$STAGE/resources/menu-photos/"
else
    echo "Peringatan: resources/menu-photos kosong; paket dibuat tanpa foto menu." >&2
fi

echo "› Install vendor tanpa paket dev"
composer install --working-dir="$STAGE" --no-dev --optimize-autoloader --no-interaction --quiet

# Hal yang tidak dibutuhkan atau tidak boleh ada di server.
rm -rf "$STAGE/tests" "$STAGE/.phpunit.result.cache" "$STAGE/phpunit.xml" "$STAGE/Review_Smart_Kasir.docx"
find "$STAGE" -maxdepth 1 -name '.env*' ! -name '.env.example' ! -name '.env.production.example' -exec rm -f {} +

if find "$STAGE" -name '.env' | grep -q .; then
    echo "Gagal: file .env ditemukan di paket." >&2
    exit 1
fi

rm -f "$OUT"
(cd "$STAGE" && zip -qr "$OUT" .)
echo "✔ Paket dibuat: $OUT ($(du -h "$OUT" | cut -f1))"
echo "  Di server: salin .env.production.example → .env, isi, lalu jalankan"
echo "  php artisan key:generate && php artisan migrate --force && php artisan db:seed --force && php artisan storage:link && php artisan app:preflight"
echo "  Foto menu bawaan (opsional, aman diulang): php artisan menu:attach-photos --dry-run, lalu tanpa --dry-run"
