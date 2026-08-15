<?php

namespace App\Mail;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EventNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    // 'subscribed'   — sent immediately when a tourist taps "Notify Me"
    // 'day_before'   — sent the day before the event
    // 'event_day'    — sent the morning of the event itself
    public function __construct(
        public Event $event,
        public string $touristName,
        public string $type = 'subscribed',
    ) {}

    public function envelope(): Envelope
    {
        $subject = match ($this->type) {
            'day_before' => "Reminder: {$this->event->name} is tomorrow!",
            'event_day'  => "Today: {$this->event->name} is happening!",
            default      => "You're set to be notified about {$this->event->name}",
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.event-notification',
            with: [
                'event'       => $this->event,
                'touristName' => $this->touristName,
                'reminderType' => in_array($this->type, ['day_before', 'event_day']) ? $this->type : null,
            ],
        );
    }
}