<?php

namespace App\Services\Bookings;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\InvoiceItem;

/** The invoice for a booking's fee. Call it inside the transaction that changes the booking. */
class BookingCharge
{
    private const DUE_DAYS = 30;

    /**
     * Invoice the member, if there is a fee.
     *
     * @throws BookingException
     */
    public function add(Booking $booking): void
    {
        $fee = round((float) $booking->fee, 2);
        if ($fee <= 0) {
            return;
        }
        if (! $booking->member_id) {
            throw new BookingException(__('Choose the member to charge, or remove the fee.'));
        }
        // It may also have been deleted since the fee was set.
        if (! $booking->resource->gl_account_id) {
            throw new BookingException(__('Choose a GL account for ":name" first, so its fee can be posted.', ['name' => $booking->resource->name]));
        }

        $today = Availability::now()->startOfDay();
        $day = $booking->starts_at->startOfDay();

        $invoice = new Invoice([
            'member_id' => $booking->member_id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'invoice_date' => $today,
            'due_date' => $day->gt($today) ? $day : $today->addDays(self::DUE_DAYS),
            'status' => 'open',
            'subtotal' => $fee,
            'tax_amount' => 0,
            'total' => $fee,
            'amount_paid' => 0,
            'notes' => $booking->resource->name,
        ]);
        $invoice->invoiceable()->associate($booking);
        $invoice->save();

        $item = InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'description' => "{$booking->resource->name}, {$booking->when()}",
            'gl_account_id' => $booking->resource->gl_account_id,
            'quantity' => 1,
            'unit_price' => $fee,
            'total' => $fee,
            'sort_order' => 0,
        ]);

        $booking->update(['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id]);
    }

    /** False once money has been paid or is on its way, or if the line was replaced by hand. */
    public function isRemovable(Booking $booking): bool
    {
        $invoice = $booking->invoice;

        if (! $invoice || $invoice->status === 'cancelled') {
            return true;
        }

        return $booking->invoiceItem !== null && (float) $invoice->amount_paid <= 0 && $invoice->pendingAmount() <= 0;
    }

    /** @return bool false if the charge has to stay, for the office to refund or adjust */
    public function remove(Booking $booking): bool
    {
        if (! $this->isRemovable($booking)) {
            return false;
        }

        $invoice = $booking->invoice;
        if ($invoice && $invoice->status !== 'cancelled') {
            $booking->invoiceItem->delete();
            $invoice->load('items');

            // The office may have added lines of its own.
            if ($invoice->items->isEmpty()) {
                $invoice->update(['status' => 'cancelled', 'subtotal' => 0, 'total' => 0]);
            } else {
                $invoice->calculateTotals();
                $invoice->save();
            }
        }

        return true;
    }
}
