# UptimeWatch

**Know when your website goes down.**

UptimeWatch is a self-hosted website and external heartbeat monitoring application designed for a single administrator. It monitors registered websites on configurable intervals with SSRF/DNS-rebinding protection, accepts push heartbeats from cron jobs and scheduled scripts, tracks uptime and response times, detects outages and recoveries via an incident state machine, delivers queued Email (SMTP) and Telegram Bot notifications, generates real-data availability reports and PDF/CSV exports, and publishes branded public status pages.

> **Current stage:** Stage 11 — MFA & Advanced Account Security (completed Stages 1–11: Foundation, Single-Admin Sanctum Auth, Dashboard UI, Website Management, Automated Monitoring Engine, Queued Email & Telegram Notifications, Reports & Analytics, Public Status Pages, Production Hardening, External Heartbeat Monitoring, and TOTP MFA & Account Security).

## Technology Stack

### Frontend
- **React 19** + **TypeScript**
- **Vite** (dev server on port `5173`, proxying `/api` and `/sanctum` to `http://127.0.0.1:8000`)
- **Tailwind CSS v4** (`@tailwindcss/vite`)
- **React Router**
- **Axios** + **TanStack Query**
- **Lucide React** + **Recharts**
- **Vitest** + **React Testing Library**
- **Oxlint** + **Prettier**

### Backend
- **Laravel 13** (PHP 8.3+)
- **MySQL** (`uptimewatch` database)
- **Laravel Eloquent** + **Laravel Sanctum** (SPA cookie auth for a single administrator)
- **Laravel Database Queue** & **Laravel Scheduler**
- **Laravel Mail (SMTP)** + **Telegram Bot API**
- **DomPDF** (`barryvdh/laravel-dompdf`) for multi-page PDF reports + streamed CSV exports
- **PHPUnit**

## Requirements

- **PHP** 8.3+ with `pdo_mysql` and `curl` extensions
- **Composer** 2.x
- **Node.js** 22+ and **npm**
- **MySQL** 8.0+ (running on `127.0.0.1:3306`)

## Installation

### 1. Backend setup

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Update `backend/.env` with your local MySQL credentials (defaults: `DB_DATABASE=uptimewatch`, `DB_USERNAME=root`), optional SMTP settings (`MAIL_*`), and optional Telegram Bot credentials (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`). Ensure the `uptimewatch` database exists in MySQL, then migrate and provision the single administrator:

```bash
php artisan migrate
php artisan uptimewatch:create-admin
```

### 2. Frontend setup

```bash
cd frontend
npm install
cp .env.example .env
```

## Development Commands

Run all four processes in separate terminals during local development:

```bash
# Terminal 1: Laravel API server (port 8000)
cd backend && php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2: Vite frontend dev server (port 5173)
cd frontend && npm run dev

# Terminal 3: Laravel database queue worker (monitoring checks + Email/Telegram alerts)
cd backend && php artisan queue:work database --sleep=3 --tries=3 --backoff=10 --timeout=60

# Terminal 4: Laravel scheduler (dispatches due website checks every minute)
cd backend && php artisan schedule:work
```

Open `http://localhost:5173` in your browser and sign in with your provisioned administrator account.

## Testing & Verification Commands

### Frontend

```bash
cd frontend
npm run typecheck      # TypeScript type checks (tsc -b)
npm run lint           # Oxlint checks
npm run format:check   # Prettier formatting check
npm run test           # Vitest + React Testing Library suite
npm run build          # Production build check
```

### Backend

```bash
cd backend
php artisan test       # PHPUnit feature & unit test suite
php artisan route:list # Inspect registered routes
```

## Documentation

- [Architecture Guide](docs/ARCHITECTURE.md)
- [Local Development & Notification Setup Guide](docs/DEVELOPMENT.md)
- [API Reference](docs/API.md)
- [External Heartbeat Monitoring Guide](docs/HEARTBEAT_MONITORING.md)
- [Account Security & MFA Guide](docs/ACCOUNT_SECURITY.md)
- [Security Architecture & Audit Report](docs/SECURITY.md)
- [Production Deployment Guide](docs/PRODUCTION_DEPLOYMENT.md)
- [Backup & Recovery Guide](docs/BACKUP_AND_RECOVERY.md)
- [Advanced Monitoring & Performance Intelligence (Stage 12)](docs/ADVANCED_MONITORING.md)
