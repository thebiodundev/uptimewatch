<div align="center">

# UptimeWatch

### **Know when your website goes down.**

A self-hosted website uptime monitoring, status page, external heartbeat, and performance intelligence platform built with **Laravel 13**, **React 19**, **TypeScript**, and **MySQL**.

[![CI](https://github.com/thebiodundev/uptimewatch/actions/workflows/ci.yml/badge.svg)](https://github.com/thebiodundev/uptimewatch/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-059669.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4.svg)](backend/composer.json)
[![React](https://img.shields.io/badge/React-19-149ECA.svg)](frontend/package.json)

</div>

---

UptimeWatch gives solo developers, indie SaaS founders, and small operations teams a clean, private, self-hosted alternative to hosted uptime monitoring services. Run it on a single Linux VPS with MySQL — no Redis required, no per-seat fees, and complete control over your monitoring data.

![UptimeWatch Dashboard](docs/screenshots/dashboard.png)

## Table of Contents

- [Key Features](#key-features)
- [Screenshots](#screenshots)
- [Technology Stack](#technology-stack)
- [Architecture Overview](#architecture-overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Environment Configuration](#environment-configuration)
- [Creating the Administrator Account](#creating-the-administrator-account)
- [Starting the Application](#starting-the-application)
- [Queue Worker & Scheduler](#queue-worker--scheduler)
- [Notifications Setup (SMTP & Telegram)](#notifications-setup-smtp--telegram)
- [Multi-Factor Authentication (MFA)](#multi-factor-authentication-mfa)
- [Documentation](#documentation)
- [Security](#security)
- [Testing](#testing)
- [Roadmap](#roadmap)
- [Contributing](#contributing)
- [License](#license)

---

## Key Features

- **Automated HTTP/HTTPS Website Monitoring:** Configurable check intervals (`1–60` minutes), timeouts, expected status ranges (`200-399` or custom), instant **Check Now**, pause/resume controls, and automatic incident creation & recovery.
- **External Heartbeat Monitoring:** Monitor cron jobs, backup scripts, and background workers via unique token-authenticated push endpoints (`POST /api/v1/heartbeat/{token}`) with grace periods and copy-paste integration snippets.
- **SSL/TLS Certificate Monitoring:** Strict IP-pinned TLS inspection extracting issuer, subject, SANs, and expiry dates with configurable `30/14/7/3/1`-day and expired alerts.
- **Domain Expiry Monitoring (RDAP):** Cached RDAP lookups for common TLDs, explicit `unknown` handling when registries omit expiration dates, and optional manual expiry overrides.
- **DNS Record Monitoring:** Track `A`, `AAAA`, `CNAME`, `MX`, `NS`, `TXT`, and `CAA` records with deterministic normalization (order-insensitive), drift history, and one-click expected change acknowledgement.
- **Response-Time Intelligence:** Real P50, P95, and P99 latency percentiles, period-over-period comparisons, sudden spike detection, and configurable sustained-degradation alerting.
- **Website Content Monitoring:** Verify required keywords, prohibited phrases, `<title>` values, exact text fragments, or SHA-256 content hashes with strict SSRF protection, safe `Content-Type` allowlisting, and `<= 512 KB` streaming caps.
- **Public Status Pages & Maintenance Windows:** Shareable unauthenticated status pages (`/status/{slug}`) with custom branding, logo upload, service groups, public incident updates, check-based 7/30-day uptime bars, and IANA timezone- & DST-aware scheduled maintenance windows with alert suppression.
- **Reports, SLA Tracking & Exports:** Global and per-monitor SLA budgets (`99%–99.99%` or custom), downloadable PDF reports, and formula-safe streaming CSV exports.
- **Email & Telegram Alerting:** Queued HTML email alerts and Telegram Bot API messages with retry backoff, deduplication, test delivery buttons, and searchable logs.
- **Hardened Single-Admin Account Security:** Laravel Sanctum SPA cookie auth, RFC 6238 TOTP MFA with QR enrollment, 10 single-use hashed recovery codes, active session management, password changes, and authentication activity logs.
- **Dark & Light Themes:** Responsive desktop and mobile UI inspired by modern SaaS tools with persistent theme switching.

---

## Screenshots

### Dashboard Overview (Light & Dark Themes)

| Light Theme | Dark Theme |
| --- | --- |
| ![Dashboard Light](docs/screenshots/dashboard.png) | ![Dashboard Dark](docs/screenshots/dashboard-dark.png) |

### Core Monitoring, Incidents, Heartbeats & Reports

| Website Monitors | Incident Management |
| --- | --- |
| ![Website Monitors](docs/screenshots/monitors.png) | ![Incidents](docs/screenshots/incidents.png) |

| Reports & SLA Analytics | External Heartbeats |
| --- | --- |
| ![Reports and Analytics](docs/screenshots/reports.png) | ![Heartbeat Monitoring](docs/screenshots/heartbeats.png) |

### Public Status Page & Account Security (MFA)

| Public Status Page | MFA & Account Security |
| --- | --- |
| ![Public Status Page](docs/screenshots/status-page.png) | ![Security and MFA Settings](docs/screenshots/security.png) |

### Advanced Monitoring & Performance Intelligence

| SSL Certificates | Domain Expiry (RDAP) |
| --- | --- |
| ![SSL Certificate Monitoring](docs/screenshots/ssl-monitoring.png) | ![Domain Expiry Monitoring](docs/screenshots/domain-monitoring.png) |

| DNS Record Integrity | Performance Intelligence (P50/P95/P99) |
| --- | --- |
| ![DNS Record Monitoring](docs/screenshots/dns-monitoring.png) | ![Performance Intelligence](docs/screenshots/performance.png) |

| Website Content Rules |
| --- |
| ![Website Content Monitoring](docs/screenshots/content-monitoring.png) |

---

## Technology Stack

| Layer | Technologies |
| --- | --- |
| **Frontend** | React 19, TypeScript, Vite, Tailwind CSS v4, React Router, TanStack Query, Axios, Recharts, Lucide React |
| **Backend** | Laravel 13, PHP 8.3+, Laravel Sanctum, Laravel Eloquent, Database Queue & Scheduler |
| **Database** | MySQL 8+ (SQLite in-memory for automated PHPUnit tests) |
| **Reporting & MFA** | `barryvdh/laravel-dompdf`, `pragmarx/google2fa` |
| **Testing & Quality** | PHPUnit, Vitest, React Testing Library, Oxlint, Prettier, GitHub Actions CI |

---

## Architecture Overview

```text
React SPA (Vite :5173 / Nginx static build)
   │  HTTPS / Vite dev proxy (/api -> 127.0.0.1:8000)
   ▼
Laravel 13 API (/api/v1/*) + Sanctum SPA Cookie Auth
   ├── MySQL (monitors, checks, incidents, heartbeats, status pages,
   │          SSL/domain/DNS/content monitors, notifications, jobs, sessions)
   ├── Laravel Scheduler (every minute)
   │     ├── uptimewatch:dispatch-checks
   │     ├── uptimewatch:check-heartbeats
   │     └── uptimewatch:dispatch-advanced-checks
   └── Laravel Queue Worker (database queue)
         ├── SSRF-safe IP-pinned HTTP / TLS / RDAP / DNS / Content checks
         └── Deduplicated Email (SMTP) & Telegram Bot notification jobs
```

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for full details.

---

## Requirements

- **PHP:** `>= 8.3` with `curl`, `dom`, `gd`, `mbstring`, `openssl`, `pdo_mysql`, `xml` extensions
- **Composer:** `>= 2.6`
- **Node.js:** `>= 20` and **npm** `>= 10`
- **MySQL:** `>= 8.0` (or MariaDB equivalent)

---

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/thebiodundev/uptimewatch.git
cd uptimewatch
```

### 2. Create the MySQL database

```sql
CREATE DATABASE uptimewatch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 3. Install backend dependencies & run migrations

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Edit `backend/.env` with your local MySQL credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), then migrate:

```bash
php artisan migrate
```

### 4. Install frontend dependencies

```bash
cd ../frontend
npm install
cp .env.example .env
```

---

## Environment Configuration

- **Local Development:** [backend/.env.example](backend/.env.example) and [frontend/.env.example](frontend/.env.example)
- **Production Deployment:** [backend/.env.production.example](backend/.env.production.example)

Never commit real `.env` files or secrets. Both `backend/.env` and `frontend/.env` are excluded by `.gitignore`.

---

## Creating the Administrator Account

UptimeWatch is designed for a single administrator with **no public registration**. Provision the administrator interactively via Artisan:

```bash
cd backend
php artisan uptimewatch:create-admin
```

The command securely prompts for name, email, and a confirmed password (hidden input) and prevents creating duplicate administrator accounts.

---

## Starting the Application

Run the backend and frontend in separate terminals during local development:

```bash
# Terminal 1 — Laravel API (http://127.0.0.1:8000)
cd backend
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2 — React + Vite SPA (http://localhost:5173)
cd frontend
npm run dev
```

Open **http://localhost:5173** and sign in with your administrator account.

---

## Queue Worker & Scheduler

Monitoring checks and notification deliveries execute asynchronously on Laravel's database queue.

### Local Development

```bash
# Terminal 3 — Queue worker
cd backend
php artisan queue:work database --sleep=1 --tries=3

# Terminal 4 — Scheduler runner
cd backend
php artisan schedule:work
```

### Production (Cron + Supervisor)

Add a single minute-level cron entry:

```cron
* * * * * cd /path/to/uptimewatch/backend && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Run `php artisan queue:work database --sleep=3 --tries=3 --backoff=10 --max-time=3600` under **Supervisor** or **systemd**. Full configs are provided in [docs/PRODUCTION_DEPLOYMENT.md](docs/PRODUCTION_DEPLOYMENT.md).

---

## Notifications Setup (SMTP & Telegram)

### SMTP Email

Set your SMTP credentials in `backend/.env` (never exposed to the API or frontend):

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your-smtp-user
MAIL_PASSWORD=your-smtp-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=alerts@example.com
MAIL_FROM_NAME="UptimeWatch"
```

Then enable email notifications and set the recipient address in **Notifications** (`/notifications`).

### Telegram Bot

1. Create a bot via `@BotFather` and obtain your bot token.
2. Add the token to `backend/.env`:
   ```env
   TELEGRAM_BOT_TOKEN=your-bot-token
   TELEGRAM_CHAT_ID=optional-default-chat-id
   ```
3. Send `/start` to your bot, then enter your Chat ID and send a test alert from **Notifications** (`/notifications`).

---

## Multi-Factor Authentication (MFA)

1. Navigate to **Settings** (`/settings`) -> **Multi-Factor Authentication (TOTP)**.
2. Click **Set Up Authenticator** and scan the QR code (or copy the manual key) in Google Authenticator, Microsoft Authenticator, Authy, or any RFC 6238 app.
3. Enter the 6-digit code to activate MFA.
4. Save the **10 single-use recovery codes** in a secure password manager — they are displayed only once.

See [docs/ACCOUNT_SECURITY.md](docs/ACCOUNT_SECURITY.md) for session revocation, password updates, and recovery procedures.

---

## Documentation

- [Architecture Guide](docs/ARCHITECTURE.md)
- [REST API Reference](docs/API.md)
- [Local Development Guide](docs/DEVELOPMENT.md)
- [Production Deployment Guide](docs/PRODUCTION_DEPLOYMENT.md)
- [Security Policy](SECURITY.md) & [Security Audit & Hardening](docs/SECURITY.md)
- [Backup & Recovery Runbook](docs/BACKUP_AND_RECOVERY.md)
- [External Heartbeat Monitoring](docs/HEARTBEAT_MONITORING.md)
- [MFA & Account Security](docs/ACCOUNT_SECURITY.md)
- [Advanced Monitoring & Performance Intelligence](docs/ADVANCED_MONITORING.md)
- [Changelog](CHANGELOG.md)

---

## Security

UptimeWatch incorporates SSRF/DNS-rebinding IP pinning, strict TLS verification, Content-Type and response-size caps, CSRF/Sanctum SPA session hardening, TOTP MFA, rate limiting, and sanitized public status endpoints.

See [SECURITY.md](SECURITY.md) for vulnerability reporting and [docs/SECURITY.md](docs/SECURITY.md) for the complete security architecture.

---

## Testing

```bash
# Backend PHPUnit suite (uses in-memory SQLite and deterministic mocks)
cd backend && php artisan test

# Frontend TypeScript, Oxlint, Prettier, Vitest, and production build
cd frontend
npm run typecheck
npm run lint
npm run format:check
npm run test
npm run build
```

---

## Roadmap

Potential future enhancements beyond `v1.0.0`:

- Docker & Docker Compose packaging for one-command deployment
- Multi-region probe workers
- Additional alert integrations (Slack, Discord, PagerDuty, generic signed webhooks)
- Optional public status page email/RSS incident subscriptions

---

## Contributing

Contributions, bug reports, and pull requests are welcome! Please read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a PR.

---

## License

UptimeWatch is open-source software licensed under the [MIT License](LICENSE).
