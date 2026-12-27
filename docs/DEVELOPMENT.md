# Local Development Guide

This guide covers setting up and running **UptimeWatch** locally on macOS (or Linux).

## Prerequisites

- **PHP** 8.3+ (with `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`)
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

Verify connectivity:

```bash
mysql -h 127.0.0.1 -P 3306 -u root -e "SHOW DATABASES LIKE 'uptimewatch';"
```

If your local MySQL root account uses a password or a dedicated user, update `DB_USERNAME` and `DB_PASSWORD` in `backend/.env` accordingly. Never commit `backend/.env`.

---

## 2. Backend Setup & Startup (Port 8000)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan uptimewatch:create-admin
```

Verify `backend/.env` contains:

```env
APP_NAME=UptimeWatch
APP_VERSION=1.0.0
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=uptimewatch
DB_USERNAME=root
DB_PASSWORD=

SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173,localhost,127.0.0.1
CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173
```

Start the Laravel development server:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Verify the health endpoint directly:

```bash
curl -s http://127.0.0.1:8000/api/v1/health
```

Expected output:

```json
{"status":"ok","application":"UptimeWatch","version":"1.0.0"}
```

---

## 3. Frontend Setup & Startup (Port 5173)

```bash
cd frontend
npm install
cp .env.example .env
```

`frontend/.env` should contain:

```env
VITE_API_BASE_URL=/api/v1
```

Start the Vite development server:

```bash
npm run dev
```

Vite runs on `http://localhost:5173` and proxies `/api/*` and `/sanctum/*` requests to `http://127.0.0.1:8000`.

Verify the proxied endpoint:

```bash
curl -s http://127.0.0.1:5173/api/v1/health
```

---

## 3. Running the Automated Monitoring Engine Locally (4 Terminals)

Start all four processes in separate terminals during local development:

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

**Terminal 3 — Laravel Database Queue Worker**
```bash
cd backend
php artisan queue:work database --tries=2 --backoff=10 --timeout=60
```

**Terminal 4 — Laravel Scheduler (runs `uptimewatch:dispatch-checks` every minute)**
```bash
cd backend
php artisan schedule:work
```

### Queue Maintenance Commands

```bash
cd backend
php artisan queue:failed        # List failed monitoring jobs
php artisan queue:retry all     # Retry failed jobs
php artisan queue:flush         # Clear resolved failed jobs
php artisan schedule:list       # Inspect scheduled monitoring commands
```

---

## 4. Production Deployment (Linux VPS / cPanel & WHM)

Do **not** rely on `php artisan serve` or `php artisan schedule:work` in production.

1. **Cron Scheduler (every minute)** — configure via `crontab -e` or cPanel Cron Jobs:
   ```cron
   * * * * * cd /path/to/uptimewatch/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
2. **Supervised Queue Worker (`systemd` or `supervisor`)**:
   ```ini
   [program:uptimewatch-worker]
   command=/usr/bin/php /path/to/uptimewatch/backend/artisan queue:work database --sleep=3 --tries=2 --backoff=10 --max-time=3600 --timeout=60
   autostart=true
   autorestart=true
   numprocs=2
   redirect_stderr=true
   stdout_logfile=/path/to/uptimewatch/backend/storage/logs/worker.log
   ```
   On shared/cPanel hosts without `supervisor`, run a guarded cron worker (`queue:work database --stop-when-empty --max-time=55`) every minute alongside `schedule:run`.

---

## 5. Testing, Linting & Formatting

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
php artisan test       # Run PHPUnit tests (uses in-memory SQLite from phpunit.xml)
php artisan route:list # Inspect registered API and web routes
php artisan migrate:status
```

---

## 5. Troubleshooting

### Frontend shows "Backend API is unavailable"
- Confirm Laravel is running on `127.0.0.1:8000` (`php artisan serve --host=127.0.0.1 --port=8000`).
- Confirm `frontend/.env` has `VITE_API_BASE_URL=/api/v1` and restart `npm run dev` after editing `.env` files.
- Check `curl -i http://127.0.0.1:8000/api/v1/health` directly to isolate backend vs. proxy issues.

### Port 5173 or 8000 is already in use
- Check running processes with `lsof -i :5173` or `lsof -i :8000` and stop the conflicting process.
- Note that Vite is configured with `strictPort: true` on `5173` so the proxy and Sanctum stateful domain remain predictable.

### MySQL connection refused or access denied
- Confirm MySQL is running (`brew services list`).
- Confirm `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=uptimewatch`, and your local `DB_USERNAME` / `DB_PASSWORD` in `backend/.env`.
- After modifying `backend/.env`, run `php artisan config:clear` if configuration was cached.

### Theme looks stale or unexpected
- Clear the `uptimewatch-theme` key in browser `localStorage` to revert to the operating system `prefers-color-scheme` preference.
