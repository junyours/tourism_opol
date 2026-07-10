<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingPaidMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string  $guideName,
        public string  $touristName,
        public string  $packageName,
        public string  $bookingDate,
        public float   $totalPrice,
        public int     $groupSize,
        public ?string $meetingPoint,
        public ?string $notes,
        public string  $bookingId,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '🔔 New Booking - ' . $this->packageName,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-paid',
        );
    }
}