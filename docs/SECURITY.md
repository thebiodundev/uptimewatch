# UptimeWatch Security Architecture & Audit Report

This document summarizes the Stage 9 structured security audit of **UptimeWatch**, the confirmed findings, implemented mitigations, verification status, and known residual limitations. It is an engineering review—not a formal third-party penetration test or security certification.

---

## 1. Security Controls Reviewed

| Domain | Controls Verified |
| --- | --- |
| **Authentication** | Single-admin CLI-only provisioning (`uptimewatch:create-admin`), Laravel Sanctum SPA HTTP-only `SameSite=Lax` cookies, CSRF protection (`/sanctum/csrf-cookie`), Bcrypt (`BCRYPT_ROUNDS=12`), session ID regeneration on login, session invalidation + CSRF rotation on logout, login rate limiting (`5/min` per email+IP, `20/min` per IP). |
| **API Security** | `auth:sanctum` on all admin routes, `redirectGuestsTo` returning `401` JSON for unauthenticated `/api/*` requests, Form Request validation & explicit allow-listed mass assignment (`#[Fillable]`), sanitized JSON error responses without stack traces, rate limiting on manual checks (`10/min`), test notifications (`5/min`), and public status/health endpoints (`60/min`). |
| **Monitoring SSRF Defense** | `MonitorUrlValidator` enforces HTTP/HTTPS only, ports `80`/`443` only, rejects embedded credentials, obfuscated IPs, localhost/internal suffixes, RFC 1918/loopback/link-local/CGNAT/multicast/cloud metadata IPs, and re-resolves A/AAAA DNS immediately before every outbound check. `CurlHttpProbeClient` pins the validated IP via `CURLOPT_RESOLVE`, disables redirects (`CURLOPT_FOLLOWLOCATION=false`, `CURLOPT_MAXREDIRS=0`), disables cURL DNS caching (`CURLOPT_DNS_CACHE_TIMEOUT=0`), verifies TLS certificates (`SSL_VERIFYPEER=true`, `SSL_VERIFYHOST=2`), strips cookies/proxies, and caps header/body reads. |
| **Public Status Pages** | Unpublished or private pages strictly return `404` across all public endpoints (including logos). Sanitized DTOs omit private `monitor.url`, `last_error`, internal `incident.description`, and hidden/unassigned services. `PublicTextSanitizer` strips HTML/control chars to prevent stored XSS. |
| **Notifications** | SMTP password (`MAIL_PASSWORD`) and Telegram token (`TELEGRAM_BOT_TOKEN`) exist strictly in `backend/.env` and are never returned by APIs or rendered in frontend bundles. `SecretRedactor` scrubs secrets from logs and `notification_logs`. DB unique `idempotency_key` blocks duplicate alerts. |
| **File Uploads** | Status page logos accept raster `PNG`, `JPEG`, and `WebP` only (`32×32`–`2048×2048`, max 2 MB), explicitly blocking SVG (XSS) and executables, and serve binary images with `X-Content-Type-Options: nosniff`. |
| **Exports** | CSV exports stream via `cursor()` and neutralize spreadsheet formula injection (CWE-1236) on `=`, `+`, `-`, `@`, tab, CR prefixes. PDF generation disables remote resource loading (`isRemoteEnabled=false`) and bounds table sizes. |

---

## 2. Stage 9 Security Audit Findings & Mitigations

| ID | Severity | Finding | Impact | Fix Implemented | Verification |
| --- | --- | --- | --- | --- | --- |
| **SEC-01** | **High** | API responses lacked baseline HTTP security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HTTPS `HSTS`). | Increased exposure to clickjacking, MIME sniffing, and referrer leakage if reverse proxy headers were omitted. | Added global `SecurityHeadersMiddleware` in `backend/bootstrap/app.php` (sets HSTS conditionally on HTTPS requests). | Verified in `ProductionHardeningTest::test_security_headers_and_ipv6_ssrf_hardening`. |
| **SEC-02** | **Medium** | `MonitorUrlValidator` IPv6 filter did not explicitly block NAT64 (`64:ff9b::/96`), 6to4 (`2002::/16`), Teredo (`2001:0000::/32`), deprecated IPv4-compatible (`::/96`), site-local (`fec0::/10`), or Azure/AWS `metadata.azure.com` / `instance-data` hostnames; cURL did not explicitly zero `CURLOPT_DNS_CACHE_TIMEOUT`. | Potential SSRF edge cases on dual-stack or NAT64-enabled VPS hosts, or stale cURL DNS cache across long-running queue workers. | Hardened `MonitorUrlValidator::isBlockedIpv6()` & `BLOCKED_HOSTNAMES`; added `CURLOPT_DNS_CACHE_TIMEOUT=0` and `CURLOPT_REDIR_PROTOCOLS_STR` in `CurlHttpProbeClient`. | Verified in `ProductionHardeningTest` + existing `MonitoringEngineTest`. |
| **SEC-03** | **Medium** | `CheckMonitorJob::failed()`, `MonitorSchedulerService`, and `MonitorController::checkNow()` logged raw `$exception->getMessage()`. | Driver/network exceptions containing DSN passwords or tokens could be written to `laravel.log`. | Wrapped logged exception messages with `SecretRedactor::sanitize(...)`. | Code review + `ProductionHardeningTest`. |
| **SEC-04** | **Medium** | Maintenance timezone parsing did not reject nonexistent DST spring-forward times or deterministically document fall-back ambiguity; frontend prefilled `datetime-local` in UTC. | Misscheduled maintenance windows and confusing public announcements for non-UTC administrators. | Implemented `MaintenanceTimezoneService` (rejects nonexistent DST gaps, resolves fall-back overlap to earlier pre-transition instant) and `formatWallClockInTimeZone` on frontend. | Verified in `ProductionHardeningTest`, `timezone.test.ts`, and live browser tests (`Africa/Lagos`, `Europe/London`). |
| **SEC-05** | **Low** | CORS `exposed_headers` was empty, preventing cross-subdomain SPAs from reading `Content-Disposition` filenames on PDF/CSV downloads. | Degraded export UX if frontend/API run on distinct origins. | Added `'exposed_headers' => ['Content-Disposition']` in `backend/config/cors.php`. | Verified in `backend/config/cors.php`. |
| **SEC-06** | **Informational** | Frontend production bundle check confirmed zero secret environment variables (`VITE_*` contains only `VITE_API_BASE_URL=/api/v1`). | None. | Confirmed in build inspection; documented in `docs/PRODUCTION_DEPLOYMENT.md`. | Verified via `npm run build` and bundle inspection. |

---

## 3. Residual Risks & Operational Responsibilities

- **Reverse Proxy & TLS:** Deploy UptimeWatch strictly behind HTTPS (Nginx, Caddy, or Apache) with `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, and `APP_DEBUG=false`.
- **Single-Admin Model:** There is no multi-user RBAC or MFA built in yet; protect the administrator account with a strong unique password and restrict SSH/DB access via host firewall (`ufw`/`nftables`).
- **Database Credentials:** Use a dedicated least-privilege MySQL user (`uptimewatch_user`) restricted to `127.0.0.1` instead of `root`.
- **External Network Access:** Even with strict SSRF validation and IP pinning, run UptimeWatch in a network segment without unrestricted access to internal corporate infrastructure.
