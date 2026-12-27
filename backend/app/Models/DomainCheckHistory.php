<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'domain_monitor_id',
    'status',
    'registrar',
    'expires_at',
    'expiry_source',
    'days_remaining',
    'error_message',
    'checked_at',
    'created_at',
])]
class DomainCheckHistory extends Model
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
     * @return BelongsTo<DomainMonitor, $this>
     */
    public function domainMonitor(): BelongsTo
    {
        return $this->belongsTo(DomainMonitor::class);
    }
}
