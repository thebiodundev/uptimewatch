<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'content_monitor_id',
    'status',
    'http_status_code',
    'response_time_ms',
    'content_hash',
    'page_title',
    'matched_rule',
    'summary',
    'error_message',
    'checked_at',
    'created_at',
])]
class ContentCheckHistory extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'http_status_code' => 'integer',
            'response_time_ms' => 'integer',
            'matched_rule' => 'boolean',
            'checked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ContentMonitor, $this>
     */
    public function contentMonitor(): BelongsTo
    {
        return $this->belongsTo(ContentMonitor::class);
    }
}
