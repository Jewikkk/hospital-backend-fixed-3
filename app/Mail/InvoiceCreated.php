<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceCreated extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Invoice {$this->invoice->invoice_no} — PHP " . number_format((float) $this->invoice->total_amount, 2),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.invoice-created-text',
            with: ['invoice' => $this->invoice],
        );
    }
}
