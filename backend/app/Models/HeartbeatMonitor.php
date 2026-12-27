<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\HeartbeatMonitorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'public_id',
    'name',
    'description',
    'token_hash',
    'token_prefix',
    'expected_interval_minutes',
    'grace_period_minutes',
    'is_active',
    'current_status',
    'last_heartbeat_at',
    'next_expected_at',
    'last_incident_at',
])]
#[Hidden(['token_hash'])]
class HeartbeatMonitor extends Model
{
    /** @use HasFactory<HeartbeatMonitorFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_UP = 'up';

    public const STATUS_DOWN = 'down';

    public const DEFAULT_INTERVAL_MINUTES = 60;

    public const MIN_INTERVAL_MINUTES = 1;

    public const MAX_INTERVAL_MINUTES = 43200; // 30 days

    public const DEFAULT_GRACE_MINUTES = 5;

    public const MIN_GRACE_MINUTES = 0;

    public const MAX_GRACE_MINUTES = 1440; // 24 hours

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'expected_interval_minutes' => self::DEFAULT_INTERVAL_MINUTES,
        'grace_period_minutes' => self::DEFAULT_GRACE_MINUTES,
        'is_active' => true,
        'current_status' => self::STATUS_PENDING,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_interval_minutes' => 'integer',
            'grace_period_minutes' => 'integer',
            'is_active' => 'boolean',
            'last_heartbeat_at' => 'datetime',
            'next_expected_at' => 'datetime',
            'last_incident_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<HeartbeatEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(HeartbeatEvent::class)->orderByDesc('received_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<Incident, $this>
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class)->orderByDesc('started_at')->orderByDesc('id');
    }

    /**
     * @return HasOne<Incident, $this>
     */
    public function openIncident(): HasOne
    {
        return $this->hasOne(Incident::class)->where('status', Incident::STATUS_OPEN);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePaused(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    public function deadlineAt(): ?CarbonInterface
    {
        if ($this->next_expected_at === null) {
            return null;
        }

        return $this->next_expected_at->copy()->addMinutes($this->grace_period_minutes);
    }

    public function isOverdueAt(?CarbonInterface $now = null): bool
    {
        if (! $this->is_active || $this->next_expected_at === null) {
            return false;
        }

        $deadline = $this->deadlineAt();
        if ($deadline === null) {
            return false;
        }

        return ($now ?? now())->greaterThan($deadline);
    }
}
