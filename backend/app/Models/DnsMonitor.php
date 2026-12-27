<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'domain',
    'record_type',
    'expected_values',
    'actual_values',
    'check_interval_minutes',
    'is_active',
    'is_public_exposed',
    'current_status',
    'has_unacknowledged_change',
    'last_changed_at',
    'last_checked_at',
    'next_check_at',
    'last_error',
])]
class DnsMonitor extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_MATCHED = 'matched';

    public const STATUS_CHANGED = 'changed';

    public const STATUS_MISSING = 'missing';

    public const STATUS_ERROR = 'error';

    /** @var array<int, string> */
    public const RECORD_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'NS', 'TXT', 'CAA'];

    protected $attributes = [
        'check_interval_minutes' => 30,
        'is_active' => true,
        'is_public_exposed' => false,
        'current_status' => self::STATUS_PENDING,
        'has_unacknowledged_change' => false,
    ];

    protected function casts(): array
    {
        return [
            'expected_values' => 'array',
            'actual_values' => 'array',
            'check_interval_minutes' => 'integer',
            'is_active' => 'boolean',
            'is_public_exposed' => 'boolean',
            'has_unacknowledged_change' => 'boolean',
            'last_changed_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<DnsChangeHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(DnsChangeHistory::class)->orderByDesc('checked_at')->orderByDesc('id');
    }
}
