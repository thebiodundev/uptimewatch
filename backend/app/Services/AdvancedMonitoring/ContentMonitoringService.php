<?php

namespace App\Services\AdvancedMonitoring;

use App\Models\AdvancedMonitoringIncident;
use App\Models\ContentCheckHistory;
use App\Models\ContentMonitor;
use App\Services\Reports\ReportCacheVersion;
use App\Services\StatusPages\StatusPageCacheVersion;
use Illuminate\Support\Str;

class ContentMonitoringService
{
    public function __construct(
        private readonly SafeContentFetcherInterface $fetcher,
        private readonly MaintenanceSuppressionService $maintenance,
        private readonly AdvancedAlertDispatcherService $alerts,
    ) {}

    public function check(ContentMonitor $monitor): ContentCheckHistory
    {
        $checkedAt = now()->utc();
        $suppressed = $this->maintenance->isUnderActiveMaintenance($monitor->monitor_id, $checkedAt);

        $result = $this->fetcher->fetch(
            $monitor->url,
            $monitor->timeout_seconds,
            min($monitor->max_response_bytes, ContentMonitor::MAX_ALLOWED_BYTES),
        );

        $previousStatus = $monitor->current_status;
        $previousHash = $monitor->last_content_hash;

        if (! $result->succeeded || $result->body === null) {
            return $this->recordFailure(
                $monitor,
                ContentMonitor::STATUS_ERROR,
                $result->httpStatusCode,
                $result->responseTimeMs,
                $result->bytesRead,
                null,
                null,
                $result->errorMessage ?? 'Content fetch failed.',
                $checkedAt,
                $suppressed,
            );
        }

        if ($result->contentType !== null && ! CurlSafeContentFetcher::isAllowedContentType($result->contentType)) {
            return $this->recordFailure(
                $monitor,
                ContentMonitor::STATUS_ERROR,
                $result->httpStatusCode,
                $result->responseTimeMs,
                $result->bytesRead,
                null,
                null,
                "Rejected unsafe Content-Type ({$result->contentType}).",
                $checkedAt,
                $suppressed,
            );
        }

        if ($result->httpStatusCode !== null && $result->httpStatusCode >= 400) {
            return $this->recordFailure(
                $monitor,
                ContentMonitor::STATUS_FAILED,
                $result->httpStatusCode,
                $result->responseTimeMs,
                $result->bytesRead,
                null,
                null,
                "Target returned HTTP {$result->httpStatusCode}.",
                $checkedAt,
                $suppressed,
            );
        }

        $pageTitle = self::extractPageTitle($result->body);
        $plainText = self::extractNormalizedText($result->body);
        $contentHash = hash('sha256', $plainText);

        [$status, $matched, $summary, $errorMessage] = $this->evaluateRule(
            $monitor->rule_type,
            (string) ($monitor->expected_value ?? ''),
            $pageTitle,
            $plainText,
            $previousHash,
            $contentHash,
        );

        if (! $matched) {
            return $this->recordFailure(
                $monitor,
                $status,
                $result->httpStatusCode,
                $result->responseTimeMs,
                $result->bytesRead,
                $contentHash,
                $pageTitle,
                $errorMessage ?? $summary,
                $checkedAt,
                $suppressed,
                $summary,
            );
        }

        $history = ContentCheckHistory::query()->create([
            'content_monitor_id' => $monitor->id,
            'status' => ContentMonitor::STATUS_MATCHED,
            'http_status_code' => $result->httpStatusCode,
            'response_time_ms' => $result->responseTimeMs,
            'bytes_read' => $result->bytesRead,
            'content_hash' => $contentHash,
            'page_title' => $pageTitle,
            'matched' => true,
            'summary' => $summary,
            'error_message' => null,
            'checked_at' => $checkedAt,
        ]);

        $monitor->update([
            'current_status' => ContentMonitor::STATUS_MATCHED,
            'last_content_hash' => $contentHash,
            'last_page_title' => $pageTitle,
            'last_http_status' => $result->httpStatusCode,
            'last_response_time_ms' => $result->responseTimeMs,
            'consecutive_failures' => 0,
            'last_checked_at' => $checkedAt,
            'next_check_at' => $checkedAt->copy()->addMinutes($monitor->check_interval_minutes),
            'last_error' => null,
        ]);

        $resolved = $this->alerts->resolveOpenIncident(
            AdvancedMonitoringIncident::CATEGORY_CONTENT,
            'content_monitor',
            $monitor->id,
        );

        if ($resolved !== null && in_array($previousStatus, [ContentMonitor::STATUS_FAILED, ContentMonitor::STATUS_CHANGED, ContentMonitor::STATUS_ERROR], true)) {
            $this->alerts->dispatchAlert(
                policy: AdvancedAlertDispatcherService::POLICY_CONTENT_FAILURE,
                title: "Website Content Rule Restored: {$monitor->name}",
                summary: "Content check for {$monitor->name} now satisfies its configured rule.",
                dedupeKey: "content:{$monitor->id}:recovered:{$resolved->id}",
                isRecovery: true,
                suppressedByMaintenance: $suppressed,
            );
        }

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return $history;
    }

    /**
     * @return array{0: string, 1: bool, 2: string, 3: ?string}
     */
    private function evaluateRule(
        string $ruleType,
        string $expectedValue,
        ?string $pageTitle,
        string $plainText,
        ?string $previousHash,
        string $currentHash,
    ): array {
        $needle = trim($expectedValue);

        return match ($ruleType) {
            ContentMonitor::RULE_KEYWORD_PRESENT => mb_stripos($plainText, $needle) !== false
                ? [ContentMonitor::STATUS_MATCHED, true, 'Expected keyword found on page.', null]
                : [ContentMonitor::STATUS_FAILED, false, 'Expected keyword was not found on page.', 'Expected keyword is missing from website content.'],

            ContentMonitor::RULE_KEYWORD_ABSENT => mb_stripos($plainText, $needle) === false
                ? [ContentMonitor::STATUS_MATCHED, true, 'Prohibited keyword is absent from page.', null]
                : [ContentMonitor::STATUS_FAILED, false, 'Unexpected keyword was detected on page.', 'Unexpected/prohibited keyword appeared in website content.'],

            ContentMonitor::RULE_PAGE_TITLE => ($pageTitle !== null && mb_stripos($pageTitle, $needle) !== false)
                ? [ContentMonitor::STATUS_MATCHED, true, 'Page title matched expected value.', null]
                : [ContentMonitor::STATUS_FAILED, false, 'Page title did not match expected value.', 'Website page title does not match expected title.'],

            ContentMonitor::RULE_TEXT_FRAGMENT => str_contains($plainText, $needle)
                ? [ContentMonitor::STATUS_MATCHED, true, 'Expected exact text fragment found.', null]
                : [ContentMonitor::STATUS_FAILED, false, 'Expected text fragment was missing.', 'Expected text fragment was not found in page content.'],

            ContentMonitor::RULE_CONTENT_CHANGE => ($previousHash === null || $previousHash === $currentHash)
                ? [ContentMonitor::STATUS_MATCHED, true, $previousHash === null ? 'Baseline content hash recorded.' : 'Content unchanged since previous check.', null]
                : [ContentMonitor::STATUS_CHANGED, false, 'Significant page text change detected (SHA-256 fingerprint changed).', 'Website content fingerprint changed since the previous baseline.'],

            default => [ContentMonitor::STATUS_ERROR, false, 'Unsupported content rule.', 'Unsupported content monitoring rule type.'],
        };
    }

    private function recordFailure(
        ContentMonitor $monitor,
        string $status,
        ?int $httpStatus,
        ?int $responseTimeMs,
        ?int $bytesRead,
        ?string $contentHash,
        ?string $pageTitle,
        string $errorMessage,
        \Illuminate\Support\Carbon $checkedAt,
        bool $suppressed,
        ?string $summary = null,
    ): ContentCheckHistory {
        $cleanError = Str::limit($errorMessage, 480, '…');
        $cleanSummary = Str::limit($summary ?? $cleanError, 480, '…');

        $history = ContentCheckHistory::query()->create([
            'content_monitor_id' => $monitor->id,
            'status' => $status,
            'http_status_code' => $httpStatus,
            'response_time_ms' => $responseTimeMs,
            'bytes_read' => $bytesRead,
            'content_hash' => $contentHash,
            'page_title' => $pageTitle,
            'matched' => false,
            'summary' => $cleanSummary,
            'error_message' => $cleanError,
            'checked_at' => $checkedAt,
        ]);

        $newFailures = $monitor->consecutive_failures + 1;

        $monitor->update([
            'current_status' => $status,
            // For content_change rule, update the stored hash so subsequent identical pages don't loop forever
            'last_content_hash' => $contentHash ?? $monitor->last_content_hash,
            'last_page_title' => $pageTitle ?? $monitor->last_page_title,
            'last_http_status' => $httpStatus,
            'last_response_time_ms' => $responseTimeMs,
            'consecutive_failures' => $newFailures,
            'last_checked_at' => $checkedAt,
            'next_check_at' => $checkedAt->copy()->addMinutes($monitor->check_interval_minutes),
            'last_error' => $cleanError,
        ]);

        $severity = $status === ContentMonitor::STATUS_CHANGED
            ? AdvancedMonitoringIncident::SEVERITY_WARNING
            : AdvancedMonitoringIncident::SEVERITY_CRITICAL;

        $title = $status === ContentMonitor::STATUS_CHANGED
            ? "Website content changed: {$monitor->name}"
            : "Website content check failed: {$monitor->name}";

        $incident = $this->alerts->openOrUpdateIncident(
            category: AdvancedMonitoringIncident::CATEGORY_CONTENT,
            subjectType: 'content_monitor',
            subjectId: $monitor->id,
            subjectName: $monitor->name,
            severity: $severity,
            title: $title,
            description: $cleanSummary,
            suppressedByMaintenance: $suppressed,
        );

        $this->alerts->dispatchAlert(
            policy: AdvancedAlertDispatcherService::POLICY_CONTENT_FAILURE,
            title: $title,
            summary: $cleanSummary,
            dedupeKey: "content:{$monitor->id}:{$status}:inc:{$incident->id}",
            suppressedByMaintenance: $suppressed,
        );

        ReportCacheVersion::bump();
        StatusPageCacheVersion::bump();

        return $history;
    }

    public static function extractPageTitle(string $html): ?string
    {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches) !== 1) {
            return null;
        }

        $decoded = html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = trim(preg_replace('/\s+/u', ' ', $decoded) ?? $decoded);

        return $collapsed !== '' ? Str::limit($collapsed, 240, '') : null;
    }

    /**
     * Strip script/style/noscript blocks and HTML tags safely without executing anything.
     * Never persisted to the database — only inspected in memory and hashed.
     */
    public static function extractNormalizedText(string $body): string
    {
        $withoutScripts = preg_replace('/<(script|style|noscript)[^>]*>.*?<\/\1>/is', ' ', $body) ?? $body;
        $stripped = strip_tags($withoutScripts);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $decoded) ?? $decoded);
    }
}
