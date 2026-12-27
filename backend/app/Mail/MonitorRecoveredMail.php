<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MonitorRecoveredMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $monitorName,
        public readonly string $monitorUrl,
        public readonly int $incidentId,
        public readonly string $outageDuration,
        public readonly string $recoveredAt,
        public readonly string $dashboardUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[UptimeWatch] RECOVERED: {$this->monitorName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.monitor-recovered',
        );
    }
}
