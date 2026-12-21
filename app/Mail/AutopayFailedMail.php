<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a member that autopay gave up on an invoice, so they can pay it themselves.
 */
class AutopayFailedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice, public string $reason) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your automatic payment did not go through: invoice '.$this->invoice->invoice_number);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.autopay-failed');
    }
}
