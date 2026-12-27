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
    'url',
    'rule_type',
    'expected_value',
    'max_response_bytes',
    'check_interval_minutes',
    'timeout_seconds',
    'is_active',
    'is_public_exposed',
    'current_status',
    'last_content_hash',
    'last_page_title',
    'last_http_status',
    'last_response_time_ms',
    'consecutive_failures',
    'last_checked_at',
    'next_check_at',
    'last_error',
])]
class ContentMonitor extends Model
{
    use SoftDeletes;

    public const RULE_KEYWORD_PRESENT = 'keyword_present';

    public const RULE_KEYWORD_ABSENT = 'keyword_absent';

    public const RULE_PAGE_TITLE = 'page_title';

    public const RULE_TEXT_FRAGMENT = 'text_fragment';

    public const RULE_CONTENT_CHANGE = 'content_change';

    /** @var array<int, string> */
    public const RULE_TYPES = [
        self::RULE_KEYWORD_PRESENT,
        self::RULE_KEYWORD_ABSENT,
        self::RULE_PAGE_TITLE,
        self::RULE_TEXT_FRAGMENT,
        self::RULE_CONTENT_CHANGE,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_MATCHED = 'matched';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CHANGED = 'changed';

    public const STATUS_ERROR = 'error';

    public const MAX_ALLOWED_BYTES = 524288; // 512 KB hard cap

    protected $attributes = [
        'max_response_bytes' => 262144,
        'check_interval_minutes' => 15,
        'timeout_seconds' => 15,
        'is_active' => true,
        'is_public_exposed' => false,
        'current_status' => self::STATUS_PENDING,
        'consecutive_failures' => 0,
    ];

    protected function casts(): array
    {
        return [
            'max_response_bytes' => 'integer',
            'check_interval_minutes' => 'integer',
            'timeout_seconds' => 'integer',
            'is_active' => 'boolean',
            'is_public_exposed' => 'boolean',
            'last_http_status' => 'integer',
            'last_response_time_ms' => 'integer',
            'consecutive_failures' => 'integer',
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
     * @return HasMany<ContentCheckHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(ContentCheckHistory::class)->orderByDesc('checked_at')->orderByDesc('id');
    }
}
