# External Heartbeat Monitoring Guide

**UptimeWatch External Heartbeat Monitoring** (push / dead-man's-switch monitoring) lets external cron jobs, Laravel scheduled commands, database backups, queue workers, and background scripts report successful execution to UptimeWatch.

If an expected heartbeat fails to arrive before `next_expected_at + grace_period_minutes`, UptimeWatch marks the heartbeat monitor **DOWN**, opens a single `source_type = "heartbeat"` incident, and dispatches queued **Email** and **Telegram** outage alerts. As soon as the next valid heartbeat arrives, the incident automatically resolves and queued recovery alerts are sent.

---

## 1. How It Works

1. **Create a Heartbeat Monitor** in the dashboard (`/heartbeats`) with:
   - **Name** & optional **Description**
   - **Expected Interval (minutes):** `1` to `43,200` (up to 30 days)
   - **Grace Period (minutes):** `0` to `1,440` (up to 24 hours)
2. **Save the One-Time Endpoint URL** shown immediately after creation:
   ```text
   POST https://your-uptimewatch-host/api/v1/heartbeat/uwhb_<48-hex-chars>
   ```
   - A brand-new heartbeat monitor starts in `pending` (`Awaiting Ping`) so it does not falsely alert before you finish wiring up your script.
   - Upon receiving its first valid `POST`, its status becomes `up` (`Healthy`) and `next_expected_at` is set to `received_at + expected_interval_minutes`.
3. **Missed Heartbeat Detection (Laravel Scheduler):**
   - `php artisan uptimewatch:check-heartbeats` runs every minute via Laravel Scheduler (`withoutOverlapping(2)`).
   - It scans active, non-deleted monitors with `next_expected_at <= now` in bounded chunks (`chunkById(100)`), locking each due row inside a DB transaction.
   - Only when `now > next_expected_at + grace_period_minutes` does it mark the monitor `down`, create **one** open incident (preventing duplicate incidents across repeated scheduler runs), and enqueue Email/Telegram DOWN notifications outside the DB transaction.
4. **Automatic Recovery:**
   - When a valid `POST /api/v1/heartbeat/{token}` arrives for a `down` monitor, UptimeWatch atomically records the `HeartbeatEvent`, marks the monitor `up`, recalculates `next_expected_at`, resolves the open incident (`resolved_at`), and enqueues Email/Telegram RECOVERY notifications.

---

## 2. Token Security Model

- **Cryptographic Entropy:** Every token is `uwhb_` + 48 lowercase hex characters generated via PHP `random_bytes(24)` (192 bits of entropy).
- **Hash-Only Storage:** Only `hash('sha256', $token)` is stored in `heartbeat_monitors.token_hash`. The model marks `token_hash` as `#[Hidden]` and API resources never return it.
- **One-Time Display:** The plaintext token is returned **only** in the initial `POST /api/v1/heartbeats` and `POST /api/v1/heartbeats/{id}/regenerate-token` responses. Closing the setup modal clears it from browser memory.
- **Constant-Time Verification:** Incoming tokens are format-checked, hashed, looked up, and verified with `hash_equals()`.
- **Immediate Revocation:** Regenerating a token immediately overwrites `token_hash`; the previous token returns HTTP `404` on the very next request.
- **Anti-Enumeration:** Invalid format, unknown, revoked, and soft-deleted tokens all return the exact same `404 {"message": "Invalid heartbeat endpoint."}` response. Paused monitors return `409 {"message": "Heartbeat monitor is paused."}`.
- **Rate Limiting:** `POST /api/v1/heartbeat/{token}` is rate-limited via `throttle:heartbeat-ping` (`60/min` per hashed token and `120/min` per IP).
- **Log Redaction:** `SecretRedactor` automatically scrubs `uwhb_...` tokens and `/heartbeat/<token>` paths from error strings and notification logs.
- **Public Status Pages Privacy:** Heartbeat monitors can be assigned to Public Status Page groups to show real-time status (`Operational`, `Major Outage`, `Monitoring Paused`, `No Data Yet`, or `Maintenance`) without ever exposing tokens, prefixes, or client metadata.

> **Production Transport Requirement:** Always configure your external scripts to send heartbeats over **HTTPS** (`https://...`) in production so the opaque path token is encrypted in transit, and configure your reverse proxy (Nginx/Caddy) not to log raw `/api/v1/heartbeat/*` tokens in plain-text access logs.

---

## 3. Public Heartbeat API

### Endpoint

```http
POST /api/v1/heartbeat/{token}
Accept: application/json
Content-Type: application/json
```

Optional small JSON payload fields (sanitized, max 120 chars each, no personal data required):

```json
{
  "status": "ok",
  "job": "nightly-mysql-backup",
  "environment": "production",
  "note": "Completed in 14s"
}
```

### Responses

| Status | Body | Meaning |
| --- | --- | --- |
| `200 OK` | `{"status":"ok","received_at":"2026-12-27T12:00:00.000000Z"}` | Heartbeat recorded (and open incident resolved if previously down) |
| `404 Not Found` | `{"message":"Invalid heartbeat endpoint."}` | Invalid, unknown, revoked, or deleted token |
| `409 Conflict` | `{"message":"Heartbeat monitor is paused."}` | Monitor is currently paused |
| `429 Too Many Requests` | `{"message":"Too many heartbeat requests. Please slow down."}` | Rate limit exceeded |

---

## 4. Copy-Ready Integration Examples

Always store your secret URL in an environment variable (`UPTIMEWATCH_HEARTBEAT_URL`) — never hardcode tokens in source code or Git repositories.

### A. Shell / Cron

```bash
export UPTIMEWATCH_HEARTBEAT_URL="https://status.example.com/api/v1/heartbeat/uwhb_<YOUR_TOKEN>"

# Only ping when the backup succeeds (exit code 0)
/usr/local/bin/backup.sh && \
  curl -fsS --max-time 10 -X POST "$UPTIMEWATCH_HEARTBEAT_URL" \
    -H "Accept: application/json" \
    -H "Content-Type: application/json" \
    -d '{"status":"ok","job":"nightly-backup"}'
```

### B. PHP

```php
<?php
$url = getenv('UPTIMEWATCH_HEARTBEAT_URL');
if ($url === false || $url === '') {
    fwrite(STDERR, "UPTIMEWATCH_HEARTBEAT_URL is not set.\n");
    exit(1);
}

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode(['status' => 'ok', 'job' => 'billing-sync']),
]);

$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($body === false || $code < 200 || $code >= 300) {
    fwrite(STDERR, "Heartbeat failed (HTTP {$code})\n");
    exit(1);
}
```

### C. Laravel Scheduled Task

```php
// config/services.php
'uptimewatch' => [
    'heartbeat_url' => env('UPTIMEWATCH_HEARTBEAT_URL'),
],

// routes/console.php
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Schedule::command('app:sync-invoices')
    ->hourly()
    ->onSuccess(function (): void {
        $url = config('services.uptimewatch.heartbeat_url');
        if (! is_string($url) || $url === '') {
            return;
        }

        try {
            Http::timeout(10)->acceptJson()->post($url, ['status' => 'ok'])->throw();
        } catch (\Throwable) {
            Log::warning('UptimeWatch heartbeat ping failed.');
        }
    });
```

### D. Node.js (18+)

```js
const url = process.env.UPTIMEWATCH_HEARTBEAT_URL;
if (!url) throw new Error('UPTIMEWATCH_HEARTBEAT_URL is missing');

const res = await fetch(url, {
  method: 'POST',
  headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  body: JSON.stringify({ status: 'ok', job: 'queue-health' }),
  signal: AbortSignal.timeout(10_000),
});
if (!res.ok) throw new Error(`Heartbeat failed with HTTP ${res.status}`);
```

### E. Python (Standard Library)

```python
import json, os, sys, urllib.request

url = os.environ.get("UPTIMEWATCH_HEARTBEAT_URL")
if not url:
    sys.exit("UPTIMEWATCH_HEARTBEAT_URL is not set")

req = urllib.request.Request(
    url,
    data=json.dumps({"status": "ok", "job": "etl-sync"}).encode("utf-8"),
    method="POST",
    headers={"Accept": "application/json", "Content-Type": "application/json"},
)
with urllib.request.urlopen(req, timeout=10) as resp:
    if resp.status < 200 or resp.status >= 300:
        raise RuntimeError(f"Heartbeat failed: HTTP {resp.status}")
```

---

## 5. Troubleshooting

- **Missed heartbeat incident did not open:** Ensure `php artisan schedule:work` (dev) or system cron `* * * * * php artisan schedule:run` (production) is running, and verify the monitor has received at least one initial ping and is not paused.
- **Notifications stayed `pending`:** Ensure `php artisan queue:work database` is running and Email/Telegram channels are enabled in `/notifications`.
- **Script receives `404`:** The token was either typed incorrectly, revoked via **Regenerate Token**, or the monitor was deleted.
- **Script receives `409`:** The heartbeat monitor is paused; resume it from `/heartbeats`.
- **Nginx Access Log Privacy:** Suppress or mask `/api/v1/heartbeat/` paths in Nginx access logs (`location ^~ /api/v1/heartbeat/ { access_log off; ... }`) so bearer-style heartbeat tokens are never written to plain-text server logs.
