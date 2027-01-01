#!/usr/bin/env sh
set -eu

PORT="${PORT:-80}"

# Configure Apache to listen on Vercel's PORT (default 80)
if [ "$PORT" != "80" ]; then
  sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
  sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
fi

# Ensure ephemeral writable runtime directories exist
mkdir -p /tmp/laravel-views \
  /var/www/html/storage/framework/cache/data \
  /var/www/html/storage/framework/sessions \
  /var/www/html/storage/framework/views \
  /var/www/html/storage/logs \
  /var/www/html/storage/app/public \
  /var/www/html/storage/app/private
chown -R www-data:www-data /tmp/laravel-views /var/www/html/storage /var/www/html/bootstrap/cache

# Run idempotent migrations automatically on startup when AUTO_MIGRATE=true and DB is configured
if [ "${AUTO_MIGRATE:-true}" = "true" ] && { [ -n "${DATABASE_URL:-}" ] || [ -n "${DB_URL:-}" ] || [ -n "${DB_HOST:-}" ]; }; then
  echo "[uptimewatch] Running database migrations..." >&2
  if ! php artisan migrate --force --no-interaction >&2; then
    echo "[uptimewatch] WARNING: Migration failed during startup; continuing to serve health endpoint." >&2
  fi
fi

# Optionally bootstrap initial administrator ONLY if zero users exist (never overwrites existing accounts)
if [ -n "${ADMIN_INITIAL_EMAIL:-}" ] && [ -n "${ADMIN_INITIAL_PASSWORD:-}" ]; then
  php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (App\Models\User::query()->count() === 0) {
        App\Models\User::query()->create([
            "name" => getenv("ADMIN_INITIAL_NAME") ?: "Administrator",
            "email" => strtolower(trim((string) getenv("ADMIN_INITIAL_EMAIL"))),
            "password" => Illuminate\Support\Facades\Hash::make((string) getenv("ADMIN_INITIAL_PASSWORD")),
        ]);
        fwrite(STDERR, "[uptimewatch] Provisioned initial administrator account.\n");
    }
  ' || true
fi

exec apache2-foreground
