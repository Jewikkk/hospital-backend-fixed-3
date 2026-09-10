<?php

namespace App\Mail;

use App\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ClaimStatusChanged extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Claim $claim, public string $action)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Claim {$this->claim->claim_no} {$this->action}",
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.claim-status-text',
            with: ['claim' => $this->claim, 'action' => $this->action],
        );
    }
}
