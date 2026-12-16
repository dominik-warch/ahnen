#!/usr/bin/env bash
set -e

echo "🌳 ahnen entrypoint"

# Storage skeleton (the storage/ volume starts empty on first boot).
# storage/app/private/sources holds uploaded source files (PDFs, scans).
mkdir -p \
    /var/www/html/storage/logs \
    /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/app/private/sources \
    /var/www/html/storage/database \
    /var/www/html/bootstrap/cache

# Ensure the SQLite database file exists.
DB_FILE="${DB_DATABASE:-/var/www/html/storage/database/database.sqlite}"
mkdir -p "$(dirname "${DB_FILE}")"
[ -f "${DB_FILE}" ] || touch "${DB_FILE}"

echo "🔄 Running migrations..."
php artisan migrate --force

echo "⚡ Optimizing (config/route/view cache)..."
php artisan optimize

echo "✅ Ready. First admin: docker compose exec app php artisan make:filament-user"
