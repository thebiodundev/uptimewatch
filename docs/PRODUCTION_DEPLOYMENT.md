# Production Deployment Guide

This guide describes how to deploy **UptimeWatch** safely to a Linux VPS (Ubuntu/Debian with Nginx/Caddy, PHP-FPM 8.3+, MySQL 8.0+, and Supervisor/systemd) or a compatible cPanel/WHM host.

---

## 1. Server Requirements

- **OS:** Linux (Ubuntu 22.04/24.04 LTS or Debian 12 recommended)
- **PHP:** 8.3+ with `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `curl`, `dom`, `gd`, `zlib`
- **Database:** MySQL 8.0+ (listening on `127.0.0.1:3306` only)
- **Node.js:** 22+ (for building the React production bundle during deployment)
- **Process Supervision:** `systemd` or `supervisor` (for queue workers) + system `cron` (for the Laravel scheduler)
- **TLS:** Valid HTTPS certificate (Let's Encrypt / Caddy / Certbot)

---

## 2. Production Environment Configuration

1. Copy the production template on the server:
   ```bash
   cd /var/www/uptimewatch/backend
   cp .env.production.example .env
   chmod 600 .env
   ```
2. Populate real production values in `backend/.env`:
   - `APP_ENV=production` and `APP_DEBUG=false`
   - `APP_URL=https://status.yourdomain.com` and `FRONTEND_URL=https://status.yourdomain.com`
   - Dedicated MySQL user (`DB_USERNAME=uptimewatch_user`, strong `DB_PASSWORD`)
   - `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_DOMAIN=status.yourdomain.com` (database sessions are required for active session listing and remote session revocation; keep NTP time sync active for RFC 6238 TOTP MFA)
   - `SANCTUM_STATEFUL_DOMAINS=status.yourdomain.com`
   - `CORS_ALLOWED_ORIGINS=https://status.yourdomain.com`
   - `QUEUE_CONNECTION=database`, `CACHE_STORE=database`
   - Optional SMTP (`MAIL_*`) and Telegram (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`) secrets
   - Optional `REPORT_TIMEZONE=UTC` and `STATUS_PAGE_DEGRADED_THRESHOLD_MS=2000`
3. Frontend environment (`frontend/.env.production`):
   ```env
   VITE_API_BASE_URL=/api/v1
   ```
   > **Security check:** Never place any secret key, SMTP password, Telegram token, or DB password in `frontend/.env*`. Anything prefixed with `VITE_` is embedded directly into the public JavaScript bundle.

---

## 3. Recommended Deployment Sequence

### Initial Server Provisioning (First Deploy Only)

```bash
# 1. Backend dependencies & key generation
cd /var/www/uptimewatch/backend
composer install --no-dev --optimize-autoloader
php artisan key:generate          # ONLY on initial setup! Never rotate without re-encrypting sessions.
php artisan migrate --force
php artisan storage:link
php artisan uptimewatch:create-admin

# 2. Warm Laravel caches
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 3. Build frontend static assets
cd /var/www/uptimewatch/frontend
npm ci
npm run build
```

### Subsequent Releases (Zero-Reset Upgrades)

```bash
cd /var/www/uptimewatch/backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart

cd /var/www/uptimewatch/frontend
npm ci
npm run build
```

---

## 4. Web Server Reverse Proxy (Nginx Example)

Serve the compiled React SPA from `frontend/dist` and proxy `/api/*` and `/sanctum/*` to Laravel PHP-FPM (`backend/public`):

```nginx
server {
    listen 443 ssl http2;
    server_name status.yourdomain.com;

    root /var/www/uptimewatch/frontend/dist;
    index index.html;

    # Disable access logging on opaque heartbeat tokens so secrets are never written to plain-text logs
    location ^~ /api/v1/heartbeat/ {
        access_log off;
        try_files $uri /index.php?$query_string;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/uptimewatch/backend/public/index.php;
    }

    # Proxy Laravel API & Sanctum CSRF routes
    location ~ ^/(api|sanctum)/ {
        try_files $uri /index.php?$query_string;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/uptimewatch/backend/public/index.php;
    }

    # React Router SPA fallback (supports /dashboard, /status/:slug, etc.)
    location / {
        try_files $uri $uri/ /index.html;
    }
}
```

Ensure `backend/storage/app/private/` and `backend/.env` are strictly outside the web document root.

---

## 5. Scheduler & Queue Worker Supervision

1. **Cron Scheduler (every minute):**
   ```cron
   * * * * * cd /var/www/uptimewatch/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
2. **Supervisor Queue Worker (`/etc/supervisor/conf.d/uptimewatch-worker.conf`):**
   ```ini
   [program:uptimewatch-worker]
   process_name=%(program_name)s_%(process_num)02d
   command=/usr/bin/php /var/www/uptimewatch/backend/artisan queue:work database --sleep=3 --tries=3 --backoff=10 --max-time=3600 --timeout=60 --memory=256
   autostart=true
   autorestart=true
   stopasgroup=true
   killasgroup=true
   user=www-data
   numprocs=2
   redirect_stderr=true
   stdout_logfile=/var/www/uptimewatch/backend/storage/logs/worker.log
   ```
   Apply with:
   ```bash
   sudo supervisorctl reread
   sudo supervisorctl update
   sudo supervisorctl start uptimewatch-worker:*
   ```

---

## 6. Operational Health Monitoring

- **Liveness probe (`GET /api/v1/health`):** Confirms PHP/Laravel responds (`200 OK`, `{"status":"ok","application":"UptimeWatch","version":"1.0.0"}`). Use for load balancer / container liveness checks.
- **Readiness probe (`GET /api/v1/health/ready`):** Verifies database connectivity (`SELECT 1`), queue table availability, and scheduler heartbeat (`uptimewatch:dispatch-checks` within 3 minutes). Returns `200` (`ok` or `degraded` if scheduler heartbeat is stale) and `503 Service Unavailable` (`unhealthy`) when database or queue storage is unreachable.

---

## 7. Troubleshooting

- **Readiness reports `scheduler: stale` or `not_started`:** Verify cron is active (`crontab -l`) and check `php artisan schedule:list`.
- **Session login fails with 419 CSRF mismatch:** Verify `SESSION_SECURE_COOKIE=true` matches HTTPS, `SANCTUM_STATEFUL_DOMAINS` includes the exact browser host, and `php artisan config:cache` was re-run after editing `.env`.
- **Queue jobs stuck in `jobs` table:** Check `sudo supervisorctl status uptimewatch-worker:*`, `php artisan queue:failed`, and `backend/storage/logs/worker.log`.
- **Stage 12 Advanced Monitoring (SSL / RDAP / DNS / Content):** Ensure the existing minute-level `schedule:run` cron job and `queue:work database` supervisor workers are active so `uptimewatch:dispatch-advanced-checks` runs reliably. Outbound TCP port `443` (HTTPS/TLS & RDAP) and UDP/TCP port `53` (DNS) must be allowed from the worker host; outbound private/RFC1918/metadata networks remain blocked at the application layer via `MonitorUrlValidator`. See [Advanced Monitoring Guide](ADVANCED_MONITORING.md).
