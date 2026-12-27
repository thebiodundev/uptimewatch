<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'heartbeat_monitor_id',
    'received_at',
    'metadata',
    'created_at',
])]
class HeartbeatEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<HeartbeatMonitor, $this>
     */
    public function heartbeatMonitor(): BelongsTo
    {
        return $this->belongsTo(HeartbeatMonitor::class);
    }
}
