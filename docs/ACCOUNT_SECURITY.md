# Account Security & Multi-Factor Authentication Guide

**UptimeWatch** protects its single-administrator account with RFC 6238 TOTP Multi-Factor Authentication (MFA), single-use recovery codes, server-side session management, authentication activity auditing, strong password updates, and queued security notifications.

---

## 1. TOTP Multi-Factor Authentication (MFA)

### Supported Authenticator Apps
UptimeWatch implements standard RFC 6238 Time-Based One-Time Passwords (`pragmarx/google2fa` with 160-bit Base32 secrets, 6 digits, 30-second interval, ±30s clock-drift window):
- **Google Authenticator**
- **Microsoft Authenticator**
- **Authy**
- **1Password / Bitwarden / Apple Passwords** and any RFC 6238-compatible TOTP app

### Enrollment Flow
1. Open **Settings** (`/settings`) and click **Set Up Authenticator**.
2. UptimeWatch generates a cryptographically secure 32-character Base32 secret (encrypted at rest via Laravel's `encrypted` cast in `users.mfa_pending_secret`) and renders a local SVG QR code (`bacon/bacon-qr-code` — zero third-party QR image services).
3. Scan the QR code with your authenticator app or copy the formatted manual setup key.
4. Enter the current 6-digit code and click **Verify & Activate MFA**.
5. Save the **10 one-time recovery codes** immediately (copy, download `.txt`, or print) before closing the modal.

### Two-Step Login Architecture
- When MFA is enabled, `POST /api/v1/auth/login` verifies the password in constant time without establishing an authenticated session.
- Instead, it creates a short-lived (**5-minute**), **single-use**, **session-bound** server-side challenge (`mfa_challenges` storing only `SHA-256(challenge_token)`) and redirects the browser to `/login/mfa`.
- All protected endpoints (`/api/v1/auth/me`, `/api/v1/monitors`, `/api/v1/security/*`, etc.) reject requests with `401 Unauthorized` until `POST /api/v1/auth/mfa/verify` or `POST /api/v1/auth/mfa/recovery` succeeds.
- **TOTP Replay Prevention:** The last accepted 30-second time step is recorded in `users.mfa_last_used_window`; replaying a previously accepted code in the same or earlier time step is rejected.
- **Rate Limiting:** MFA verification endpoints are rate-limited (`throttle:mfa-verify`: 6 attempts/min per challenge+IP and 20/min per IP) and challenges auto-lock after 5 failed attempts.

---

## 2. Recovery Codes

- Enrollment generates **10 high-entropy single-use recovery codes** formatted `XXXXX-XXXXX` using an unambiguous uppercase alphabet.
- Only `SHA-256` hashes are stored in `mfa_recovery_codes`; plaintext codes are displayed **once** and never returned again.
- Each code is atomically validated (constant-time `hash_equals` inside `DB::transaction` + `lockForUpdate`) and permanently invalidated upon use.
- **Regeneration** (`POST /api/v1/security/mfa/recovery-codes/regenerate`) requires a fresh 6-digit TOTP code and immediately invalidates all previous unused codes.
- **Disabling MFA** (`POST /api/v1/security/mfa/disable`) requires **both** the administrator's current password AND a valid 6-digit TOTP code or unused recovery code.

---

## 3. Session Management

- **Settings → Active Sessions** reads Laravel's database `sessions` table filtered strictly to non-expired sessions (`last_activity >= now - SESSION_LIFETIME`).
- Displays a clear **Current Session** badge, parsed browser/OS label (no intrusive device fingerprinting), IP address (visible only to the authenticated administrator), and last activity timestamp.
- Supports:
  - Revoking a single non-current session (`DELETE /api/v1/security/sessions/{sessionId}`)
  - Revoking **all other sessions** and non-current Sanctum tokens (`POST /api/v1/security/sessions/revoke-others`) without signing out your current browser
  - Revoking **all sessions** including the current browser (`POST /api/v1/security/sessions/revoke-all`)

---

## 4. Authentication & Security Activity Log

Every security-relevant authentication event is recorded in `auth_activities` with timestamp, IP address, parsed browser/platform, and strictly sanitized metadata (passwords, TOTP codes, recovery codes, and secrets are never stored):
- `login_succeeded`, `login_failed`
- `mfa_challenge_issued`, `mfa_verified`, `mfa_failed`
- `recovery_code_used`, `recovery_codes_regenerated`
- `mfa_enabled`, `mfa_disabled`
- `logout`, `session_revoked`
- `password_changed`

View, filter, and paginate activity directly in **Settings → Authentication & Security Activity**.

---

## 5. Password Management

- Update your administrator password in **Settings → Change Password** (`PUT /api/v1/security/password`).
- Enforces strong passphrases: minimum **12 characters** with uppercase, lowercase, number, and symbol, distinct from the current password.
- Uses Laravel's secure password hashing, rotates `remember_token`, regenerates the current session ID, invalidates **all other active sessions**, logs `password_changed`, and queues a security alert notification.

---

## 6. Security Notifications

Optional queued notifications integrate directly with UptimeWatch's existing Email (SMTP) and Telegram notification channels (configured in `/notifications`) and never block login or security operations:
- **New browser/device sign-in**
- **Suspicious failed sign-in attempts** (5+ failed login/MFA attempts within 15 minutes, deduplicated per 30-minute window)
- **MFA enabled or disabled**
- **Administrator password changed**

---

## 7. Production & Deployment Recommendations

- Run UptimeWatch strictly behind **HTTPS** with `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, and `SESSION_DRIVER=database` (required for active session listing and revocation).
- Keep your server clock synchronized via **NTP / `chrony` / `systemd-timesyncd`** so TOTP 30-second windows stay accurate.
- Protect `APP_KEY` carefully: `users.mfa_secret` is encrypted using `APP_KEY` via Laravel's `encrypted` cast. Back up `APP_KEY` securely in your secret manager (never commit `.env` to Git).
- Store your 10 printed/downloaded recovery codes in an encrypted password manager or offline safe.
