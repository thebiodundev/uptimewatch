<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'dns_monitor_id',
    'status',
    'expected_values',
    'actual_values',
    'diff_summary',
    'acknowledged_at',
    'checked_at',
    'created_at',
])]
class DnsChangeHistory extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'expected_values' => 'array',
            'actual_values' => 'array',
            'acknowledged_at' => 'datetime',
            'checked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DnsMonitor, $this>
     */
    public function dnsMonitor(): BelongsTo
    {
        return $this->belongsTo(DnsMonitor::class);
    }
}
