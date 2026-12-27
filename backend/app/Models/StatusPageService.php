<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'status_page_id',
    'status_page_group_id',
    'monitor_id',
    'heartbeat_monitor_id',
    'display_name',
    'description',
    'display_order',
    'is_visible',
])]
class StatusPageService extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'display_order' => 0,
        'is_visible' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<StatusPage, $this>
     */
    public function statusPage(): BelongsTo
    {
        return $this->belongsTo(StatusPage::class);
    }

    /**
     * @return BelongsTo<StatusPageGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(StatusPageGroup::class, 'status_page_group_id');
    }

    /**
     * @return BelongsTo<Monitor, $this>
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    /**
     * @return BelongsTo<HeartbeatMonitor, $this>
     */
    public function heartbeatMonitor(): BelongsTo
    {
        return $this->belongsTo(HeartbeatMonitor::class);
    }

    /**
     * @return BelongsToMany<MaintenanceWindow, $this>
     */
    public function maintenanceWindows(): BelongsToMany
    {
        return $this->belongsToMany(
            MaintenanceWindow::class,
            'maintenance_window_service',
            'status_page_service_id',
            'maintenance_window_id',
        );
    }

    public function publicName(): string
    {
        if (is_string($this->display_name) && trim($this->display_name) !== '') {
            return trim($this->display_name);
        }

        return $this->monitor?->name
            ?? $this->heartbeatMonitor?->name
            ?? "Service #{$this->id}";
    }
}
