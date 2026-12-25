<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\Member;
use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a member that the office approved, declined or cancelled their booking. */
class BookingDecisionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking, public Member $member) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Booking {$this->booking->status}: {$this->booking->resource->name}, {$this->booking->starts_at->format('F j')}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.booking-decision', with: [
            'organization' => app(SettingsService::class)->organizationName(),
            'url' => route('member.bookings.index'),
            'invoice' => $this->booking->status === Booking::APPROVED ? $this->booking->invoice : null,
        ]);
    }
}
