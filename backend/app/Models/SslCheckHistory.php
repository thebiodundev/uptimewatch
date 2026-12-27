<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ssl_monitor_id',
    'status',
    'issuer',
    'subject',
    'expires_at',
    'days_remaining',
    'error_message',
    'checked_at',
    'created_at',
])]
class SslCheckHistory extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'days_remaining' => 'integer',
            'checked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SslMonitor, $this>
     */
    public function sslMonitor(): BelongsTo
    {
        return $this->belongsTo(SslMonitor::class);
    }
}
