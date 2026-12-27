<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MonitorDownMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $monitorName,
        public readonly string $monitorUrl,
        public readonly int $incidentId,
        public readonly string $reason,
        public readonly string $startedAt,
        public readonly string $detectedAt,
        public readonly string $dashboardUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[UptimeWatch] DOWN: {$this->monitorName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.monitor-down',
        );
    }
}
