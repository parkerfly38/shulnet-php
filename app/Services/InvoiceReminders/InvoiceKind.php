<?php

namespace App\Services\InvoiceReminders;

use App\Models\BasketCampaign;
use App\Models\Booking;
use App\Models\Deed;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\ParentModel;
use App\Models\Pledge;
use App\Models\SeatingSeason;

/** What an invoice is for, so reminders can be turned on or off for each kind. */
enum InvoiceKind: string
{
    case Dues = 'dues';
    case Pledge = 'pledge';
    case Tuition = 'tuition';
    case Seating = 'seating';
    case Event = 'event';
    case Cemetery = 'cemetery';
    case SignUp = 'sign_up';
    case Baskets = 'baskets';
    case Booking = 'booking';
    case Other = 'other';

    /** Relations to load before calling of() on many invoices. */
    public const WITH = ['membershipPeriods:id,invoice_id', 'eventRsvps:id,invoice_id'];

    public static function of(Invoice $invoice): self
    {
        return match (true) {
            $invoice->invoiceable_type === Pledge::class => self::Pledge,
            $invoice->invoiceable_type === ParentModel::class => self::Tuition,
            $invoice->invoiceable_type === SeatingSeason::class => self::Seating,
            $invoice->invoiceable_type === Deed::class => self::Cemetery,
            $invoice->invoiceable_type === Form::class => self::SignUp,
            $invoice->invoiceable_type === BasketCampaign::class => self::Baskets,
            $invoice->invoiceable_type === Booking::class => self::Booking,
            $invoice->invoiceable_type === Member::class, $invoice->membershipPeriods->isNotEmpty() => self::Dues,
            $invoice->eventRsvps->isNotEmpty() => self::Event,
            default => self::Other,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Dues => __('Membership dues'),
            self::Pledge => __('Campaign pledges'),
            self::Tuition => __('Tuition'),
            self::Seating => __('High Holy Day seats'),
            self::Event => __('Event registrations'),
            self::Cemetery => __('Cemetery deeds'),
            self::SignUp => __('Sign-up sheets'),
            self::Baskets => __('Purim baskets'),
            self::Booking => __('Room and item bookings'),
            self::Other => __('Everything else, including invoices entered by hand or imported'),
        };
    }
}
