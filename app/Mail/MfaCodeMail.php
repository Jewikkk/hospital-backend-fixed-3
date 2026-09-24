<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MfaCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public int $ttlMinutes,
        public string $userName = 'there',
        public string $hospitalName = 'HIMS',
        public string $appUrl = 'http://localhost',
        public string $ip = 'unknown',
        public string $userAgent = 'Unknown device',
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Here's your verification code",
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.mfa-code-html',
            text: 'emails.mfa-code-text',
            with: [
                'code' => $this->code,
                'ttlMinutes' => $this->ttlMinutes,
                'userName' => $this->userName,
                'hospitalName' => $this->hospitalName,
                'appUrl' => $this->appUrl,
                'ip' => $this->ip,
                'userAgent' => $this->userAgent,
            ],
        );
    }
}
