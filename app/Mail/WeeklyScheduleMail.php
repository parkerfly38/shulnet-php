<?php

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/** The week's service times, with an unsubscribe address that mail apps can offer as one click. */
class WeeklyScheduleMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  list<array>  $days  from WeeklySchedule::from() */
    public function __construct(
        public string $organization,
        public array $days,
        public string $unsubscribeUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __(':organization services, :from to :to', [
            'organization' => $this->organization,
            'from' => CarbonImmutable::parse($this->days[0]['date'])->isoFormat('MMMM D'),
            'to' => CarbonImmutable::parse(end($this->days)['date'])->isoFormat('MMMM D'),
        ]));
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.weekly-schedule');
    }
}
