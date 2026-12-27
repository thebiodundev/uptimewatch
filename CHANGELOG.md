# Changelog

All notable changes to **UptimeWatch** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-27

Initial public release of **UptimeWatch** — a self-hosted website uptime monitoring and performance intelligence platform built with Laravel 13 and React 19.

### Added

- **Project Foundation & Theme System:** React 19 + TypeScript + Vite + Tailwind CSS v4 frontend paired with Laravel 13 + MySQL backend, `/api/v1/health` and `/api/v1/health/ready` endpoints, and flicker-free Light/Dark theme persistence.
- **Single-Administrator Authentication:** Laravel Sanctum SPA cookie authentication, CSRF protection, rate-limited login, session regeneration/invalidation, and interactive CLI administrator provisioning (`php artisan uptimewatch:create-admin`).
- **SaaS Dashboard & Responsive Layout:** Real-time overview metrics, uptime & response-time charts (`24h`, `7d`, `30d`, `90d`), monitor status table, recent incidents & activity feed, collapsible desktop sidebar, and mobile navigation drawer.
- **Website Monitor Management:** Full CRUD, pause/resume, search/filter/pagination, configurable check intervals (`1–60` min), timeouts, expected HTTP status ranges, and strict SSRF URL validation.
- **Automated Monitoring Engine:** Minute-level Laravel scheduler (`uptimewatch:dispatch-checks`), database-backed queued jobs with overlap locking, per-request DNS revalidation & IP pinning (`CURLOPT_RESOLVE`), redirect blocking, automatic incident opening after 2 consecutive failures, automatic recovery resolution, and manual **Check Now**.
- **Email & Telegram Notifications:** Queued SMTP HTML emails and Telegram Bot API alerts for outage detection, recovery, security events, and advanced monitoring alerts with retry backoff, secret redaction, idempotency deduplication, test triggers, and searchable delivery logs.
- **Reports, SLA Tracking & Exports:** Check-based uptime analytics, P50/P95/P99 response-time statistics, incident downtime summaries, global & per-monitor SLA tracking (`99%–99.99%` + custom targets), server-side PDF reports (`barryvdh/laravel-dompdf`), and formula-safe streaming CSV exports.
- **Public Status Pages & Maintenance Windows:** Unauthenticated, rate-limited, cached public status pages (`/status/{slug}`), custom branding & logo uploads, service groups, public incident timelines, and IANA timezone- & DST-aware scheduled maintenance windows.
- **External Heartbeat Monitoring:** Push-based cron/worker monitoring (`POST /api/v1/heartbeat/{token}`), SHA-256 hashed opaque tokens (shown once on creation/regeneration), missed-heartbeat scheduler (`uptimewatch:check-heartbeats`), incident/notification integration, and ready-to-copy `curl`/`bash`/Docker/PHP/Python integration snippets.
- **MFA & Advanced Account Security:** RFC 6238 TOTP Multi-Factor Authentication with QR code & manual setup key, 10 single-use hashed recovery codes, active session listing & revocation, password change workflow, authentication activity log, and optional security alert emails.
- **Advanced Monitoring & Performance Intelligence:**
  - **SSL/TLS Certificate Monitoring** with strict IP-pinned verification, SAN extraction, and `30/14/7/3/1`-day expiry alerts.
  - **Domain Expiry Monitoring** via cached RDAP lookups with explicit `unknown` vs `active` handling and manual expiry fallback.
  - **DNS Record Monitoring** (`A`, `AAAA`, `CNAME`, `MX`, `NS`, `TXT`, `CAA`) with deterministic normalization, drift history, and change acknowledgement.
  - **Response-Time Intelligence** with P50/P95/P99 charts, previous-period comparison, sudden spike detection, and configurable sustained-degradation thresholds.
  - **Website Content Monitoring** (`keyword_present`, `keyword_absent`, `page_title`, `text_fragment`, `content_change`) with SSRF pinning, safe `Content-Type` allowlisting, and `<= 512 KB` streaming caps.
  - **Maintenance-Aware Alert Suppression** and configurable 6-policy advanced alerting.
- **Production Hardening & Operations:** Private database backup command (`php artisan uptimewatch:backup`), security headers middleware, query optimization, and comprehensive deployment/security documentation.
