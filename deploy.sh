#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Script Deploy Laravel (Audio Statistik) - cPanel BPS
# Penggunaan:
#   ./deploy.sh                  # otomatis pakai remote git.bps.go.id (atau origin) & branch main
#   ./deploy.sh origin main      # tentukan remote & branch secara manual
# ==============================================================================

cd "$(dirname "$0")"

# Tambahkan path Composer lokal ($HOME/bin) & Node.js 22 bawaan cPanel
export PATH="$HOME/bin:/opt/cpanel/ea-nodejs22/bin:/opt/alt/alt-nodejs22/root/usr/bin:$PATH"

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

# Pastikan Composer tersedia (pasang ke ~/bin/composer jika belum ada)
if ! command -v composer >/dev/null 2>&1; then
    echo "==> Composer belum ada, memasang ke $HOME/bin/composer..."
    mkdir -p "$HOME/bin"
    curl -fsSL https://getcomposer.org/installer -o composer-setup.php
    php -d allow_url_fopen=1 composer-setup.php --install-dir="$HOME/bin" --filename=composer
    rm -f composer-setup.php
fi

# 1. Aktifkan maintenance mode
echo "==> Mengaktifkan maintenance mode..."
php artisan down --retry=60
IN_MAINTENANCE=true

# 2. Tarik perubahan terbaru dari Git
echo "==> Menarik perubahan dari Git (${REMOTE}/${BRANCH})..."
git fetch "$REMOTE" "$BRANCH"
git pull --ff-only "$REMOTE" "$BRANCH"

# 3. Install/update dependency PHP (production)
echo "==> Menjalankan composer install..."
COMPOSER_BIN="$(command -v composer)"
COMPOSER_MEMORY_LIMIT=-1 php -d allow_url_fopen=1 "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction

# 4. Build aset frontend (Vite / Tailwind) memakai Node.js 22 cPanel
if command -v npm >/dev/null 2>&1; then
    echo "==> Install dependency Node ($(node -v)) & build aset..."
    npm ci --no-audit --no-fund
    npm run build
else
    echo "PERINGATAN: npm tidak ditemukan di PATH, melewati build aset frontend."
fi

# 5. Jalankan migrasi database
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
