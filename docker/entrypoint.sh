#!/bin/sh
set -e

cd /var/www/html

mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data \
    storage/app/public storage/logs bootstrap/cache /run/nginx

# Paket pengembangan (pint, faker, phpunit, dll.) tidak dipasang di produksi.
if [ -f "composer.json" ] && [ ! -d "vendor" ]; then
    echo "Installing composer dependencies..."
    composer install --no-interaction --no-scripts --prefer-dist --optimize-autoloader --no-dev
fi

# .env produksi: salin dari contoh produksi bila ada. Isi kata sandi basis data dan kata sandi awal Admin/HRD
# SEBELUM menjalankan docker compose (lihat README, bagian "Deploy produksi").
if [ ! -f ".env" ]; then
    if [ -f ".env.production.example" ]; then
        echo "Creating .env from .env.production.example..."
        cp .env.production.example .env
    else
        echo "Creating .env from .env.example..."
        cp .env.example .env
    fi
fi

env_replace() {
    local key="$1" value="$2"
    if grep -q "^${key}=" .env; then
        sed -i "s|^${key}=.*|${key}=${value}|" .env
    else
        echo "${key}=${value}" >> .env
    fi
}

# Nilai basis data hanya ditimpa bila dikirim lewat lingkungan kontainer (docker-compose.yml meneruskannya dari .env).
# Tidak ada lagi kata sandi bawaan.
env_replace DB_CONNECTION mysql
env_replace DB_HOST "${DB_HOST:-mysql}"
env_replace DB_PORT "${DB_PORT:-3306}"
if [ -n "${DB_DATABASE:-}" ]; then env_replace DB_DATABASE "${DB_DATABASE}"; fi
if [ -n "${DB_USERNAME:-}" ]; then env_replace DB_USERNAME "${DB_USERNAME}"; fi
if [ -n "${DB_PASSWORD:-}" ]; then env_replace DB_PASSWORD "${DB_PASSWORD}"; fi

if ! grep -q "APP_KEY=base64:" .env; then
    echo "Generating application key..."
    php artisan key:generate --force
fi

if grep -q "APP_ENV=local" .env; then
    php artisan config:clear 2>/dev/null || true
    php artisan route:clear 2>/dev/null || true
    php artisan view:clear 2>/dev/null || true
else
    php artisan config:cache 2>/dev/null || true
    php artisan route:cache 2>/dev/null || true
    php artisan view:cache 2>/dev/null || true
fi

# Migrasi dari nol memakan sekitar 3 menit (data wilayah 91.599 baris). Galat ditampilkan, dan percobaan dibatasi
# supaya kesalahan konfigurasi (mis. INITIAL_ADMIN_PASSWORD kosong) tidak berputar selamanya tanpa pesan.
echo "Running migrations..."
attempt=0
until php artisan migrate --force; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 30 ]; then
        echo "Migration gagal setelah ${attempt} percobaan. Periksa pesan galat di atas dan isi .env." >&2
        exit 1
    fi
    echo "Migration belum berhasil; mencoba lagi dalam 2 detik (percobaan ${attempt}/30)..."
    sleep 2
done

php artisan storage:link --force 2>/dev/null || true

chown -R appuser:appuser storage bootstrap/cache /run/nginx 2>/dev/null || true
chmod -R 775 storage bootstrap/cache 2>/dev/null || true

echo "KlikAbsen ready."
exec "$@"
