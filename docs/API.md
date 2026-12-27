# UptimeWatch API Reference

## Conventions

- **Base URL (local development via Vite proxy):** `/api/v1`
- **Direct backend URL (local development):** `http://127.0.0.1:8000/api/v1`
- **Request headers:** Send `Accept: application/json` (and `Content-Type: application/json` for requests with a JSON body).
- **Response format:** All API responses return valid UTF-8 JSON (`Content-Type: application/json`).
- **Versioning:** All endpoints are prefixed with `/api/v1`.
- **Security:** API responses never expose database credentials, SMTP passwords, Telegram bot tokens, application keys, or internal server configuration.

---

## Error Responses

Errors under `/api/v1/*` always return JSON with a `message` field:

| HTTP Status | Meaning | Example Body |
| --- | --- | --- |
| `401 Unauthorized` | Authentication required | `{"message": "Unauthenticated."}` |
| `403 Forbidden` | Action not permitted | `{"message": "This action is unauthorized."}` |
| `404 Not Found` | Endpoint or resource does not exist | `{"message": "Resource not found."}` |
| `405 Method Not Allowed` | HTTP verb is not supported for the route | `{"message": "Method not allowed."}` |
| `409 Conflict` | Conflicting state (e.g., manual check already queued) | `{"message": "A check is already queued or running for this monitor."}` |
| `422 Unprocessable Entity` | Request validation failed | `{"message": "...", "errors": {...}}` |
| `429 Too Many Requests` | Rate limit exceeded | `{"message": "Too many attempts. Please try again later."}` |
| `500 Internal Server Error` | Unexpected server failure | `{"message": "An unexpected server error occurred."}` |

---

## Health & Authentication Endpoints

### Health Check (Liveness vs Readiness)
- `GET /api/v1/health` — Public **application liveness** probe (`{"status": "ok", "application": "UptimeWatch", "version": "1.0.0"}`). Fast, zero DB queries, never exposes environment or infrastructure metadata.
- `GET /api/v1/health/ready` — Public **dependency readiness** probe (rate-limited `throttle:public-status`). Verifies `application`, `database` (`SELECT 1`), `queue` (connection & table availability), and `scheduler` (heartbeat from `uptimewatch:dispatch-checks`). Returns HTTP `200` (`status: "ok"` or `"degraded"` when scheduler heartbeat is stale/not started) or HTTP `503 Service Unavailable` (`status: "unhealthy"`) when the database or queue backend is unreachable. Never leaks credentials, paths, or exception details.

### Sanctum SPA Authentication & Two-Step MFA
- `GET /sanctum/csrf-cookie` — Sets `XSRF-TOKEN` and session cookies (`204 No Content`).
- `POST /api/v1/auth/login` — Authenticates the single administrator (`throttle:login`). If MFA is disabled, regenerates session and returns `user`; if MFA is enabled, issues a 5-minute single-use session-bound challenge (`mfa_required: true`, `challenge_token`) without establishing a session.
- `POST /api/v1/auth/mfa/verify` — Verifies a 6-digit RFC 6238 TOTP code against the active session-bound challenge (`throttle:mfa-verify`), prevents TOTP replay, regenerates session, and completes login.
- `POST /api/v1/auth/mfa/recovery` — Verifies and atomically consumes a single-use recovery code against the active session-bound challenge (`throttle:mfa-verify`) to complete login.
- `GET /api/v1/auth/me` — Returns current administrator (`auth:sanctum`). Never exposes MFA secrets or recovery hashes.
- `POST /api/v1/auth/logout` — Records logout activity, invalidates session, and rotates CSRF token (`auth:sanctum`).

### Account Security Endpoints (`auth:sanctum`)
- `GET /api/v1/security/mfa` — Returns MFA status (`enabled`, `confirmed_at`, `has_pending_setup`, `remaining_recovery_codes`).
- `POST /api/v1/security/mfa/setup` — Generates an encrypted pending TOTP secret and returns local SVG QR data URI (`data:image/svg+xml;base64,...`) and manual setup key once.
- `DELETE /api/v1/security/mfa/setup` — Cancels unconfirmed MFA enrollment.
- `POST /api/v1/security/mfa/confirm` — Verifies initial 6-digit TOTP code, activates MFA, and returns 10 single-use recovery codes **once**.
- `POST /api/v1/security/mfa/recovery-codes/regenerate` — Requires a fresh valid 6-digit TOTP code, invalidates old recovery codes, and returns 10 new recovery codes **once**.
- `POST /api/v1/security/mfa/disable` — Requires `current_password` plus a valid 6-digit TOTP `code` or unused `recovery_code` to disable MFA and delete all recovery codes.
- `GET /api/v1/security/sessions` — Lists active non-expired administrator sessions with `is_current`, IP address, browser/OS label, and last activity.
- `DELETE /api/v1/security/sessions/{sessionId}` — Revokes a specific non-current session.
- `POST /api/v1/security/sessions/revoke-others` — Revokes all other active sessions and non-current Sanctum tokens.
- `POST /api/v1/security/sessions/revoke-all` — Revokes all sessions including current and signs out.
- `GET /api/v1/security/activity` — Paginated, filterable authentication & security activity audit log (`event_type`, `per_page`).
- `PUT /api/v1/security/password` — Validates current password and strong new passphrase (12+ chars, mixed case, number, symbol), updates password, and revokes all other sessions.
- `GET /api/v1/security/notifications` & `PUT /api/v1/security/notifications` — Read and update optional security alert toggles (new device login, suspicious failed logins, MFA changes, password changes).

---

## Monitoring & Incidents Endpoints (`auth:sanctum`)

- `GET /api/v1/dashboard/overview?range=24h|7d|30d|90d` — Real-time summary metrics, uptime & response-time series, monitor rows, recent incidents, recent activity (checks, incidents, and notifications), and `notifications` summary counts (`emailEnabled`, `telegramEnabled`, `sentCount`, `failedCount`, `pendingCount`).
- `GET /api/v1/monitors` — Paginated monitor list (`search`, `status=active|paused`, `per_page`).
- `POST /api/v1/monitors` — Create monitor with strict SSRF & DNS validation.
- `GET /api/v1/monitors/{monitor}` — View single monitor.
- `PUT /api/v1/monitors/{monitor}` — Update monitor configuration.
- `DELETE /api/v1/monitors/{monitor}` — Soft-delete monitor while preserving historical checks and incidents.
- `PATCH /api/v1/monitors/{monitor}/pause` — Pause scheduled monitoring.
- `PATCH /api/v1/monitors/{monitor}/resume` — Resume scheduled monitoring and schedule the next check.
- `POST /api/v1/monitors/{monitor}/check-now` — Queue an immediate monitoring job (`202 Accepted`, rate-limited via `throttle:monitor-check-now`).
- `GET /api/v1/monitors/{monitor}/checks` — Paginated check history for a monitor (`from`, `to`, `status=up|down`).
- `GET /api/v1/monitors/{monitor}/incidents` — Paginated incidents for a monitor (`from`, `to`, `status=open|resolved`).
- `GET /api/v1/checks` — Paginated global check history (`monitor_id`, `status`, `from`, `to`).
- `GET /api/v1/incidents` — Paginated global incidents (`monitor_id`, `heartbeat_monitor_id`, `source_type=website|heartbeat`, `status`, `from`, `to`).
- `GET /api/v1/incidents/{incident}` — Detailed incident view including website or heartbeat monitor reference and outage duration.

---

## External Heartbeat Monitoring Endpoints

### Public Token-Authenticated Endpoint
- `POST /api/v1/heartbeat/{token}` — Public, unauthenticated endpoint authenticated solely by an opaque `uwhb_<48-hex>` secret token (`throttle:heartbeat-ping`: 60/min per token hash, 120/min per IP). Returns `200 {"status": "ok", "received_at": "..."}` on success, `409` if paused, or `404` for invalid/revoked/deleted tokens.

### Administrator Heartbeat Endpoints (`auth:sanctum`)
- `GET /api/v1/heartbeats` — Paginated heartbeat monitor list with summary counts (`search`, `status=all|healthy|down|pending|paused`, `per_page`). Never exposes `token_hash`.
- `POST /api/v1/heartbeats` — Create a heartbeat monitor and return the plaintext secret token **once** in `setup.token` and `setup.endpoint_url`.
- `GET /api/v1/heartbeats/{heartbeatMonitor}` — View heartbeat monitor details (masked `token_prefix` only).
- `PUT /api/v1/heartbeats/{heartbeatMonitor}` — Update name, description, `expected_interval_minutes`, and `grace_period_minutes`.
- `PATCH /api/v1/heartbeats/{heartbeatMonitor}/pause` & `PATCH /api/v1/heartbeats/{heartbeatMonitor}/resume` — Pause or resume scheduled overdue checks.
- `POST /api/v1/heartbeats/{heartbeatMonitor}/regenerate-token` — Immediately revoke the previous token and issue a new one-time secret in `setup`.
- `DELETE /api/v1/heartbeats/{heartbeatMonitor}` — Soft-delete a heartbeat monitor and invalidate its endpoint.
- `GET /api/v1/heartbeats/{heartbeatMonitor}/events` — Paginated incoming heartbeat event history.
- `GET /api/v1/heartbeats/{heartbeatMonitor}/incidents` — Paginated missed-heartbeat incidents.

---

## Public Status Page Endpoints (Unauthenticated, Read-Only)

All public endpoints are rate-limited (`throttle:public-status`, default `60/min` per IP), require `is_published = true` and `is_public = true` (returning `404` otherwise), strip HTML tags to prevent stored XSS, and never expose private monitor URLs, internal exception messages, SMTP/Telegram credentials, or hidden/unassigned services.

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/api/v1/public/status-pages/{slug}` | Page branding, aggregated overall status, visible service groups & services, active public incidents, active/upcoming maintenance, last updated timestamp |
| `GET` | `/api/v1/public/status-pages/{slug}/history?days=7\|30` | Check-based daily uptime bars and per-service availability (`null` when 0 checks exist) |
| `GET` | `/api/v1/public/status-pages/{slug}/incidents?page=1&per_page=10` | Paginated public incidents (`is_public = true`) for assigned visible monitors with public updates & resolution messages |
| `GET` | `/api/v1/public/status-pages/{slug}/maintenance` | Public in-progress, upcoming, and completed maintenance windows with timezone-formatted times |
| `GET` | `/api/v1/public/status-pages/{slug}/logo` | Binary image response (`PNG`/`JPEG`/`WebP` only, `X-Content-Type-Options: nosniff`) for published public page logo |

---

## Administrator Status Page Endpoints (`auth:sanctum`)

- `GET /api/v1/status-pages`, `POST /api/v1/status-pages`, `GET /api/v1/status-pages/{statusPage}`, `PUT /api/v1/status-pages/{statusPage}`, `DELETE /api/v1/status-pages/{statusPage}`
- `PATCH /api/v1/status-pages/{statusPage}/publish` & `PATCH /api/v1/status-pages/{statusPage}/unpublish`
- `POST /api/v1/status-pages/{statusPage}/logo`, `DELETE /api/v1/status-pages/{statusPage}/logo`, `GET /api/v1/status-pages/{statusPage}/logo`
- `GET /api/v1/status-pages/{statusPage}/preview?days=7|30` — Preview unpublished status pages without making them publicly accessible
- `POST /api/v1/status-pages/{statusPage}/groups`, `PUT /api/v1/status-pages/{statusPage}/groups/{group}`, `DELETE /api/v1/status-pages/{statusPage}/groups/{group}`
- `POST /api/v1/status-pages/{statusPage}/groups/{group}/services`, `PUT /api/v1/status-pages/{statusPage}/services/{service}`, `DELETE /api/v1/status-pages/{statusPage}/services/{service}`
- `GET/POST /api/v1/status-pages/{statusPage}/maintenance`, `PUT/DELETE /api/v1/status-pages/{statusPage}/maintenance/{maintenance}`, `PATCH .../complete`, `PATCH .../cancel`
- `POST /api/v1/incidents` — Create a manual/public incident announcement
- `PUT /api/v1/incidents/{incident}/public` — Toggle `is_public` and manage `public_title`, `public_description`, and `public_resolution_message`
- `POST /api/v1/incidents/{incident}/updates` — Post an incident timeline update (`investigating`, `identified`, `monitoring`, `update`, `resolved`)
- `PATCH /api/v1/incidents/{incident}/resolve` — Resolve an incident with an optional `public_resolution_message`

---

## Reports & Analytics Endpoints (`auth:sanctum`)

All reporting endpoints require Sanctum administrator authentication, store and query timestamps in UTC, convert display labels to the configured `REPORT_TIMEZONE` (`UTC` by default), and accept standard filter parameters:

- `range`: `24h` | `7d` | `30d` (default) | `90d` | `this_month` | `last_month` | `custom`
- `from`, `to`: Required when `range=custom` (`YYYY-MM-DD` inclusive of `00:00:00`–`23:59:59`, or ISO-8601; max span `366` days)
- `monitor_id`: Optional monitor ID to scope a report to a single website
- `sla_target`: Optional ad-hoc SLA target override (`50.0`–`99.999`)

### Endpoints

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/api/v1/reports/overview` | Consolidated summary, uptime ranking, response-time stats & percentiles, incident analytics, SLA tracking, and time-bucketed trends |
| `GET` | `/api/v1/reports/uptime` | Uptime summary, trends, and paginated monitor uptime ranking (`page`, `per_page`) |
| `GET` | `/api/v1/reports/response-times` | Avg, min, max, median, P95 (`≥5` samples), P99 (`≥20` samples), previous-period comparison, trends, and slowest monitors |
| `GET` | `/api/v1/reports/incidents` | Incident analytics (resolved & ongoing duration clamped to window), unreliable/highest-failure monitors, and paginated incidents |
| `GET` | `/api/v1/reports/monitors/{monitor}` | Detailed single-monitor report including paginated `recent_checks` (`checks_page`) and `incident_history` (`incidents_page`) |
| `GET` | `/api/v1/reports/sla` | Global & per-monitor SLA target compliance and incident downtime budgets |
| `PUT` | `/api/v1/reports/sla` | Persist global SLA target (`{"global_sla_target_percent": 99.9}`) |
| `GET` | `/api/v1/reports/availability-trends` | Hourly (`≤48h`), daily (`≤95d`), or monthly (`>95d`) availability & response-time trend buckets |
| `GET` | `/api/v1/reports/export/pdf` | Generates and downloads an A4 branded PDF report (`application/pdf`) |
| `GET` | `/api/v1/reports/export/csv` | Streams UTF-8 CSV (`text/csv; charset=UTF-8`) with formula-injection protection; `type` = `monitors` \| `uptime` \| `checks` \| `incidents` \| `response_times` |

### Example Requests

```bash
# Consolidated 30-day report overview
curl -s -H "Accept: application/json" -b cookies.txt \
  "http://127.0.0.1:8000/api/v1/reports/overview?range=30d"

# Custom inclusive date range for a specific monitor
curl -s -H "Accept: application/json" -b cookies.txt \
  "http://127.0.0.1:8000/api/v1/reports/monitors/1?range=custom&from=2026-12-01&to=2026-12-27"

# Update persisted global SLA target
curl -s -X PUT -H "Accept: application/json" -H "Content-Type: application/json" \
  -b cookies.txt -d '{"global_sla_target_percent":99.95}' \
  "http://127.0.0.1:8000/api/v1/reports/sla"

# Download PDF report
curl -s -L -b cookies.txt -o uptimewatch-report.pdf \
  "http://127.0.0.1:8000/api/v1/reports/export/pdf?range=30d"

# Download streamed CSV of monitoring checks
curl -s -L -b cookies.txt -o checks.csv \
  "http://127.0.0.1:8000/api/v1/reports/export/csv?range=7d&type=checks"
```

---

## Notification Endpoints (`auth:sanctum`)

All notification endpoints require administrator authentication via Sanctum cookies and never return SMTP passwords or Telegram bot tokens.

### 1. Get Notification Settings

- **Method:** `GET`
- **Path:** `/api/v1/notifications/settings`
- **Success Response (`200 OK`):**
  ```json
  {
    "data": {
      "email_enabled": true,
      "email_recipient": "admin@example.com",
      "email_notify_down": true,
      "email_notify_recovered": true,
      "telegram_enabled": false,
      "telegram_chat_id": "123456789",
      "telegram_notify_down": true,
      "telegram_notify_recovered": true,
      "notify_on_down": true,
      "notify_on_recovery": true,
      "max_retry_attempts": 3,
      "retry_backoff_seconds": 30,
      "updated_at": "2026-12-27T11:30:00.000000Z",
      "server_config": {
        "mail_mailer": "smtp",
        "mail_from_address": "alerts@example.com",
        "mail_from_name": "UptimeWatch",
        "smtp_configured": true,
        "telegram_bot_configured": true,
        "telegram_default_chat_id": "123456789"
      }
    }
  }
  ```

### 2. Update Notification Settings

- **Method:** `PUT`
- **Path:** `/api/v1/notifications/settings`
- **Request Body:**
  ```json
  {
    "email_enabled": true,
    "email_recipient": "admin@example.com",
    "email_notify_down": true,
    "email_notify_recovered": true,
    "telegram_enabled": true,
    "telegram_chat_id": "123456789",
    "telegram_notify_down": true,
    "telegram_notify_recovered": true,
    "max_retry_attempts": 3,
    "retry_backoff_seconds": 30
  }
  ```
- **Validation Rules:**
  - `email_recipient` is required and must be a valid email when `email_enabled` is `true`.
  - `telegram_chat_id` is required (unless `TELEGRAM_CHAT_ID` is set in `.env`) and must match `/^-?\d{5,20}$/` when `telegram_enabled` is `true`.
  - `max_retry_attempts`: integer `1..5`.
  - `retry_backoff_seconds`: integer `10..600`.
- **Success Response (`200 OK`):** Updated settings resource with `"message": "Notification settings updated successfully."`.

### 3. Queue Test Email Notification

- **Method:** `POST`
- **Path:** `/api/v1/notifications/test/email`
- **Rate Limit:** `5` requests per minute per IP (`throttle:notification-test`).
- **Request Body (optional override):**
  ```json
  {
    "recipient": "admin@example.com"
  }
  ```
- **Success Response (`202 Accepted`):** Creates a `pending` `NotificationLog` record and dispatches `SendEmailNotificationJob`.

### 4. Queue Test Telegram Notification

- **Method:** `POST`
- **Path:** `/api/v1/notifications/test/telegram`
- **Rate Limit:** `5` requests per minute per IP (`throttle:notification-test`).
- **Request Body (optional override):**
  ```json
  {
    "chat_id": "123456789"
  }
  ```
- **Preconditions:** Returns `422 Unprocessable Entity` if `TELEGRAM_BOT_TOKEN` is not configured in `backend/.env` or no valid chat ID is supplied.
- **Success Response (`202 Accepted`):** Creates a `pending` `NotificationLog` record and dispatches `SendTelegramNotificationJob`.

### 5. List Notification Logs

- **Method:** `GET`
- **Path:** `/api/v1/notifications/logs`
- **Query Parameters:**
  - `page` (default `1`), `per_page` (`1..100`, default `15`)
  - `channel`: `email` | `telegram`
  - `status`: `pending` | `sent` | `failed`
  - `event_type`: `monitor_down` | `monitor_recovered` | `test`
  - `search`: filters by recipient, subject, message, or monitor name
  - `from`, `to`: ISO date/time filters
- **Success Response (`200 OK`):** Paginated list of sanitized `NotificationLog` resources plus `meta` counts (`sent_count`, `failed_count`, `pending_count`).

### 6. Show Notification Log

- **Method:** `GET`
- **Path:** `/api/v1/notifications/logs/{log}`
- **Success Response (`200 OK`):** Single sanitized `NotificationLog` resource.

---

## Stage 12 — Advanced Monitoring & Performance Intelligence (`/api/v1/advanced-monitoring/*`)

All endpoints require administrator authentication (`auth:sanctum`).

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/api/v1/advanced-monitoring/overview` | Summary counts across SSL, Domains, DNS, Performance, Content, alert policies, and recent incidents |
| `GET` / `PUT` | `/api/v1/advanced-monitoring/alert-policies` | Read or update the 6 advanced monitoring alert policy toggles |
| `GET` / `POST` | `/api/v1/advanced-monitoring/ssl` | List (paginated/searchable/filterable) or create SSL certificate monitors |
| `PUT` / `DELETE` | `/api/v1/advanced-monitoring/ssl/{id}` | Update or delete an SSL monitor |
| `POST` | `/api/v1/advanced-monitoring/ssl/{id}/check-now` | Trigger an immediate TLS certificate inspection |
| `GET` | `/api/v1/advanced-monitoring/ssl/{id}/history` | Retrieve SSL certificate check history |
| `GET` / `POST` | `/api/v1/advanced-monitoring/domains` | List or create RDAP domain expiry monitors (with optional manual expiry fallback) |
| `PUT` / `DELETE` | `/api/v1/advanced-monitoring/domains/{id}` | Update (including manual expiry date) or delete a domain monitor |
| `POST` | `/api/v1/advanced-monitoring/domains/{id}/refresh` | Trigger an immediate cache-bypassing RDAP lookup |
| `GET` | `/api/v1/advanced-monitoring/domains/{id}/history` | Retrieve domain lookup history |
| `GET` / `POST` | `/api/v1/advanced-monitoring/dns` | List or create DNS record monitors (`A`, `AAAA`, `CNAME`, `MX`, `NS`, `TXT`, `CAA`) |
| `PUT` / `DELETE` | `/api/v1/advanced-monitoring/dns/{id}` | Update or delete a DNS monitor |
| `POST` | `/api/v1/advanced-monitoring/dns/{id}/check-now` | Trigger an immediate DNS lookup and diff check |
| `POST` | `/api/v1/advanced-monitoring/dns/{id}/acknowledge` | Acknowledge detected DNS drift as the new expected baseline |
| `GET` | `/api/v1/advanced-monitoring/dns/{id}/history` | Retrieve DNS change history |
| `GET` | `/api/v1/advanced-monitoring/performance` | P50/P95/P99 latency analytics, period comparison, spike & slow monitor breakdown (`range=24h|7d|30d`) |
| `PUT` | `/api/v1/advanced-monitoring/performance/monitors/{monitor}/thresholds` | Configure per-monitor `latency_threshold_ms` and `latency_consecutive_threshold` |
| `GET` / `POST` | `/api/v1/advanced-monitoring/content` | List or create website content monitoring rules (`keyword_present`, `keyword_absent`, `page_title`, `text_fragment`, `content_change`) |
| `PUT` / `DELETE` | `/api/v1/advanced-monitoring/content/{id}` | Update or delete a content monitor |
| `POST` | `/api/v1/advanced-monitoring/content/{id}/check-now` | Trigger an immediate safe content inspection |
| `GET` | `/api/v1/advanced-monitoring/content/{id}/history` | Retrieve content check history |
