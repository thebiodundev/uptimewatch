# UptimeWatch — Advanced Monitoring & Performance Intelligence (Stage 12)

Stage 12 extends UptimeWatch beyond HTTP availability and external heartbeats with five deeply integrated monitoring pillars, maintenance-aware alert suppression, configurable alert policies, and sanitized public status page signals.

---

## 1. SSL/TLS Certificate Monitoring

- **Engine:** `App\Services\AdvancedMonitoring\SslMonitoringService` + `NativeSslInspector`
- **Security Guarantees:**
  - Reuses `MonitorUrlValidator::resolveAndValidate()` immediately before connecting to block localhost, RFC 1918 private IPs, loopback, link-local, cloud metadata, and DNS rebinding.
  - Connects to the validated pinned IP using TLS SNI (`peer_name` preserved as the original hostname).
  - **Never disables TLS verification** (`verify_peer => true`, `verify_peer_name => true`, `allow_self_signed => false`).
  - Hard connection timeout enforced.
- **Extracted Metadata:** Issuer, Subject, SAN list, validity window (`valid_from_at`, `expires_at`), and `days_remaining`.
- **Alert Thresholds:** Default `[30, 14, 7, 3, 1]` days before expiry plus `expired` and invalid/hostname-mismatch errors.
- **Deduplication & Recovery:** Alerts fire once per crossed threshold (and again only when crossing a tighter threshold or expiring). Renewed valid certificates automatically resolve the open incident and send a recovery alert.

---

## 2. Domain Expiry Monitoring (RDAP)

- **Engine:** `App\Services\AdvancedMonitoring\DomainMonitoringService` + `HttpRdapClient`
- **RDAP Support:** Queries authoritative RDAP servers for common TLDs (`.com`, `.net`, `.org`, `.io`, `.dev`, `.app`, `.co`, `.ai`, `.me`, `.xyz`, `.info`, `.biz`) with `https://rdap.org/domain/{domain}` fallback.
- **Caching & Rate Limits:** Successful lookups are cached for 6 hours; failed/429 responses are cached for 15 minutes to respect registry rate limits. Manual **Refresh** bypasses the cache.
- **No Fabricated Dates:** If a TLD registry omits expiration dates or is unavailable, status is explicitly marked `unknown` (`expiry_source: "unknown"`) rather than `active`. Administrators can optionally enter a `manual_expires_at` override (`expiry_source: "manual"`) when RDAP cannot supply a date.
- **Alert Thresholds:** Configurable, defaulting to `[30, 14, 7, 3, 1]` days before expiry plus `expired`.

---

## 3. DNS Record Monitoring

- **Engine:** `App\Services\AdvancedMonitoring\DnsMonitoringService` + `NativeDnsLookup`
- **Supported Record Types:** `A`, `AAAA`, `CNAME`, `MX`, `NS`, `TXT`, `CAA`.
- **Deterministic Normalization:**
  - Trailing dots removed on `CNAME`, `NS`, and `MX` targets; case normalized.
  - `AAAA` IPv6 addresses canonicalized via `inet_pton`/`inet_ntop`.
  - `TXT` outer quotes stripped; `CAA` whitespace/case normalized.
  - Values deduplicated and sorted lexicographically so DNS response ordering **never** causes false alerts.
- **Drift Detection & Acknowledgement:** Unexpected changes (`changed`), missing records (`missing`), and resolution failures (`error`) open incidents and record change history. Administrators can click **Acknowledge** to accept the current records as the new expected baseline and resolve the incident.
- **Privacy:** Sensitive `TXT` record contents are never included in public status pages or alert summary diffs.

---

## 4. Response-Time Intelligence

- **Engine:** `App\Services\AdvancedMonitoring\PerformanceIntelligenceService`
- **Metrics Computed from Real Checks:** Average, minimum, maximum, P50 (median), P95, and P99 latency across `24h`, `7d`, and `30d` windows, plus previous-period delta comparison and bucketed historical charts (no invented points for empty intervals).
- **Sustained Degradation & Spike Detection:**
  - Each monitor supports configurable `latency_threshold_ms` (default `2000` ms) and `latency_consecutive_threshold` (default `3` consecutive slow checks).
  - Isolated spikes are flagged as `has_spike` (>= 2.5× baseline and >= 500 ms) without spamming outage alerts.
  - Sustained degradation opens a performance incident and sends an alert once the consecutive threshold is reached, automatically recovering when latency returns below threshold.

---

## 5. Website Content Monitoring

- **Engine:** `App\Services\AdvancedMonitoring\ContentMonitoringService` + `CurlSafeContentFetcher`
- **Supported Rules:**
  - `keyword_present` (case-insensitive substring match on normalized text)
  - `keyword_absent` (alert when prohibited phrase appears)
  - `page_title` (`<title>` contains expected text)
  - `text_fragment` (exact case-sensitive match)
  - `content_change` (SHA-256 hash comparison of normalized text)
- **Security Controls:**
  - Full `MonitorUrlValidator::resolveAndValidate()` SSRF & DNS-rebinding defense with `CURLOPT_RESOLVE` IP pinning.
  - Automatic redirects disabled (`CURLOPT_FOLLOWLOCATION => false`).
  - Strict TLS verification enabled.
  - Safe `Content-Type` allowlist (`text/html`, `text/plain`, `application/json`, `application/xml`, `text/xml`, `application/xhtml+xml`, RSS/Atom) — binaries, archives, media, and executables are rejected immediately.
  - Hard streaming response size cap (`<= 512 KB`, default `256 KB`).
  - Never executes JavaScript and never stores raw HTML bodies in the database (only page title, SHA-256 hash, bytes read, and concise status summary).

---

## 6. Maintenance-Aware Alert Suppression

- `MaintenanceSuppressionService` checks active UTC `MaintenanceWindow` records (respecting configured IANA timezones and DST transitions from Stage 9).
- During active maintenance:
  - Real monitoring checks continue executing and saving accurate history (never fabricating healthy checks).
  - Incidents are recorded with `suppressed_by_maintenance = true`.
  - Email and Telegram alerts are suppressed until maintenance ends, then resume normally without duplicate alert storms.

---

## 7. Scheduler, Queue & Alert Policies

- **Artisan Command:** `php artisan uptimewatch:dispatch-advanced-checks`
- **Schedule:** Runs `everyMinute()->withoutOverlapping(2)` in `backend/routes/console.php`, dispatching queued jobs (`CheckSslMonitorJob`, `CheckDomainMonitorJob`, `CheckDnsMonitorJob`, `CheckContentMonitorJob`) protected by `WithoutOverlapping`.
- **Alert Policies:** Six configurable toggles in `notification_settings` (`adv_notify_ssl_expiry`, `adv_notify_ssl_errors`, `adv_notify_domain_expiry`, `adv_notify_dns_changes`, `adv_notify_slow_response`, `adv_notify_content_failures`) reuse the existing Email & Telegram notification channels with idempotent deduplication keys and isolated error handling.

---

## 8. Public Status Page Privacy

- Advanced monitors default to `is_public_exposed = false`.
- When explicitly opted in, `PublicStatusPageService::buildSanitizedAdvancedServices()` emits **only**: `id`, `category`, `name`, sanitized `status`, `status_label`, and `last_checked_at`.
- It **never** exposes private URLs, hostnames, SAN lists, registrar data, TXT record values, page content, or internal error messages.
