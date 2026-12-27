<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\MonitorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'url',
    'description',
    'check_interval',
    'timeout',
    'latency_threshold_ms',
    'latency_consecutive_threshold',
    'expected_status_codes',
    'is_active',
    'sla_target_percent',
    'current_status',
    'last_checked_at',
    'next_check_at',
    'check_dispatched_at',
    'consecutive_failures',
    'consecutive_slow_checks',
    'is_performance_degraded',
    'performance_alerted_at',
    'last_response_time_ms',
    'last_http_status',
    'last_error',
])]
class Monitor extends Model
{
    /** @use HasFactory<MonitorFactory> */
    use HasFactory, SoftDeletes;

    public const DEFAULT_CHECK_INTERVAL = 5;

    public const MIN_CHECK_INTERVAL = 1;

    public const MAX_CHECK_INTERVAL = 60;

    public const DEFAULT_TIMEOUT = 15;

    public const MIN_TIMEOUT = 1;

    public const MAX_TIMEOUT = 60;

    /** @var array<int, string> */
    public const DEFAULT_EXPECTED_STATUS_CODES = ['200-399'];

    public const STATUS_UNKNOWN = 'unknown';

    public const STATUS_UP = 'up';

    public const STATUS_DOWN = 'down';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'check_interval' => self::DEFAULT_CHECK_INTERVAL,
        'timeout' => self::DEFAULT_TIMEOUT,
        'latency_threshold_ms' => 2000,
        'latency_consecutive_threshold' => 3,
        'is_active' => true,
        'current_status' => self::STATUS_UNKNOWN,
        'consecutive_failures' => 0,
        'consecutive_slow_checks' => 0,
        'is_performance_degraded' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'check_interval' => 'integer',
            'timeout' => 'integer',
            'latency_threshold_ms' => 'integer',
            'latency_consecutive_threshold' => 'integer',
            'expected_status_codes' => 'array',
            'is_active' => 'boolean',
            'sla_target_percent' => 'float',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
            'check_dispatched_at' => 'datetime',
            'consecutive_failures' => 'integer',
            'consecutive_slow_checks' => 'integer',
            'is_performance_degraded' => 'boolean',
            'performance_alerted_at' => 'datetime',
            'last_response_time_ms' => 'integer',
            'last_http_status' => 'integer',
        ];
    }

    /**
     * @return HasMany<MonitorCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(MonitorCheck::class);
    }

    /**
     * @return HasMany<Incident, $this>
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /**
     * @return HasOne<Incident, $this>
     */
    public function openIncident(): HasOne
    {
        return $this->hasOne(Incident::class)->where('status', Incident::STATUS_OPEN);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePaused(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDueForCheck(Builder $query, CarbonInterface $now, int $staleDispatchSeconds = 120): Builder
    {
        $staleCutoff = $now->copy()->subSeconds($staleDispatchSeconds);

        return $query
            ->where('is_active', true)
            ->where(function (Builder $dueQuery) use ($now): void {
                $dueQuery
                    ->whereNull('next_check_at')
                    ->orWhere('next_check_at', '<=', $now);
            })
            ->where(function (Builder $dispatchQuery) use ($staleCutoff): void {
                $dispatchQuery
                    ->whereNull('check_dispatched_at')
                    ->orWhere('check_dispatched_at', '<=', $staleCutoff);
            });
    }

    public function matchesExpectedStatusCode(int $statusCode): bool
    {
        $codes = $this->expected_status_codes;
        if (! is_array($codes) || $codes === []) {
            $codes = self::DEFAULT_EXPECTED_STATUS_CODES;
        }

        foreach ($codes as $entry) {
            $spec = trim((string) $entry);

            if (preg_match('/^(\d{3})$/', $spec, $single) === 1) {
                if ((int) $single[1] === $statusCode) {
                    return true;
                }

                continue;
            }

            if (preg_match('/^(\d{3})-(\d{3})$/', $spec, $range) === 1) {
                $start = (int) $range[1];
                $end = (int) $range[2];
                if ($statusCode >= $start && $statusCode <= $end) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isCheckInProgress(int $staleSeconds = 90): bool
    {
        if ($this->check_dispatched_at === null) {
            return false;
        }

        return $this->check_dispatched_at->greaterThan(now()->subSeconds($staleSeconds));
    }
}
