<?php

namespace App\Services\GLBatches;

use App\Models\Gift;
use App\Models\GLBatchEntry;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Statements\PaymentRecords;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Finds money that moved and is in no batch yet: payments, refunds, gifts, invoices marked paid by hand, and
 * corrections for anything already in a batch that has since been taken back or deleted.
 *
 * Each entry is an array of GLBatchEntry attributes. `source` identifies the money and is unique across batches.
 */
class UnpostedEntries
{
    private const UNDO = 'undo:';

    private readonly EntryLines $lines;

    public function __construct(BatchAccounts $accounts)
    {
        $this->lines = new EntryLines($accounts);
    }

    /** @return Collection<int, array<string, mixed>> oldest first */
    public function between(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $found = $this->received($start, $end);
        $posted = $found->pluck('source')->chunk(500)
            ->flatMap(fn (Collection $sources) => GLBatchEntry::whereIn('source', $sources->values())->pluck('source'))->flip();

        return $found->reject(fn (array $entry) => $posted->has($entry['source']))
            ->concat($this->corrections($start, $end))
            ->sortBy([['entry_date', 'asc'], ['source', 'asc']])->values();
    }

    /** Money received or refunded between two dates that is in no batch. Leaves out corrections. */
    public function countReceived(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $sources = $this->received($start, $end)->pluck('source');

        return $sources->count() - $sources->chunk(500)
            ->sum(fn (Collection $some) => GLBatchEntry::whereIn('source', $some->values())->count());
    }

    /** What a correction of this entry would be called. */
    public static function undoOf(string $source): string
    {
        return self::UNDO.$source;
    }

    private function received(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return collect()
            ->concat($this->payments($start, $end))
            ->concat($this->gifts($start, $end))
            ->concat($this->invoicesPaidByHand($start, $end))
            ->filter(fn (array $entry) => (float) $entry['amount'] !== 0.0)
            ->values();
    }

    private function payments(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        // Times are UTC, so look a day either side and then compare calendar days.
        return $this->livePayments()
            ->with(['invoice.items', 'member:id,first_name,last_name'])
            ->whereRaw('COALESCE(paid_at, created_at) >= ? AND COALESCE(paid_at, created_at) < ?', [
                $start->subDay()->format('Y-m-d H:i:s'), $end->addDays(2)->format('Y-m-d H:i:s'),
            ])
            ->get()->toBase()
            ->filter(fn (Payment $payment) => $payment->invoice && PaymentRecords::date($payment)->betweenIncluded($start, $end))
            ->map(fn (Payment $payment) => [
                'source' => 'payment:'.$payment->id,
                'entry_date' => PaymentRecords::date($payment)->toDateString(),
                'amount' => round((float) $payment->amount, 2),
                'reference' => $payment->invoice->invoice_number,
                'member_id' => $payment->member_id,
                'name' => trim($payment->member?->first_name.' '.$payment->member?->last_name),
                'method' => (string) $payment->payment_method,
                'transaction_id' => $payment->transaction_id,
                'lines' => $this->lines->forInvoice($payment->invoice, EntryLines::cents($payment->amount), (string) $payment->payment_method),
            ]);
    }

    /** Gifts that came through an invoice are its payment; these came by themselves. */
    private function gifts(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Gift::with(['campaign', 'member', 'donor'])
            ->whereNull('payment_id')->whereNull('invoice_item_id')
            ->whereBetween('received_on', [$start->subDay()->toDateString(), $end->addDays(2)->toDateString()])
            ->get()->toBase()
            ->filter(fn (Gift $gift) => PaymentRecords::giftDate($gift)->betweenIncluded($start, $end))
            ->map(fn (Gift $gift) => [
                'source' => 'gift:'.$gift->id,
                'entry_date' => PaymentRecords::giftDate($gift)->toDateString(),
                'amount' => round((float) $gift->amount, 2),
                'reference' => null,
                'member_id' => $gift->member_id,
                'name' => $gift->giver_name,
                'method' => (string) $gift->method,
                'transaction_id' => $gift->reference,
                'lines' => $this->lines->forGift($gift, EntryLines::cents($gift->amount), (string) $gift->method),
            ]);
    }

    /** Invoices that say more was paid than their payment records do. The invoice date is the only date there is. */
    private function invoicesPaidByHand(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Invoice::with(['items', 'member:id,first_name,last_name', ...PaymentRecords::WITH])
            ->where('amount_paid', '>', 0)
            ->where('invoice_date', '>=', $start->toDateString())->where('invoice_date', '<', $end->addDay()->toDateString())
            ->get()->toBase()
            ->filter(fn (Invoice $invoice) => PaymentRecords::unrecorded($invoice) > 0)
            ->map(fn (Invoice $invoice) => [
                'source' => 'invoice:'.$invoice->id,
                'entry_date' => $invoice->invoice_date->toDateString(),
                'amount' => PaymentRecords::unrecorded($invoice),
                'reference' => $invoice->invoice_number,
                'member_id' => $invoice->member_id,
                'name' => trim($invoice->member?->first_name.' '.$invoice->member?->last_name),
                'method' => 'direct',
                'transaction_id' => null,
                'lines' => $this->lines->forInvoice($invoice, EntryLines::cents(PaymentRecords::unrecorded($invoice)), 'direct'),
            ]);
    }

    /** Opposite entries for posted money that no longer counts: a bank return, or a record someone deleted. */
    private function corrections(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $sources = GLBatchEntry::pluck('source');
        $undone = $sources->flip();
        $live = [
            'payment' => $this->livePayments()->pluck('id')->flip(),
            'gift' => Gift::pluck('id')->flip(),
            'invoice' => Invoice::pluck('id')->flip(),
        ];
        $gone = $sources->filter(function (string $source) use ($undone, $live) {
            [$kind, $id] = explode(':', $source, 2);

            return isset($live[$kind]) && ! $live[$kind]->has((int) $id) && ! $undone->has(self::undoOf($source));
        });

        return $gone->chunk(500)
            ->flatMap(fn (Collection $some) => GLBatchEntry::whereIn('source', $some->values())->get()->all())
            ->map(function (GLBatchEntry $entry) use ($start, $end) {
                $date = $this->takenBackOn($entry->source) ?? $end;

                // Taken back after this batch ends: a later batch's business. Before it starts: those books are closed.
                return $date->greaterThan($end) ? null : [
                    'source' => self::undoOf($entry->source),
                    'entry_date' => $date->max($start)->toDateString(),
                    'amount' => -(float) $entry->amount,
                    'lines' => EntryLines::opposite($entry->lines),
                ] + $entry->only(['reference', 'member_id', 'name', 'method', 'transaction_id']);
            })->filter()->values();
    }

    /** The day a payment or gift was returned. Null when the record is gone, so nobody knows. */
    private function takenBackOn(string $source): ?CarbonImmutable
    {
        [$kind, $id] = explode(':', $source, 2);
        $record = match ($kind) {
            'payment' => Payment::with('refundOf')->find($id),
            'gift' => Gift::withoutGlobalScope('settled')->find($id),
            default => null,
        };
        // A refund stops counting when the payment it belongs to is returned.
        $record = $record instanceof Payment && $record->isRefund() && $record->status === Payment::STATUS_COMPLETED ? $record->refundOf : $record;

        return $record ? PaymentRecords::localDay($record->updated_at) : null;
    }

    /** The same rule as PaymentRecords::counted(): a returned payment is off the books with its refunds. */
    private function livePayments()
    {
        return Payment::where('status', Payment::STATUS_COMPLETED)
            ->where(fn ($query) => $query->whereNull('refund_of_id')
                ->orWhereHas('refundOf', fn ($original) => $original->where('status', Payment::STATUS_COMPLETED)));
    }
}
