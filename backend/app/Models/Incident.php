<?php

namespace App\Models;

use Database\Factories\IncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'monitor_id',
    'heartbeat_monitor_id',
    'source_type',
    'title',
    'description',
    'status',
    'is_public',
    'public_title',
    'public_description',
    'public_resolution_message',
    'started_at',
    'resolved_at',
])]
class Incident extends Model
{
    /** @use HasFactory<IncidentFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const SOURCE_WEBSITE = 'website';

    public const SOURCE_HEARTBEAT = 'heartbeat';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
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
     * @return BelongsTo<HeartbeatMonitor, $this>
     */
    public function heartbeatMonitor(): BelongsTo
    {
        return $this->belongsTo(HeartbeatMonitor::class);
    }

    /**
     * @return HasMany<IncidentUpdate, $this>
     */
    public function updates(): HasMany
    {
        return $this->hasMany(IncidentUpdate::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<IncidentUpdate, $this>
     */
    public function publicUpdates(): HasMany
    {
        return $this->hasMany(IncidentUpdate::class)
            ->where('is_public', true)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeResolved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_RESOLVED);
    }

    public function durationSeconds(): int
    {
        $end = $this->resolved_at ?? now();

        return max(0, (int) $this->started_at->diffInSeconds($end, false));
    }
}
