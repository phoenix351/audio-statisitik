#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Script Deploy Laravel (Audio Statistik) - cPanel BPS
# Penggunaan:
#   ./deploy.sh                  # otomatis pakai remote git.bps.go.id (atau origin) & branch main
#   ./deploy.sh origin main      # tentukan remote & branch secara manual
# ==============================================================================

cd "$(dirname "$0")"

if [ $# -ge 1 ]; then
    REMOTE="$1"
else
    REMOTE="$(git remote -v | awk '/git\.bps\.go\.id/ {print $1; exit}')"
    REMOTE="${REMOTE:-origin}"
fi
BRANCH="${2:-main}"

IN_MAINTENANCE=false
cleanup() {
    if [ "$IN_MAINTENANCE" = true ]; then
        echo "==> Mengembalikan aplikasi dari mode maintenance..."
        php artisan up || true
    fi
}
trap cleanup EXIT

echo "==> Mulai deploy dari ${REMOTE}/${BRANCH}..."

# 1. Aktifkan maintenance mode
echo "==> Mengaktifkan maintenance mode..."
php artisan down --retry=60
IN_MAINTENANCE=true

# 2. Tarik perubahan terbaru dari Git
echo "==> Menarik perubahan dari Git (${REMOTE}/${BRANCH})..."
git fetch "$REMOTE" "$BRANCH"
git pull --ff-only "$REMOTE" "$BRANCH"

# 3. Ambil vendor/ & public/build/ dari branch deploy-bundle (dibuat dari lokal)
BUNDLE_FILE="deploy-bundle.tar.gz"
echo "==> Mengambil bundle vendor + public/build dari ${REMOTE}/deploy-bundle..."
git fetch "$REMOTE" deploy-bundle
if ! git show "${REMOTE}/deploy-bundle:${BUNDLE_FILE}" > "$BUNDLE_FILE"; then
    rm -f "$BUNDLE_FILE"
    echo "GAGAL: Bundle ${BUNDLE_FILE} tidak ditemukan di ${REMOTE}/deploy-bundle. Jalankan deploy-local.ps1 dari lokal terlebih dahulu."
    exit 1
fi
rm -rf public/build
tar -xzf "$BUNDLE_FILE"
rm -f "$BUNDLE_FILE"
echo "==> Bundle berhasil diekstrak."

# 4. Jalankan migrasi database
echo "==> Menjalankan migrasi database..."
php artisan migrate --force

# 6. Pastikan storage symlink tersedia
if [ ! -L public/storage ]; then
    echo "==> Membuat storage symlink..."
    php artisan storage:link
fi

# 7. Bersihkan & rebuild cache Laravel (config, routes, views, events)
echo "==> Membersihkan dan mengoptimalkan cache Laravel..."
php artisan optimize:clear
php artisan optimize

# 8. Restart queue worker agar memuat kode terbaru
echo "==> Merestart queue worker..."
php artisan queue:restart

# 9. Nonaktifkan maintenance mode
echo "==> Menonaktifkan maintenance mode..."
php artisan up
IN_MAINTENANCE=false

echo "==> Deploy selesai dengan sukses!"
