<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DailyDigest extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string,mixed> $summary */
    public function __construct(public array $summary)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "HIMS daily digest — {$this->summary['date']}",
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.daily-digest-text',
            with: ['summary' => $this->summary],
        );
    }
}
