<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class ReportDateRange
{
    public const PRESET_24H = '24h';

    public const PRESET_7D = '7d';

    public const PRESET_30D = '30d';

    public const PRESET_90D = '90d';

    public const PRESET_THIS_MONTH = 'this_month';

    public const PRESET_LAST_MONTH = 'last_month';

    public const PRESET_CUSTOM = 'custom';

    /** @var array<int, string> */
    public const PRESETS = [
        self::PRESET_24H,
        self::PRESET_7D,
        self::PRESET_30D,
        self::PRESET_90D,
        self::PRESET_THIS_MONTH,
        self::PRESET_LAST_MONTH,
        self::PRESET_CUSTOM,
    ];

    public const GRANULARITY_HOURLY = 'hourly';

    public const GRANULARITY_DAILY = 'daily';

    public const GRANULARITY_MONTHLY = 'monthly';

    public function __construct(
        public readonly string $preset,
        public readonly string $label,
        public readonly CarbonImmutable $startUtc,
        public readonly CarbonImmutable $endUtc,
        public readonly CarbonImmutable $evaluationTimeUtc,
        public readonly CarbonImmutable $previousStartUtc,
        public readonly CarbonImmutable $previousEndUtc,
        public readonly string $displayTimezone,
        public readonly string $granularity,
    ) {}

    public static function resolve(
        ?string $preset = null,
        ?string $from = null,
        ?string $to = null,
        ?CarbonImmutable $nowUtc = null,
        ?string $timezone = null,
    ): self {
        $displayTimezone = $timezone ?: (string) config('reports.display_timezone', config('app.timezone', 'UTC'));
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $nowLocal = $now->setTimezone($displayTimezone);

        $normalizedPreset = $preset ?: self::PRESET_30D;
        if (! in_array($normalizedPreset, self::PRESETS, true)) {
            throw new InvalidArgumentException("Unsupported report range preset [{$normalizedPreset}].");
        }

        [$startUtc, $endUtc, $label] = match ($normalizedPreset) {
            self::PRESET_24H => [
                $now->subHours(24),
                $now,
                'Last 24 hours',
            ],
            self::PRESET_7D => [
                $now->subDays(7),
                $now,
                'Last 7 days',
            ],
            self::PRESET_30D => [
                $now->subDays(30),
                $now,
                'Last 30 days',
            ],
            self::PRESET_90D => [
                $now->subDays(90),
                $now,
                'Last 90 days',
            ],
            self::PRESET_THIS_MONTH => [
                $nowLocal->startOfMonth()->utc(),
                $now,
                'This month ('.$nowLocal->format('F Y').')',
            ],
            self::PRESET_LAST_MONTH => [
                $nowLocal->subMonthNoOverflow()->startOfMonth()->utc(),
                $nowLocal->subMonthNoOverflow()->endOfMonth()->utc(),
                'Last month ('.$nowLocal->subMonthNoOverflow()->format('F Y').')',
            ],
            self::PRESET_CUSTOM => self::parseCustomRange($from, $to, $displayTimezone),
        };

        $maxDays = max(1, (int) config('reports.max_custom_range_days', 366));
        $spanSeconds = $startUtc->diffInSeconds($endUtc, false);

        if ($spanSeconds < 0) {
            throw new InvalidArgumentException('The start date must be before or equal to the end date.');
        }

        if ($spanSeconds > ($maxDays * 86400) + 86399) {
            throw new InvalidArgumentException("Report date range cannot exceed {$maxDays} days.");
        }

        // Evaluation time caps ongoing incident calculations at the earlier of now or range end
        $evaluationTimeUtc = $endUtc->greaterThan($now) ? $now : $endUtc;

        // Previous period has identical duration ending 1 second before startUtc (no overlap)
        $previousEndUtc = $startUtc->subSecond();
        $previousStartUtc = $previousEndUtc->subSeconds($spanSeconds);

        $granularity = self::determineGranularity($spanSeconds);

        return new self(
            preset: $normalizedPreset,
            label: $label,
            startUtc: $startUtc,
            endUtc: $endUtc,
            evaluationTimeUtc: $evaluationTimeUtc,
            previousStartUtc: $previousStartUtc,
            previousEndUtc: $previousEndUtc,
            displayTimezone: $displayTimezone,
            granularity: $granularity,
        );
    }

    /**
     * Effective elapsed seconds in the window up to evaluation time (never counts future time).
     */
    public function elapsedWindowSeconds(): int
    {
        if ($this->evaluationTimeUtc->lessThan($this->startUtc)) {
            return 0;
        }

        return max(1, (int) $this->startUtc->diffInSeconds($this->evaluationTimeUtc, false) + 1);
    }

    public function totalWindowDays(): float
    {
        return max(1 / 24, $this->elapsedWindowSeconds() / 86400);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset,
            'label' => $this->label,
            'from' => $this->startUtc->toISOString(),
            'to' => $this->endUtc->toISOString(),
            'from_display' => $this->startUtc->setTimezone($this->displayTimezone)->format('Y-m-d H:i:s T'),
            'to_display' => $this->endUtc->setTimezone($this->displayTimezone)->format('Y-m-d H:i:s T'),
            'evaluation_time' => $this->evaluationTimeUtc->toISOString(),
            'previous_from' => $this->previousStartUtc->toISOString(),
            'previous_to' => $this->previousEndUtc->toISOString(),
            'timezone' => $this->displayTimezone,
            'granularity' => $this->granularity,
            'elapsed_seconds' => $this->elapsedWindowSeconds(),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    private static function parseCustomRange(?string $from, ?string $to, string $displayTimezone): array
    {
        if ($from === null || trim($from) === '' || $to === null || trim($to) === '') {
            throw new InvalidArgumentException('Both "from" and "to" dates are required for a custom range.');
        }

        $fromTrimmed = trim($from);
        $toTrimmed = trim($to);

        try {
            $startLocal = self::isDateOnly($fromTrimmed)
                ? CarbonImmutable::parse($fromTrimmed, $displayTimezone)->startOfDay()
                : CarbonImmutable::parse($fromTrimmed, $displayTimezone);

            $endLocal = self::isDateOnly($toTrimmed)
                ? CarbonImmutable::parse($toTrimmed, $displayTimezone)->endOfDay()
                : CarbonImmutable::parse($toTrimmed, $displayTimezone);
        } catch (\Throwable) {
            throw new InvalidArgumentException('Invalid custom date format provided.');
        }

        $label = $startLocal->format('M j, Y').' – '.$endLocal->format('M j, Y');

        return [$startLocal->utc(), $endLocal->utc(), $label];
    }

    private static function isDateOnly(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }

    private static function determineGranularity(int $spanSeconds): string
    {
        if ($spanSeconds <= 48 * 3600) {
            return self::GRANULARITY_HOURLY;
        }

        if ($spanSeconds <= 95 * 86400) {
            return self::GRANULARITY_DAILY;
        }

        return self::GRANULARITY_MONTHLY;
    }
}
