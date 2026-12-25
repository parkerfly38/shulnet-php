<?php

namespace App\Services\Bookings;

use App\Mail\BookingDecisionMail;
use App\Models\Booking;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails the member when the office approves, declines or cancels their booking. */
class DecisionNotice
{
    /** @return bool false if there is a member who couldn't be emailed */
    public function send(Booking $booking): bool
    {
        if (! $member = $booking->member) {
            return true;
        }
        if (! $member->email) {
            return false;
        }

        try {
            Mail::to($member->email)->send(new BookingDecisionMail($booking->loadMissing(['resource', 'invoice']), $member));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
