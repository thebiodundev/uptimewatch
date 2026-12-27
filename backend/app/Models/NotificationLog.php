<?php

namespace App\Models;

use Database\Factories\NotificationLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'monitor_id',
    'heartbeat_monitor_id',
    'incident_id',
    'channel',
    'event_type',
    'idempotency_key',
    'recipient',
    'subject',
    'message',
    'status',
    'provider_response',
    'error_message',
    'attempts',
    'sent_at',
])]
class NotificationLog extends Model
{
    /** @use HasFactory<NotificationLogFactory> */
    use HasFactory;

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_TELEGRAM = 'telegram';

    public const EVENT_MONITOR_DOWN = 'monitor_down';

    public const EVENT_MONITOR_RECOVERED = 'monitor_recovered';

    public const EVENT_TEST = 'test';

    public const EVENT_SECURITY_ALERT = 'security_alert';

    public const EVENT_ADVANCED_ALERT = 'advanced_alert';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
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
     * @return BelongsTo<Incident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }
}
