<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\MaintenanceWindowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'status_page_id',
    'title',
    'description',
    'scheduled_start_at',
    'scheduled_end_at',
    'timezone',
    'status',
    'is_public',
])]
class MaintenanceWindow extends Model
{
    /** @use HasFactory<MaintenanceWindowFactory> */
    use HasFactory;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_SCHEDULED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'UTC',
        'status' => self::STATUS_SCHEDULED,
        'is_public' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
            'is_public' => 'boolean',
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
     * @return BelongsToMany<StatusPageService, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(
            StatusPageService::class,
            'maintenance_window_service',
            'maintenance_window_id',
            'status_page_service_id',
        );
    }

    /**
     * Effective live status accounting for current UTC time for scheduled windows.
     */
    public function effectiveStatus(?CarbonInterface $now = null): string
    {
        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_IN_PROGRESS], true)) {
            return $this->status;
        }

        $at = ($now ?? now())->utc();
        if ($at->greaterThanOrEqualTo($this->scheduled_start_at) && $at->lessThanOrEqualTo($this->scheduled_end_at)) {
            return self::STATUS_IN_PROGRESS;
        }

        if ($at->greaterThan($this->scheduled_end_at)) {
            return self::STATUS_COMPLETED;
        }

        return self::STATUS_SCHEDULED;
    }

    public function isActiveAt(?CarbonInterface $now = null): bool
    {
        return $this->effectiveStatus($now) === self::STATUS_IN_PROGRESS;
    }
}
