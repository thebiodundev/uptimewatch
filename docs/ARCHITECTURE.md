# UptimeWatch Architecture

This document describes the architecture of **UptimeWatch** through **Stage 11** (Foundation, Single-Admin Authentication, Dashboard UI, Website Management, Automated Monitoring Engine, Email & Telegram Notifications, Reports & Analytics, Public Status Pages, Production Hardening & Reliability, External Heartbeat Monitoring, and MFA & Advanced Account Security).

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
  ├─ Laravel Scheduler (`uptimewatch:dispatch-checks` & `uptimewatch:check-heartbeats` every minute)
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
  - `notification_logs`: full audit trail (`monitor_id`, `heartbeat_monitor_id`, `incident_id`, `channel`, `event_type`, unique `idempotency_key`, `recipient`, `subject`, `message`, `status`, sanitized `provider_response`, sanitized `error_message`, `attempts`, `sent_at`).
- Stage 10:
  - `heartbeat_monitors`: soft-deletable external push monitors storing `public_id`, SHA-256 `token_hash` (hidden), masked `token_prefix`, `expected_interval_minutes`, `grace_period_minutes`, `is_active`, `current_status` (`pending`/`up`/`down`), `last_heartbeat_at`, `next_expected_at`, and `last_incident_at`.
  - `heartbeat_events`: incoming heartbeat audit history (`heartbeat_monitor_id`, `received_at`, sanitized `user_agent`, and bounded optional `metadata`).
  - `incidents` extended with `source_type` (`website` | `heartbeat`) and nullable `heartbeat_monitor_id`; `status_page_services` extended with nullable `heartbeat_monitor_id` so heartbeat monitors can appear on public status pages without leaking tokens.
- Stage 11:
  - `users` extended with Laravel-encrypted `mfa_secret` and `mfa_pending_secret` (both `#[Hidden]`), `mfa_confirmed_at`, and `mfa_last_used_window` (for TOTP replay prevention).
  - `mfa_recovery_codes`: SHA-256 hashed single-use recovery codes (`user_id`, `code_hash`, `used_at`).
  - `mfa_challenges`: short-lived (5-min), single-use, session-bound MFA login challenges (`challenge_token_hash`, `session_id`, `attempts`, `expires_at`, `consumed_at`).
  - `auth_activities`: indexed audit trail of sign-ins, failed attempts, MFA checks, recovery code usage, session revocations, and password changes.
  - `notification_settings` extended with optional security alert toggles (`security_notify_new_device`, `security_notify_failed_logins`, `security_notify_mfa_changes`, `security_notify_password_changed`).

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

---

## Reports, Analytics & Export Architecture (Stage 7)

### Core Services
- **`ReportDateRange`**: Resolves `24h`, `7d`, `30d`, `90d`, `this_month`, `last_month`, and `custom` windows (capped at `366` days), converts display timezone boundaries (`REPORT_TIMEZONE`, default `UTC`) to UTC for inclusive database queries (`BETWEEN start_utc AND end_utc`), computes non-overlapping previous comparison periods (`[start - span - 1s, start - 1s]`), and chooses bucket granularity (`hourly` ≤ 48h, `daily` ≤ 95d, `monthly` > 95d).
- **`ReportAnalyticsService`**: Computes uptime, latency statistics, percentiles, incident analytics, SLA tracking, and trends using SQL `GROUP BY` aggregations and O(1)-memory SQL `ORDER BY ... LIMIT 1 OFFSET k` percentile queries rather than loading unbounded check rows into PHP memory.
- **`ReportPdfGenerator`**: Uses `barryvdh/laravel-dompdf` (`^3.1`, DomPDF `3.1.6`) with `isRemoteEnabled=false` to render multi-page A4 PDFs with fixed headers/footers, page numbers, monitor/incident tables, and inline SVG trend sparklines (rendered only when ≥ 2 real buckets exist). Capped at `100` monitors, `100` incidents, and `120` trend points per PDF to prevent memory exhaustion.
- **`ReportCsvExporter` & `CsvCellSanitizer`**: Streams UTF-8 CSV exports (with BOM, RFC 4180 escaping, up to `100,000` rows via Eloquent `cursor()`) and neutralizes spreadsheet formula injection (CWE-1236) by prefixing any cell starting with `=`, `+`, `-`, `@`, tab, or CR (even after leading spaces) with `'`.

### Uptime & SLA Calculation Methodology
- **Uptime percentage (consistent with Dashboard):** `Successful eligible checks / Total eligible checks × 100`. When `total_checks === 0`, returns `null` (never `100%`) and SLA status `insufficient_data`.
- **Percentiles:** Median (P50) requires ≥ 1 latency sample; P95 requires ≥ 5 samples; P99 requires ≥ 20 samples (otherwise `null`).
- **SLA measurement model (explicitly separated):**
  - **Actual availability (`actual_availability_percent`)** is check-based (`successful / total × 100`), evaluated against the per-monitor `sla_target_percent` (on `monitors`) or persisted global target (`settings.global_sla_target_percent`, default `99.9%`, validated `50.0%–99.999%`).
  - **Downtime budgets** are incident-duration-based: `allowed_downtime_seconds = floor(elapsed_window_seconds × (1 - target / 100))`, compared against merged non-overlapping recorded incident durations clamped to `[start_utc, evaluation_time_utc]`. Ongoing incidents are measured up to the report's evaluation time. Because incidents open after 2 consecutive failures, single failed checks reduce check-based uptime without adding incident downtime; this distinction and any sparse-sample limitations are explicitly disclosed in API responses, UI cards, and PDFs.

### Reporting Indexes & Caching Strategy
- Composite indexes added in `2026_12_27_130000_add_sla_target_and_reporting_indexes`: `(monitor_id, checked_at, status)`, `(monitor_id, checked_at, response_time_ms)` on `monitor_checks`, and `(monitor_id, started_at, resolved_at)` on `incidents`.
- Aggregate report payloads are cached for `REPORT_CACHE_TTL_SECONDS` (`60s`) keyed by a monotonic `ReportCacheVersion` bumped immediately whenever a check commits, a monitor mutates, or the global SLA target changes. Caching is automatically bypassed whenever any monitor in scope has an active open incident so ongoing downtime stays live to the second.

---

## Public Status Pages Architecture (Stage 8)

### Database Relationships
- **`status_pages`** has many **`status_page_groups`**, many **`status_page_services`**, and many **`maintenance_windows`**.
- **`status_page_groups`** organizes **`status_page_services`** in explicit `display_order`; each service links one **`monitor`** (`unique(status_page_id, monitor_id)`) with optional public `display_name`, `description`, and `is_visible` flag.
- **`incidents`** is extended with `is_public`, `public_title`, `public_description`, and `public_resolution_message`, and has many **`incident_updates`** (`status`, `message`, `is_public`).
- **`maintenance_windows`** stores `scheduled_start_at` and `scheduled_end_at` in **UTC** alongside the administrator's display `timezone`, linked to affected services via `maintenance_window_service`. `MaintenanceTimezoneService` validates IANA timezones, **rejects nonexistent DST spring-forward local times** with `422`, and **deterministically resolves ambiguous DST fall-back times** to the earlier (pre-transition DST) UTC instant. Frontend `datetime-local` fields format wall-clock values in the chosen IANA timezone (never UTC `.toISOString()`) and preserve wall-clock inputs when switching timezones.

---

## Production Hardening & Operational Readiness (Stage 9)

- **HTTP Security Headers (`SecurityHeadersMiddleware`):** Emits `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, and conditional `Strict-Transport-Security` over HTTPS.
- **SQL-Aggregated Dashboard & Bounded Queries:** `DashboardOverviewController` aggregates check history and notification counts directly in SQL (`GROUP BY` buckets and monitor IDs), `NotificationController::logs()` uses a single `GROUP BY status` count query, and `StatusPageController::index()` eager-loads visible groups, services, monitors, and maintenance windows to prevent N+1 queries.
- **Operational Health Probes:** `GET /api/v1/health` (liveness) is separated from `GET /api/v1/health/ready` (database, queue, and scheduler heartbeat readiness).
- **Private Local Backups (`php artisan uptimewatch:backup`):** Stores compressed MySQL dumps and uploaded status page logos under `storage/app/private/backups` with `0700`/`0600` permissions and temporary `0600` MySQL option files (never exposing `DB_PASSWORD` in process arguments). See [SECURITY.md](SECURITY.md), [PRODUCTION_DEPLOYMENT.md](PRODUCTION_DEPLOYMENT.md), and [BACKUP_AND_RECOVERY.md](BACKUP_AND_RECOVERY.md).

### Deterministic Status Aggregation Rules (`StatusAggregationService`)
- **Service level:**
  1. Active public maintenance window covering the service → `maintenance`
  2. Paused monitor (`is_active = false`) → `paused` (never classified as failing)
  3. Unchecked or unknown monitor (`last_checked_at = null` or `current_status = unknown`) → `no_data` (never classified as operational)
  4. Failing monitor (`current_status = down`) → `major_outage`
  5. Healthy monitor with `last_response_time_ms > STATUS_PAGE_DEGRADED_THRESHOLD_MS` (default `2000ms`) → `degraded_performance`
  6. Healthy monitor within threshold → `operational`
- **Page overall level:** Paused monitors are excluded from failure counts. All evaluated services down → `major_outage`; subset down → `partial_outage`; active maintenance with no outages → `maintenance`; zero evaluated services → `no_data`; any degraded service → `degraded_performance`; otherwise → `operational`.

### Privacy, Sanitization & Caching
- Public DTOs built by `PublicStatusPageService` strictly omit `monitor.url`, `monitor.last_error`, internal `incident.description`, SMTP/Telegram config, and hidden/unassigned services.
- `PublicTextSanitizer` strips HTML tags and control characters from all public text fields to eliminate stored XSS; logo uploads accept raster `PNG/JPEG/WebP` only (`32×32`–`2048×2048`, max 2 MB, blocking SVG/executables) and are served with `X-Content-Type-Options: nosniff` only while the status page is published and public.
- Public responses are cached for `STATUS_PAGE_CACHE_TTL_SECONDS` (`30s`) under monotonic `StatusPageCacheVersion`, bumped automatically on monitor check commits, monitor mutations, and any status page/group/service/incident/maintenance edit.

---

## 9. Advanced Monitoring & Performance Intelligence (Stage 12)

- **Services (`backend/app/Services/AdvancedMonitoring/`):**
  - `SslMonitoringService` + `NativeSslInspector` (IP-pinned strict TLS inspection reusing `MonitorUrlValidator`)
  - `DomainMonitoringService` + `HttpRdapClient` (cached RDAP client with manual fallback and explicit `unknown` status)
  - `DnsMonitoringService` + `NativeDnsLookup` (deterministic normalization/sorting across `A`, `AAAA`, `CNAME`, `MX`, `NS`, `TXT`, `CAA`)
  - `ContentMonitoringService` + `CurlSafeContentFetcher` (SSRF-safe, redirect-disabled, Content-Type allowlisted, `<= 512 KB` streaming body check without storing raw HTML)
  - `PerformanceIntelligenceService` (P50/P95/P99 latency analytics, period comparison, spike detection, and sustained-degradation alerting hooked safely into `MonitorCheckService`)
  - `MaintenanceSuppressionService` & `AdvancedAlertDispatcherService` (maintenance-aware alert suppression and idempotent queued Email/Telegram delivery via `NotificationLog::EVENT_ADVANCED_ALERT`)
- **Scheduler & Queues:** `uptimewatch:dispatch-advanced-checks` runs every minute (`withoutOverlapping(2)`) and dispatches `CheckSslMonitorJob`, `CheckDomainMonitorJob`, `CheckDnsMonitorJob`, and `CheckContentMonitorJob` onto the database queue.
- **Public Status Integration:** Opt-in `is_public_exposed` records surface strictly sanitized status labels (`advanced_services`) without leaking private URLs, TXT payloads, SAN lists, registrar metadata, or internal errors.
