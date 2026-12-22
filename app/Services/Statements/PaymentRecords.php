<?php

namespace App\Services\Statements;

use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Which payments count toward an invoice, and the calendar day each one was received. Both kinds of
 * statement read payments through here, so they agree with each other.
 */
class PaymentRecords
{
    /** Relations an invoice needs loaded before the methods below. */
    public const WITH = ['payments.refunds', 'payments.refundOf'];

    /**
     * Money actually received or returned: completed payments, and refunds (negative) of completed payments.
     *
     * @return Collection<int, Payment>
     */
    public static function counted(Invoice $invoice): Collection
    {
        return $invoice->payments
            ->filter(fn (Payment $p) => $p->status === Payment::STATUS_COMPLETED
                // A payment the bank took back is off the books, along with any refund of it.
                && (! $p->isRefund() || $p->refundOf?->status === Payment::STATUS_COMPLETED))
            ->sortBy('id')->values();
    }

    /**
     * How much the invoice says is paid beyond its payment records, e.g. an amount typed on the invoice form.
     * Negative when the invoice says less.
     */
    public static function unrecorded(Invoice $invoice): float
    {
        return round((float) $invoice->amount_paid - (float) self::counted($invoice)->sum(fn (Payment $p) => (float) $p->amount), 2);
    }

    public static function date(Payment $payment): CarbonImmutable
    {
        return self::localDay($payment->paid_at ?? $payment->created_at);
    }

    /** Gifts paid online are dated by the UTC clock. An evening gift on December 31 belongs to that year. */
    public static function giftDate(Gift $gift): CarbonImmutable
    {
        $stamp = $gift->payment_id ? $gift->payment?->paid_at : ($gift->method === 'online' ? $gift->created_at : null);

        return $stamp && $stamp->isSameDay($gift->received_on)
            ? self::localDay($stamp)
            : CarbonImmutable::parse($gift->received_on->toDateString());
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(ICalendar::timezone())->toDateString());
    }

    /** Times are stored in UTC. Exactly midnight means the office typed a date, which is already the right day. */
    private static function localDay(CarbonInterface $stamp): CarbonImmutable
    {
        $day = $stamp->format('H:i:s') === '00:00:00' ? $stamp : $stamp->copy()->setTimezone(ICalendar::timezone());

        return CarbonImmutable::parse($day->toDateString());
    }
}
