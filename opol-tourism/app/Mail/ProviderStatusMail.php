<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProviderStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $fullName;
    public string $status;       // 'approved' or 'rejected'
    public ?string $reason;      // filled only when rejected

    public function __construct(string $fullName, string $status, ?string $reason = null)
    {
        $this->fullName = $fullName;
        $this->status   = $status;
        $this->reason   = $reason;
    }

    public function envelope(): Envelope
    {
        $subject = $this->status === 'approved'
            ? '✅ Your Local Provider Account has been Approved!'
            : '❌ Your Local Provider Account was Rejected';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.provider-status',
        );
    }
}