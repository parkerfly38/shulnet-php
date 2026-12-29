<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A short note with an account or tax statement attached as a PDF. */
class StatementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $firstName,
        public string $what,
        public string $organization,
        public string $pdfContent,
        public string $pdfName,
        public bool $isMember,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.statement');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdfContent, $this->pdfName)->withMime('application/pdf')];
    }
}
