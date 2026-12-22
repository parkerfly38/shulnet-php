<?php

namespace App\Services\Payments\Refunds;

use App\Models\Gift;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use Illuminate\Support\Collection;

/**
 * What a refund does to the books: which invoice lines reopen and which campaign gifts shrink. Knows nothing
 * about processors. Call inside a transaction with the invoice locked.
 */
class RefundLedger
{
    /**
     * Take refunded money back off the invoice. An overpayment goes first, since it paid no line; then the lines
     * this payment paid, last line first. Call before the refund is marked completed.
     */
    public function takeOff(Invoice $invoice, Payment $payment, float $amount, string $reason): void
    {
        $paid = round((float) $invoice->amount_paid, 2);
        $left = round($amount - min($amount, max(0, $paid - (float) $invoice->total)), 2);

        $items = $invoice->items()->orderBy('sort_order')->orderBy('id')->get()->reverse()->values();
        $gifts = Gift::withoutGlobalScope('settled')->where('payment_id', $payment->id)->orderByDesc('id')->get();
        // The part of the payment that paid for something other than a pledge.
        $other = max(0, round($payment->netAmount() - (float) $gifts->sum('amount'), 2));

        foreach ($items as $item) {
            $lineGifts = $gifts->where('invoice_item_id', $item->id);

            if ($lineGifts->isNotEmpty()) {
                $taken = $this->shrink($lineGifts, $left, $reason);
            } elseif (! $item->pledge_id) {
                $taken = min($left, $other, (float) $item->amount_paid);
                $other = round($other - $taken, 2);
            } else {
                continue;
            }

            $this->reopen($item, $taken);
            $left = round($left - $taken, 2);
        }

        // Gifts whose line was replaced when someone edited the invoice.
        $this->shrink($gifts->whereNotIn('invoice_item_id', $items->pluck('id')), $left, $reason);

        $paid = max(0, round($paid - $amount, 2));
        $this->balanceLines($items, $paid, $reason);

        $invoice->update([
            'amount_paid' => $paid,
            'status' => $invoice->status === 'cancelled' ? 'cancelled' : $invoice->statusWhenPaid($paid),
        ]);
    }

    /** A refund fell through after it was recorded, so the payment covers that much of the invoice again. */
    public function putBack(Invoice $invoice, Payment $payment, float $amount): void
    {
        $cancelled = $invoice->status === 'cancelled';
        $invoice->applyPayment($payment, $amount);

        if ($cancelled) {
            $invoice->update(['status' => 'cancelled']);
        }
    }

    /**
     * Lines can't show more paid than the invoice does. This happens when another payment had covered the lines.
     *
     * @param  Collection<int, InvoiceItem>  $items  last line first
     */
    private function balanceLines(Collection $items, float $paid, string $reason): void
    {
        $over = round((float) $items->sum(fn (InvoiceItem $item) => (float) $item->amount_paid) - $paid, 2);

        foreach ($items as $item) {
            if ($over <= 0) {
                return;
            }

            $taken = min($over, (float) $item->amount_paid);
            $this->reopen($item, $taken);
            $this->shrink(Gift::withoutGlobalScope('settled')->where('invoice_item_id', $item->id)->orderByDesc('id')->get(), $taken, $reason);
            $over = round($over - $taken, 2);
        }
    }

    private function reopen(InvoiceItem $item, float $amount): void
    {
        if ($amount > 0) {
            $item->update(['amount_paid' => max(0, round((float) $item->amount_paid - $amount, 2))]);
        }
    }

    /**
     * Reduce gifts by up to $amount, deleting any that reach zero. The gift itself changes, rather than a negative
     * one being added, so receipts for the year it was given are right and donor counts stay true.
     *
     * @param  Collection<int, Gift>  $gifts
     * @return float how much was taken
     */
    private function shrink(Collection $gifts, float $amount, string $reason): float
    {
        $left = $amount;

        foreach ($gifts as $gift) {
            $taken = min($left, (float) $gift->amount);

            if ($taken <= 0) {
                continue;
            }

            $left = round($left - $taken, 2);
            $kept = round((float) $gift->amount - $taken, 2);

            if ($kept <= 0) {
                $gift->delete();

                continue;
            }

            $gift->update([
                'amount' => $kept,
                'benefit_value' => min($kept, (float) $gift->benefit_value),
                'notes' => trim($gift->notes."\n".number_format($taken, 2).' refunded on '.now()->toDateString().': '.$reason),
            ]);
        }

        return round($amount - $left, 2);
    }
}
