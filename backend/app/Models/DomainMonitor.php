<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'domain',
    'check_interval_minutes',
    'alert_thresholds',
    'is_active',
    'is_public_exposed',
    'current_status',
    'registrar',
    'domain_status',
    'rdap_expires_at',
    'manual_expires_at',
    'effective_expires_at',
    'days_remaining',
    'expiry_source',
    'last_alert_threshold',
    'last_checked_at',
    'next_check_at',
    'last_error',
])]
class DomainMonitor extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRING_SOON = 'expiring_soon';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_UNKNOWN = 'unknown';

    public const STATUS_ERROR = 'error';

    public const SOURCE_RDAP = 'rdap';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_UNKNOWN = 'unknown';

    /** @var array<int, int> */
    public const DEFAULT_THRESHOLDS = [30, 14, 7, 3, 1];

    protected $attributes = [
        'check_interval_minutes' => 720,
        'is_active' => true,
        'is_public_exposed' => false,
        'current_status' => self::STATUS_PENDING,
        'expiry_source' => self::SOURCE_UNKNOWN,
    ];

    protected function casts(): array
    {
        return [
            'check_interval_minutes' => 'integer',
            'alert_thresholds' => 'array',
            'is_active' => 'boolean',
            'is_public_exposed' => 'boolean',
            'domain_status' => 'array',
            'rdap_expires_at' => 'datetime',
            'manual_expires_at' => 'datetime',
            'effective_expires_at' => 'datetime',
            'days_remaining' => 'integer',
            'last_alert_threshold' => 'integer',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<DomainCheckHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(DomainCheckHistory::class)->orderByDesc('checked_at')->orderByDesc('id');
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
