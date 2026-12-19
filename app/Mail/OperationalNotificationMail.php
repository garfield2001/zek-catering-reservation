<?php

namespace App\Mail;

use App\Models\NotificationDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OperationalNotificationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public NotificationDelivery $delivery) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) ($this->delivery->content_snapshot['subject'] ?? 'ZEK Catering update'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.operational-notification',
            with: [
                'heading' => $this->delivery->content_snapshot['heading'] ?? 'ZEK Catering update',
                'body' => $this->delivery->content_snapshot['body'] ?? '',
                'actionLabel' => $this->delivery->content_snapshot['action_label'] ?? null,
                'actionUrl' => $this->delivery->action_url,
            ],
        );
    }
}
