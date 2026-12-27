<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'monitor_id',
    'name',
    'hostname',
    'port',
    'check_interval_minutes',
    'alert_thresholds',
    'is_active',
    'is_public_exposed',
    'current_status',
    'issuer',
    'subject',
    'san_list',
    'valid_from_at',
    'expires_at',
    'days_remaining',
    'last_alert_threshold',
    'last_checked_at',
    'next_check_at',
    'last_error',
])]
class SslMonitor extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_VALID = 'valid';

    public const STATUS_EXPIRING_SOON = 'expiring_soon';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_INVALID = 'invalid';

    public const STATUS_ERROR = 'error';

    /** @var array<int, int> */
    public const DEFAULT_THRESHOLDS = [30, 14, 7, 3, 1];

    protected $attributes = [
        'port' => 443,
        'check_interval_minutes' => 360,
        'is_active' => true,
        'is_public_exposed' => false,
        'current_status' => self::STATUS_PENDING,
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'check_interval_minutes' => 'integer',
            'alert_thresholds' => 'array',
            'is_active' => 'boolean',
            'is_public_exposed' => 'boolean',
            'san_list' => 'array',
            'valid_from_at' => 'datetime',
            'expires_at' => 'datetime',
            'days_remaining' => 'integer',
            'last_alert_threshold' => 'integer',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Monitor, $this>
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    /**
     * @return HasMany<SslCheckHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(SslCheckHistory::class)->orderByDesc('checked_at')->orderByDesc('id');
    }

    /**
     * @return array<int, int>
     */
    public function normalizedThresholds(): array
    {
        $raw = is_array($this->alert_thresholds) && $this->alert_thresholds !== []
            ? $this->alert_thresholds
            : self::DEFAULT_THRESHOLDS;

        $clean = array_values(array_unique(array_filter(
            array_map(static fn ($v): int => (int) $v, $raw),
            static fn (int $d): bool => $d >= 1 && $d <= 365,
        )));

        rsort($clean);

        return $clean !== [] ? $clean : self::DEFAULT_THRESHOLDS;
    }
}
