<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Fundraising email: a thank-you, pledge reminder, tax receipt or appeal. The body is HTML already
 * rendered from a letter template or an appeal; a PDF copy can be attached. Appeals carry an
 * unsubscribe address, sent as List-Unsubscribe headers so mail apps can offer one-click unsubscribe.
 */
class FundraisingMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $body,
        public ?string $pdfContent = null,
        public ?string $pdfName = null,
        public ?string $unsubscribeUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function headers(): Headers
    {
        if ($this->unsubscribeUrl === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.fundraising', with: ['body' => $this->body]);
    }

    public function attachments(): array
    {
        if ($this->pdfContent === null) {
            return [];
        }

        return [
            Attachment::fromData(fn () => $this->pdfContent, $this->pdfName ?? 'letter.pdf')->withMime('application/pdf'),
        ];
    }
}
