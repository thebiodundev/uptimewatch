<?php

namespace App\Services\Heartbeats;

use App\Models\HeartbeatEvent;
use App\Models\HeartbeatMonitor;
use App\Models\Incident;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\SecretRedactor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HeartbeatIngestionService
{
    public function __construct(
        private readonly HeartbeatTokenService $tokens,
        private readonly NotificationDispatcherService $notifications,
    ) {}

    /**
     * Validate a heartbeat token and atomically record an incoming heartbeat ping.
     *
     * @param  array<string, scalar|null>  $metadata
     * @return array{
     *     outcome: 'ok'|'paused'|'not_found',
     *     received_at?: string,
     *     recovered?: bool
     * }
     */
    public function ingest(
        string $plainToken,
        ?string $userAgent = null,
        array $metadata = [],
        ?CarbonInterface $receivedAt = null,
    ): array {
        if (! $this->tokens->isValidFormat($plainToken)) {
            return ['outcome' => 'not_found'];
        }

        $tokenHash = $this->tokens->hash($plainToken);
        $now = $receivedAt !== null
            ? CarbonImmutable::instance($receivedAt)->utc()
            : CarbonImmutable::now('UTC');

        $sanitizedUserAgent = $this->sanitizeShortText($userAgent, 180);
        $sanitizedMetadata = $this->sanitizeMetadata($metadata);
        if ($sanitizedUserAgent !== null) {
            $sanitizedMetadata['user_agent'] = $sanitizedUserAgent;
        }

        /** @var array{outcome: 'ok'|'paused'|'not_found', monitor?: HeartbeatMonitor, resolved_incident?: ?Incident} $result */
        $result = DB::transaction(function () use (
            $tokenHash,
            $plainToken,
            $now,
            $sanitizedMetadata,
        ): array {
            /** @var ?HeartbeatMonitor $monitor */
            $monitor = HeartbeatMonitor::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($monitor === null || ! $this->tokens->matchesHash($monitor->token_hash, $plainToken)) {
                return ['outcome' => 'not_found'];
            }

            if (! $monitor->is_active) {
                return ['outcome' => 'paused'];
            }

            HeartbeatEvent::query()->create([
                'heartbeat_monitor_id' => $monitor->id,
                'received_at' => $now,
                'metadata' => $sanitizedMetadata !== [] ? $sanitizedMetadata : null,
            ]);

            $nextExpectedAt = $now->addMinutes($monitor->expected_interval_minutes);

            $monitor->update([
                'current_status' => HeartbeatMonitor::STATUS_UP,
                'last_heartbeat_at' => $now,
                'next_expected_at' => $nextExpectedAt,
            ]);

            /** @var ?Incident $openIncident */
            $openIncident = Incident::query()
                ->where('heartbeat_monitor_id', $monitor->id)
                ->where('status', Incident::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            $resolvedIncident = null;
            if ($openIncident !== null) {
                $openIncident->update([
                    'status' => Incident::STATUS_RESOLVED,
                    'resolved_at' => $now,
                ]);
                $resolvedIncident = $openIncident->fresh();
            }

            return [
                'outcome' => 'ok',
                'monitor' => $monitor->fresh(),
                'resolved_incident' => $resolvedIncident,
            ];
        });

        if ($result['outcome'] !== 'ok') {
            return ['outcome' => $result['outcome']];
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        $resolvedIncident = $result['resolved_incident'] ?? null;
        if ($resolvedIncident !== null && isset($result['monitor'])) {
            try {
                $this->notifications->dispatchHeartbeatRecovered($result['monitor'], $resolvedIncident);
            } catch (Throwable $exception) {
                Log::warning('Failed to enqueue heartbeat recovery notification.', [
                    'heartbeat_monitor_id' => $result['monitor']->id,
                    'incident_id' => $resolvedIncident->id,
                    'error' => SecretRedactor::sanitize($exception->getMessage()),
                ]);
            }
        }

        return [
            'outcome' => 'ok',
            'received_at' => $now->toISOString(),
            'recovered' => $resolvedIncident !== null,
        ];
    }

    private function sanitizeShortText(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = trim(strip_tags($value));
        if ($clean === '') {
            return null;
        }

        return SecretRedactor::sanitize($clean, $maxLength);
    }

    /**
     * @param  array<string, scalar|null>  $metadata
     * @return array<string, string>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        $allowedKeys = ['note', 'status', 'job', 'environment', 'host'];
        $clean = [];

        foreach ($allowedKeys as $key) {
            if (! array_key_exists($key, $metadata) || $metadata[$key] === null) {
                continue;
            }

            $value = $this->sanitizeShortText((string) $metadata[$key], 120);
            if ($value !== null) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
