# Local Development & Operations Guide

This guide covers local setup, Email (SMTP) configuration, Telegram bot setup, queue workers, scheduler execution, and production deployment for **UptimeWatch**.

## Prerequisites

- **PHP** 8.3+ (with `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `curl`)
- **Composer** 2.x
- **Node.js** 22+ and **npm**
- **MySQL** 8.0+ running on `127.0.0.1:3306`

On macOS with Homebrew, ensure `/opt/homebrew/bin` is on your `PATH`.

---

## 1. MySQL Setup

Start MySQL if it is not already running:

```bash
brew services start mysql
```

Create the `uptimewatch` database if it does not yet exist:

```bash
mysql -h 127.0.0.1 -P 3306 -u root -e "CREATE DATABASE IF NOT EXISTS uptimewatch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

If your local MySQL account uses a password or dedicated user, set `DB_USERNAME` and `DB_PASSWORD` in `backend/.env`. Never commit `backend/.env`.

---

## 2. Backend & Frontend Initial Setup

### Backend (`backend/`)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan uptimewatch:create-admin
```

Verify core entries in `backend/.env`:

```env
APP_NAME=UptimeWatch
APP_VERSION=1.0.0
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=uptimewatch
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database

SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173,localhost,127.0.0.1
CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173
```

### Frontend (`frontend/`)

```bash
cd frontend
npm install
cp .env.example .env
```

`frontend/.env` should contain:

```env
VITE_API_BASE_URL=/api/v1
```

---

## 3. Running Locally (4 Terminals)

Start all four processes in separate terminals for full monitoring and queued notification delivery:

**Terminal 1 — Laravel API Server (port `8000`)**
```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

**Terminal 2 — Vite Frontend Dev Server (port `5173`)**
```bash
cd frontend
npm run dev
```

**Terminal 3 — Laravel Database Queue Worker (runs monitoring checks + Email/Telegram alerts)**
```bash
cd backend
php artisan queue:work database --sleep=3 --tries=3 --backoff=10 --timeout=60
```

**Terminal 4 — Laravel Scheduler (runs `uptimewatch:dispatch-checks` and `uptimewatch:check-heartbeats` every minute)**
```bash
cd backend
php artisan schedule:work
```

See [docs/HEARTBEAT_MONITORING.md](HEARTBEAT_MONITORING.md) for external cron, PHP, Laravel, Node.js, and Python heartbeat integration examples, and [docs/ACCOUNT_SECURITY.md](ACCOUNT_SECURITY.md) for TOTP MFA setup, recovery codes, active session management, and security notifications.

> **Important:** Whenever you change mail or Telegram environment variables in `backend/.env`, run `php artisan config:clear` and restart the queue worker (`php artisan queue:restart` or Ctrl+C and re-run `queue:work`). Queue workers hold configuration in memory across jobs.

---

## 4. Email (SMTP) Notification Setup

UptimeWatch uses Laravel Mail over standard SMTP configured strictly in `backend/.env`. SMTP passwords are never stored in the database or returned by the API.

Update `backend/.env` with your SMTP provider settings (for example Mailgun, Postmark, Amazon SES, Brevo, or your VPS mail server):

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=alerts@yourdomain.com
MAIL_FROM_NAME="UptimeWatch"

# Used to build dashboard links inside DOWN and RECOVERY emails
FRONTEND_URL=https://status.yourdomain.com
```

For local development without an external SMTP relay, keep `MAIL_MAILER=log` (the default) so outgoing test and incident emails are written to `backend/storage/logs/laravel.log`, or point `MAIL_HOST` / `MAIL_PORT` at a local trap server such as Mailpit (`127.0.0.1:1025`).

After updating `backend/.env`:
1. Run `php artisan config:clear`.
2. Restart the queue worker (`php artisan queue:restart`).
3. Open **Notifications** in UptimeWatch, enter your administrator recipient email, enable **Email Notifications**, click **Save Notification Settings**, and click **Send Test Email**.

---

## 5. Telegram Bot Notification Setup

Telegram bot tokens are strictly server-side environment secrets and are never requested in the browser UI.

1. **Create a bot with BotFather:** Open Telegram, message `@BotFather`, send `/newbot`, and follow the prompts to choose a display name and username ending in `bot`.
2. **Copy the bot token:** BotFather replies with a token formatted like `123456789:ABCdef...`. Keep it secret.
3. **Start your bot and find your Chat ID:**
   - Open your new bot in Telegram and send it `/start` (or any message).
   - Visit `https://api.telegram.org/bot<YOUR_BOT_TOKEN>/getUpdates` (or run `curl -s "https://api.telegram.org/bot<YOUR_BOT_TOKEN>/getUpdates"`) and copy the numeric `"chat": {"id": ...}` value (a positive number for personal chats, or a negative `-100...` ID for groups/channels).
4. **Configure `backend/.env`:**
   ```env
   TELEGRAM_BOT_TOKEN=your-botfather-token-here
   TELEGRAM_CHAT_ID=your-numeric-chat-id
   ```
5. **Clear config and restart the queue worker:**
   ```bash
   cd backend
   php artisan config:clear
   php artisan queue:restart
   ```
6. **Enable and test in UptimeWatch:** Open **Notifications**, confirm the badge displays **Bot token configured on server**, verify your Chat ID, enable **Telegram Bot Alerts**, save settings, and click **Send Test Telegram**.

---

## 6. Queue Retries, Failed Jobs & Log Interpretation

### Retry & Backoff Behavior
- Both Email and Telegram delivery jobs run asynchronously on the `database` queue with `WithoutOverlapping` protection per log entry.
- Retry count (`max_retry_attempts`, default `3`, range `1–5`) and initial backoff (`retry_backoff_seconds`, default `30s`, range `10–600s`) are configurable in **Notifications**. Backoff increases exponentially (`base`, `base × 2`, `base × 4`, ...).
- Permanent Telegram API errors (`400 Bad Request`, `401 Unauthorized`, `403 Forbidden`, `404 Not Found`) are immediately marked `failed` without retrying. Transient errors (`429 Too Many Requests`, `5xx`, SMTP/network timeouts) retry automatically.

### Notification Log Statuses
- **Pending:** Log record was created and queued; awaiting worker execution or scheduled retry after a transient error.
- **Sent:** Provider confirmed delivery (`Mail::send()` succeeded or Telegram returned HTTP 2xx with `ok: true` and `result.message_id`). `sent_at` records the confirmation timestamp.
- **Failed:** All retry attempts were exhausted or a permanent provider error occurred. Inspect the sanitized `error_message` column (secrets and tokens are automatically redacted).

### Queue Maintenance Commands

```bash
cd backend
php artisan queue:failed        # List failed monitoring & notification jobs
php artisan queue:retry all     # Retry failed jobs
php artisan queue:flush         # Clear resolved failed jobs
php artisan queue:restart       # Gracefully restart running workers after .env/code changes
php artisan schedule:list       # Inspect scheduled monitoring commands
```

---

## 7. Production Deployment (Linux VPS / cPanel & WHM)

Do **not** rely on `php artisan serve` or `php artisan schedule:work` in production.

1. **Cron Scheduler (every minute)** — configure via `crontab -e` or cPanel Cron Jobs:
   ```cron
   * * * * * cd /path/to/uptimewatch/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
2. **Supervised Queue Worker (`systemd` or `supervisor`)**:
   ```ini
   [program:uptimewatch-worker]
   command=/usr/bin/php /path/to/uptimewatch/backend/artisan queue:work database --sleep=3 --tries=3 --backoff=10 --max-time=3600 --timeout=60
   autostart=true
   autorestart=true
   numprocs=2
   redirect_stderr=true
   stdout_logfile=/path/to/uptimewatch/backend/storage/logs/worker.log
   ```
   On shared/cPanel hosts without `supervisor`, run a guarded cron worker (`queue:work database --stop-when-empty --max-time=55`) every minute alongside `schedule:run`.
3. **Environment & Caches:** Set `APP_ENV=production`, `APP_DEBUG=false`, `FRONTEND_URL=https://your-domain.com`, configure real SMTP and/or Telegram secrets in `backend/.env`, run `php artisan migrate --force`, and run `php artisan config:cache && php artisan route:cache`.

---

## 8. Reports, SLA Configuration & Exports (Stage 7)

### PDF Dependency (`barryvdh/laravel-dompdf`)
Stage 7 adds `barryvdh/laravel-dompdf` (`^3.1`) to `backend/composer.json` for server-side PDF generation (requires PHP `dom`, `gd`, `mbstring`, and `xml` extensions, all standard in Homebrew PHP and Linux VPS PHP packages).

### Optional Reporting Environment Variables (`backend/.env`)
```env
REPORT_DEFAULT_SLA_TARGET=99.9
REPORT_TIMEZONE=UTC
REPORT_MAX_CUSTOM_RANGE_DAYS=366
REPORT_CACHE_TTL_SECONDS=60
REPORT_MAX_CSV_ROWS=100000
```

### Export Safety & Limits
- Custom date ranges are capped at `366` days to protect database performance.
- CSV exports stream up to `100,000` rows in UTF-8 and automatically neutralize spreadsheet formula injection (`=`, `+`, `-`, `@`, tab, CR).
- PDF exports cap inline tables at `100` monitors and `100` incidents (`isRemoteEnabled=false`) and direct administrators to CSV exports for full raw datasets.

---

## 9. Public Status Pages Setup & Usage (Stage 8)

### Optional Status Page Environment Variables (`backend/.env`)
```env
STATUS_PAGE_DEGRADED_THRESHOLD_MS=2000
STATUS_PAGE_CACHE_TTL_SECONDS=30
STATUS_PAGE_PUBLIC_RATE_LIMIT=60
```

### Creating & Publishing a Status Page
1. Open **Status Pages** (`/status-pages`) in the administrator dashboard and click **Create Status Page**.
2. Open **Manage** (`/status-pages/:id`) to add **Service Groups**, assign existing monitors (and optionally set customer-facing display names), and configure **Branding & Settings** (organization name, colors, SEO metadata, and PNG/JPEG/WebP logo).
3. Click **Preview** (`/status-pages/:id/preview`) to inspect the rendered page while it remains unpublished (the public URL `/status/<slug>` returns `404` until published).
4. Click **Publish Page** to make `/status/<slug>` accessible without authentication.
5. Use the **Public Incidents** and **Maintenance** tabs to publish customer-safe incident updates, resolutions, and timezone-aware scheduled maintenance windows. Maintenance `datetime-local` inputs operate in the selected IANA timezone (e.g., `Africa/Lagos`, `Europe/London`, `America/New_York`, `Asia/Dubai`), convert to UTC on save, reject nonexistent DST spring-forward gaps, and resolve ambiguous fall-back times to the earlier occurrence.

For full production deployment, security hardening, and backup/restore runbooks, see:
- [Production Deployment Guide](PRODUCTION_DEPLOYMENT.md)
- [Security Architecture & Audit Report](SECURITY.md)
- [Backup & Recovery Guide](BACKUP_AND_RECOVERY.md)
- [Advanced Monitoring & Performance Intelligence](ADVANCED_MONITORING.md)

### Running Stage 12 Advanced Monitoring Checks Locally
```bash
cd backend
php artisan uptimewatch:dispatch-advanced-checks
php artisan queue:work database --once
```

---

## 10. Testing, Linting & Formatting

### Frontend
```bash
cd frontend
npm run typecheck      # TypeScript compiler checks
npm run lint           # Oxlint static analysis
npm run format         # Format files with Prettier
npm run format:check   # Verify Prettier formatting
npm run test           # Run Vitest + React Testing Library tests
npm run build          # Type-check and build production assets
```

### Backend
```bash
cd backend
php artisan test       # Run PHPUnit tests (mocked HTTP/DNS/Mail/Telegram; in-memory SQLite)
php artisan route:list # Inspect registered API and web routes
php artisan migrate:status
```

---

## 9. Troubleshooting

### Notifications stay in "Pending" status
- Confirm a queue worker is actively running (`php artisan queue:work database`).
- Check `php artisan queue:failed` and `backend/storage/logs/laravel.log` for worker exceptions.

### Telegram shows "Bot token not set in backend/.env"
- Add `TELEGRAM_BOT_TOKEN=...` to `backend/.env`, run `php artisan config:clear`, and restart both `php artisan serve` (or PHP-FPM) and the queue worker.

### Telegram fails with `403 Forbidden` or `400 Bad Request: chat not found`
- Make sure you have sent `/start` to your bot in Telegram (or added the bot to the target group/channel) and verify the numeric Chat ID.

### Email delivery fails with SMTP authentication or TLS errors
- Verify `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, and `MAIL_ENCRYPTION` (`tls` for port 587, `ssl` for port 465) in `backend/.env`, then run `php artisan config:clear` and restart the queue worker.

### Frontend shows "Backend API is unavailable"
- Confirm Laravel is running on `127.0.0.1:8000` and `frontend/.env` sets `VITE_API_BASE_URL=/api/v1`.
