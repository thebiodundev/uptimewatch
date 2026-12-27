export type HeartbeatSnippetLanguage = 'shell' | 'php' | 'laravel' | 'nodejs' | 'python'

export interface HeartbeatSnippetTab {
  id: HeartbeatSnippetLanguage
  label: string
  envSetup: string
  code: string
  notes: string
}

export function formatIntervalMinutes(minutes: number): string {
  if (minutes < 60) {
    return `${minutes} min`
  }
  if (minutes % 1440 === 0) {
    const days = minutes / 1440
    return days === 1 ? '1 day' : `${days} days`
  }
  if (minutes % 60 === 0) {
    const hours = minutes / 60
    return hours === 1 ? '1 hr' : `${hours} hrs`
  }
  const hours = Math.floor(minutes / 60)
  const mins = minutes % 60
  return `${hours}h ${mins}m`
}

export function buildHeartbeatSnippets(
  endpointUrl: string,
  monitorName: string,
): HeartbeatSnippetTab[] {
  const safeUrl = endpointUrl || 'https://your-uptimewatch-host/api/v1/heartbeat/<TOKEN>'
  const safeName = monitorName || 'Scheduled Job'

  return [
    {
      id: 'shell',
      label: 'Shell / Cron',
      envSetup: `export UPTIMEWATCH_HEARTBEAT_URL="${safeUrl}"`,
      notes:
        'Use && so the heartbeat only fires when your job exits with code 0. Always use HTTPS in production.',
      code: `# 1. Store the secret URL in an environment file (never commit it to Git)
export UPTIMEWATCH_HEARTBEAT_URL="${safeUrl}"

# 2. Send a heartbeat after your script or cron job succeeds
/usr/local/bin/run-nightly-backup.sh && \\
  curl -fsS --max-time 10 -X POST "$UPTIMEWATCH_HEARTBEAT_URL" \\
    -H "Accept: application/json" \\
    -H "Content-Type: application/json" \\
    -d '{"status":"ok","job":"${safeName.replace(/"/g, '')}"}'

# Crontab example (runs every hour):
# 0 * * * * . /etc/uptimewatch.env && /usr/local/bin/run-job.sh && curl -fsS --max-time 10 -X POST "$UPTIMEWATCH_HEARTBEAT_URL" >/dev/null`,
    },
    {
      id: 'php',
      label: 'PHP',
      envSetup: `UPTIMEWATCH_HEARTBEAT_URL=${safeUrl}`,
      notes:
        'Reads the endpoint from an environment variable, enforces a 10-second timeout, and verifies TLS certificates.',
      code: `<?php
// Store UPTIMEWATCH_HEARTBEAT_URL in your server environment or .env (never hardcode in Git)
$heartbeatUrl = getenv('UPTIMEWATCH_HEARTBEAT_URL');
if ($heartbeatUrl === false || $heartbeatUrl === '') {
    fwrite(STDERR, "UPTIMEWATCH_HEARTBEAT_URL is not configured.\\n");
    exit(1);
}

$ch = curl_init($heartbeatUrl);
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
        'User-Agent: UptimeWatch-PHP-Client/1.0',
    ],
    CURLOPT_POSTFIELDS => json_encode(['status' => 'ok', 'job' => '${safeName.replace(/'/g, '')}']),
]);

$response = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($response === false || $httpCode < 200 || $httpCode >= 300) {
    fwrite(STDERR, "Heartbeat failed (HTTP {$httpCode}): {$error}\\n");
    exit(1);
}`,
    },
    {
      id: 'laravel',
      label: 'Laravel',
      envSetup: `UPTIMEWATCH_HEARTBEAT_URL=${safeUrl}`,
      notes:
        'Attach to a scheduled Artisan command with onSuccess() so failed tasks never report healthy.',
      code: `// config/services.php
'uptimewatch' => [
    'heartbeat_url' => env('UPTIMEWATCH_HEARTBEAT_URL'),
],

// routes/console.php
use Illuminate\\Support\\Facades\\Http;
use Illuminate\\Support\\Facades\\Log;
use Illuminate\\Support\\Facades\\Schedule;

Schedule::command('app:sync-invoices')
    ->hourly()
    ->onSuccess(function (): void {
        $url = config('services.uptimewatch.heartbeat_url');
        if (! is_string($url) || $url === '') {
            return;
        }

        try {
            Http::timeout(10)
                ->acceptJson()
                ->post($url, ['status' => 'ok', 'job' => '${safeName.replace(/'/g, '')}'])
                ->throw();
        } catch (\\Throwable $e) {
            Log::warning('UptimeWatch heartbeat ping failed.');
        }
    });`,
    },
    {
      id: 'nodejs',
      label: 'Node.js',
      envSetup: `UPTIMEWATCH_HEARTBEAT_URL=${safeUrl}`,
      notes:
        'Uses built-in Node.js 18+ fetch with AbortSignal.timeout(10_000) and environment variable lookup.',
      code: `// Requires Node.js 18+ (store UPTIMEWATCH_HEARTBEAT_URL in environment secrets)
async function sendHeartbeat() {
  const url = process.env.UPTIMEWATCH_HEARTBEAT_URL;
  if (!url) {
    throw new Error('UPTIMEWATCH_HEARTBEAT_URL environment variable is missing');
  }

  const response = await fetch(url, {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ status: 'ok', job: '${safeName.replace(/'/g, '')}' }),
    signal: AbortSignal.timeout(10_000),
  });

  if (!response.ok) {
    throw new Error(\`Heartbeat request failed with HTTP \${response.status}\`);
  }
}

await sendHeartbeat();`,
    },
    {
      id: 'python',
      label: 'Python',
      envSetup: `UPTIMEWATCH_HEARTBEAT_URL=${safeUrl}`,
      notes:
        'Uses Python standard library (zero external dependencies) with a 10-second timeout and non-2xx error handling.',
      code: `import json
import os
import sys
import urllib.request

heartbeat_url = os.environ.get("UPTIMEWATCH_HEARTBEAT_URL")
if not heartbeat_url:
    print("UPTIMEWATCH_HEARTBEAT_URL is not set", file=sys.stderr)
    sys.exit(1)

payload = json.dumps({"status": "ok", "job": "${safeName.replace(/"/g, '')}"}).encode("utf-8")
req = urllib.request.Request(
    heartbeat_url,
    data=payload,
    method="POST",
    headers={
        "Accept": "application/json",
        "Content-Type": "application/json",
        "User-Agent": "UptimeWatch-Python-Client/1.0",
    },
)

with urllib.request.urlopen(req, timeout=10) as resp:
    if resp.status < 200 or resp.status >= 300:
        raise RuntimeError(f"Unexpected status: {resp.status}")`,
    },
  ]
}
