<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'category',
    'subject_type',
    'subject_id',
    'subject_name',
    'severity',
    'title',
    'description',
    'status',
    'suppressed_by_maintenance',
    'started_at',
    'resolved_at',
])]
class AdvancedMonitoringIncident extends Model
{
    public const CATEGORY_SSL = 'ssl';

    public const CATEGORY_DOMAIN = 'domain';

    public const CATEGORY_DNS = 'dns';

    public const CATEGORY_PERFORMANCE = 'performance';

    public const CATEGORY_CONTENT = 'content';

    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'suppressed_by_maintenance' => 'boolean',
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function durationSeconds(): int
    {
        $end = $this->resolved_at ?? now()->utc();

        return max(0, (int) $this->started_at->diffInSeconds($end));
    }
}
