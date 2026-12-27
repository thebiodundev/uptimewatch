# Security Policy

## Supported Versions

| Version | Supported |
| --- | --- |
| `1.x` (`main`) | Yes |

## Reporting a Vulnerability

If you discover a security vulnerability in UptimeWatch, please **do not open a public GitHub issue** with exploit details.

Instead, report it privately via GitHub Security Advisories on this repository (`Security` -> `Advisories` -> `Report a vulnerability`), or contact the repository maintainer (`@thebiodundev`) directly.

Please include:
- A clear description of the issue and its potential impact.
- Step-by-step reproduction instructions or a minimal proof of concept.
- Affected endpoints, components, or configuration conditions.

## Security Architecture Highlights

UptimeWatch is designed as a single-administrator, self-hosted platform with defense-in-depth protections:

- **SSRF & DNS Rebinding Protection:** Every outbound HTTP probe, TLS certificate check, and website content inspection re-resolves DNS immediately before connecting, rejects localhost, private/RFC 1918, loopback, link-local, cloud metadata, and reserved IP ranges, pins the validated IP address, and disables automatic redirect following.
- **Strict TLS Verification:** Certificate monitoring never disables peer or hostname verification.
- **Content Fetch Isolation:** Website content checks enforce an allowlisted textual `Content-Type`, a hard `<= 512 KB` streaming cap, never execute JavaScript, and never store raw HTML bodies in the database.
- **Account Security:** Laravel Sanctum SPA cookie authentication, CSRF protection, login and MFA rate limiting, RFC 6238 TOTP MFA with encrypted secrets at rest, single-use hashed recovery codes, session management, and security audit logging.
- **Secret Handling:** SMTP passwords, Telegram bot tokens, heartbeat tokens, MFA secrets, and recovery codes are never committed to Git, never exposed in API responses, and redacted from logs.

For full details, see [docs/SECURITY.md](docs/SECURITY.md) and [docs/ACCOUNT_SECURITY.md](docs/ACCOUNT_SECURITY.md).

> **Note:** UptimeWatch follows security engineering best practices, but has not undergone a third-party security audit or certification. Always deploy behind HTTPS (Nginx/Caddy) with `APP_DEBUG=false`, strong database credentials, and regular OS/runtime updates.
