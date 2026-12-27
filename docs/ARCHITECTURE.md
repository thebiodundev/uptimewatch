# UptimeWatch Architecture

This document describes the architecture of **UptimeWatch** through **Stage 6** (Foundation, Single-Admin Authentication, Dashboard UI, Website Management, Automated Monitoring Engine, and Email & Telegram Notification System).

## High-Level Topology

```text
Browser (http://localhost:5173)
  │
  ├─ React 19 + TypeScript SPA (Vite + Tailwind CSS v4)
  │    └─ Axios + TanStack Query -> /api/v1/* & /sanctum/csrf-cookie
  │
  ▼ (Vite dev proxy in local dev / Nginx or Caddy in production)
Laravel 13 API (http://127.0.0.1:8000)
  │
  ├─ Versioned REST endpoints (/api/v1/*) protected by Laravel Sanctum
  ├─ MySQL database (`uptimewatch`)
  ├─ Laravel Scheduler (`uptimewatch:dispatch-checks` every minute)
  └─ Laravel Database Queue Worker (`php artisan queue:work database`)
       ├─ CheckMonitorJob (SSRF-safe HTTP probing + incident state machine)
       ├─ SendEmailNotificationJob (Laravel Mail / SMTP)
       └─ SendTelegramNotificationJob (Telegram Bot API sendMessage)
```

UptimeWatch is built for **a single administrator** running a self-hosted instance—developed locally on macOS and deployable to a Linux VPS or cPanel/WHM environment.

---

## Frontend Architecture

The frontend lives in `frontend/` and is built with React 19, TypeScript, Vite, Tailwind CSS v4, React Router, Axios, TanStack Query, Lucide React, and Recharts.

### Directory Layout

```text
frontend/src/
├── assets/          # Static brand and image assets
├── components/
│   ├── ui/          # Shared UI primitives (Button, Card, Badge, ConfirmDialog, PaginationControls, Skeleton, Spinner)
│   ├── layout/      # AppShell, Sidebar, TopBar, ThemeProvider, AuthProvider
│   ├── dashboard/   # SummaryCards, PerformanceCharts, MonitorStatusTable, RecentIncidentsCard, RecentActivityCard
│   ├── monitors/    # MonitorFormModal, MonitorList, StatusBadge
│   └── notifications/ # NotificationLogsSection, TelegramSetupGuide
├── hooks/           # TanStack Query hooks (useAuth, useTheme, useMonitors, useMonitoring, useNotifications)
├── lib/             # Core singletons (apiClient, queryClient, theme utilities)
├── pages/           # DashboardOverviewPage, MonitorsPage, IncidentsPage, HistoryPage, NotificationsPage, SettingsPage, ReportsPage, LoginPage
├── routes/          # Protected & guest route definitions (AppRoutes)
├── services/        # Typed Axios API services (authService, monitorService, monitoringService, notificationService)
├── styles/          # CSS custom properties (theme.css) and Tailwind v4 entry (globals.css)
├── types/           # TypeScript domain & API contract definitions
└── utils/           # Pure formatting & error helpers
```

### Theme System
- Centralized light and dark CSS custom properties live in `src/styles/theme.css` and are exposed via Tailwind CSS v4 `@theme inline` tokens in `src/styles/globals.css`.
- An inline blocking script in `frontend/index.html` applies the saved `localStorage` preference (`uptimewatch-theme`) or OS `prefers-color-scheme` before first paint to prevent theme flashes.

---

## Backend Architecture

The backend preserves the standard Laravel 13 directory layout in `backend/`.

### Authentication & Security
- **Sanctum SPA Cookies:** `$middleware->statefulApi()` enables encrypted HTTP-only `SameSite=Lax` cookies and CSRF verification.
- **Single-Admin Provisioning:** CLI-only via `php artisan uptimewatch:create-admin`. No public registration endpoints exist.
- **Strict SSRF & DNS Rebinding Protection:** `MonitorUrlValidator` rejects non-HTTP(S) schemes, embedded credentials, non-standard ports, localhost aliases, and private/loopback/link-local/reserved IPs. Immediately before every outbound check, `SafeHttpMonitorClient` re-resolves A/AAAA DNS records, validates every returned IP, pins the connection via cURL `CURLOPT_RESOLVE` while preserving `Host` and strict TLS certificate verification, disables automatic redirect following, and caps response body reads.

### Database Schema (`uptimewatch` MySQL)
- Standard Laravel tables: `users`, `sessions`, `password_reset_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`.
- Stage 4: `monitors` (soft-deletable website targets, check interval, timeout, expected status codes, active state).
- Stage 5: `monitor_checks` (time-series probe outcomes), `incidents` (outage windows with `started_at`/`resolved_at`), and live status columns on `monitors` (`current_status`, `last_checked_at`, `next_check_at`, `consecutive_failures`, `last_response_time_ms`, `last_http_status`, `last_error`).
- Stage 6:
  - `notification_settings`: singleton configuration (`singleton_key = 'global'`) storing channel toggles, email recipient, Telegram chat ID, DOWN/RECOVERY preferences, and retry policy (`max_retry_attempts`, `retry_backoff_seconds`). Never stores SMTP passwords or Telegram bot tokens.
  - `notification_logs`: full audit trail (`monitor_id`, `incident_id`, `channel`, `event_type`, unique `idempotency_key`, `recipient`, `subject`, `message`, `status`, sanitized `provider_response`, sanitized `error_message`, `attempts`, `sent_at`).

---

## Automated Monitoring & Notification Pipeline

```text
Laravel Scheduler (every minute: uptimewatch:dispatch-checks)
  └─ Atomically claims due active monitors (next_check_at <= now)
       └─ Dispatches CheckMonitorJob (WithoutOverlapping per monitor)
            ├─ Revalidates URL + DNS + pins safe IP -> performs HTTP request
            ├─ Saves MonitorCheck & updates Monitor state inside DB transaction
            ├─ Failure policy:
            │    ├─ 1st failure: increment consecutive_failures (no incident, no alert)
            │    ├─ 2nd consecutive failure: mark DOWN + open single Incident
            │    └─ 3rd+ failures: keep same Incident open (no duplicate incident/alert)
            └─ Recovery policy:
                 └─ First UP check with open Incident: mark UP + resolve Incident
                      │
                      ▼ (AFTER DB transaction commits, wrapped in try/catch)
            NotificationDispatcherService
              ├─ Computes atomic idempotency_key: incident:{id}:{event_type}:{channel}
              ├─ Inserts NotificationLog (unique constraint blocks duplicates)
              └─ Dispatches independent queued jobs per enabled channel:
                   ├─ SendEmailNotificationJob (Laravel Mail + Blade HTML templates)
                   └─ SendTelegramNotificationJob (Telegram Bot API sendMessage)
```

### Failure Isolation, Retries & Delivery Guarantees
- **Monitoring isolation:** Notification dispatch runs after the monitoring transaction commits and catches any queue/DB error so notification issues can never fail a monitor check or prevent incident creation/resolution.
- **Independent channel jobs:** Email and Telegram deliveries execute in separate `ShouldQueue` jobs (`WithoutOverlapping` keyed by `notification_log.id`). An SMTP outage never blocks Telegram delivery and vice versa.
- **Controlled retries & backoff:** Both jobs respect `max_retry_attempts` (`1..5`) and exponential backoff derived from `retry_backoff_seconds` (`backoff, backoff*2, backoff*4, ...`). Permanent Telegram API errors (`400`, `401`, `403`, `404`) immediately mark the log `failed` without pointless retries; transient errors (`429`, `5xx`, network timeouts) are retried until attempts are exhausted.
- **Idempotency & ambiguous timeout caveat:** Database unique constraints on `notification_logs.idempotency_key` prevent duplicate alerts for the same incident, event type, and channel, and jobs exit immediately if a log is already marked `sent`. As with any external SMTP or HTTP API without provider-side idempotency keys, if a network timeout occurs *after* the remote provider accepted the message but *before* the HTTP/SMTP confirmation reached UptimeWatch, a subsequent retry may deliver a duplicate message (at-least-once delivery under ambiguous transport timeouts).
- **Secret redaction:** `SecretRedactor` scrubs `TELEGRAM_BOT_TOKEN`, `MAIL_PASSWORD`, `APP_KEY`, bot token patterns, and credential URLs before persisting `provider_response` or `error_message` to `notification_logs` or writing to application logs.
