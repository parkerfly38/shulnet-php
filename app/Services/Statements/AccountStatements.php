<?php

namespace App\Services\Statements;

use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What members were charged, paid and owe over a period, from their invoices and payments. The closing
 * balance as of today equals the balances on the member's issued invoices.
 */
class AccountStatements
{
    /** Aging buckets, by days past due on the closing date. */
    public const AGING = ['current', 'days_30', 'days_60', 'days_90', 'over_90'];

    /**
     * @param  Collection<int, Member>  $members
     * @return Collection<int, array{
     *     member: Member, from: CarbonImmutable, to: CarbonImmutable, opening: float, charges: float, payments: float, closing: float,
     *     lines: list<array{date: CarbonImmutable, description: string, charge: float, payment: float, balance: float}>,
     *     aging: array<string, float>, credit: float, overdue: float, pending: float
     * }> keyed by member id
     */
    public function forMembers(Collection $members, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        // Drafts haven't been issued, so they aren't owed.
        $invoices = Invoice::whereIn('member_id', $members->pluck('id'))->where('status', '!=', 'draft')
            ->with([...PaymentRecords::WITH, 'items:id,invoice_id,description,sort_order'])
            ->orderBy('id')->get()->groupBy('member_id');

        return $members->keyBy('id')->map(fn (Member $member) => $this->build($member, $invoices->get($member->id, collect()), $from, $to));
    }

    private function build(Member $member, Collection $invoices, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $aging = array_fill_keys(self::AGING, 0.0);
        $credit = 0.0;
        $entries = collect();

        foreach ($invoices as $invoice) {
            $own = $this->entries($invoice)->filter(fn (array $e) => $e['date']->lte($to));
            $entries->push(...$own);

            $balance = round($own->sum('charge') - $own->sum('payment'), 2);
            if ($balance > 0) {
                $aging[$this->bucket($invoice, $to)] += $balance;
            } else {
                $credit -= $balance;
            }
        }

        [$before, $during] = $entries->sortBy([['date', 'asc'], ['order', 'asc']])->partition(fn (array $e) => $e['date']->lt($from));

        $opening = $balance = round($before->sum('charge') - $before->sum('payment'), 2);
        $lines = $during->map(function (array $e) use (&$balance) {
            $balance = round($balance + $e['charge'] - $e['payment'], 2);

            return ['date' => $e['date'], 'description' => $e['description'], 'charge' => $e['charge'], 'payment' => $e['payment'], 'balance' => $balance];
        })->values()->all();

        $aging = array_map(fn (float $v) => round($v, 2), $aging);

        return [
            'member' => $member,
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'charges' => round($during->sum('charge'), 2),
            'payments' => round($during->sum('payment'), 2),
            'closing' => $balance,
            'lines' => $lines,
            'aging' => $aging,
            // Money received but not owed on any invoice. Aging less this is the closing balance.
            'credit' => round($credit, 2),
            'overdue' => round(array_sum($aging) - $aging['current'], 2),
            'pending' => $to->gte(PaymentRecords::today())
                ? round($invoices->sum(fn (Invoice $i) => (float) $i->payments->where('status', Payment::STATUS_PENDING)->sum('amount')), 2) : 0.0,
        ];
    }

    /** @return Collection<int, array{date: CarbonImmutable, order: int, description: string, charge: float, payment: float}> */
    private function entries(Invoice $invoice): Collection
    {
        $entries = collect();
        $add = fn (CarbonImmutable $date, int $order, string $description, float $charge, float $payment) => $entries
            ->push(compact('date', 'order', 'description', 'charge', 'payment'));

        $issued = CarbonImmutable::parse($invoice->invoice_date->toDateString());
        $what = $invoice->items->pluck('description')->filter()->implode(', ');

        // A cancelled invoice is no longer owed, but money paid on it was still received.
        if ($invoice->status !== 'cancelled') {
            $add($issued, 0, "Invoice {$invoice->invoice_number}".($what !== '' ? ": {$what}" : ''), (float) $invoice->total, 0.0);
        }

        $counted = PaymentRecords::counted($invoice);
        foreach ($counted as $payment) {
            $label = $payment->isRefund() ? 'Refund' : 'Payment';
            $add(PaymentRecords::date($payment), 1, "{$label} ({$this->method($payment)}), invoice {$invoice->invoice_number}", 0.0, (float) $payment->amount);
        }

        $unrecorded = PaymentRecords::unrecorded($invoice);
        if ($unrecorded > 0) {
            $add($issued, 1, "Payment entered on invoice {$invoice->invoice_number}", 0.0, $unrecorded);
        } elseif ($unrecorded < 0) {
            $add($counted->map(fn (Payment $p) => PaymentRecords::date($p))->max() ?? $issued, 2, "Correction to invoice {$invoice->invoice_number}", 0.0, $unrecorded);
        }

        return $entries;
    }

    private function bucket(Invoice $invoice, CarbonImmutable $to): string
    {
        $due = CarbonImmutable::parse(($invoice->due_date ?? $invoice->invoice_date)->toDateString());
        $days = (int) $due->diffInDays($to, false);

        return match (true) {
            $days <= 0 => 'current',
            $days <= 30 => 'days_30',
            $days <= 60 => 'days_60',
            $days <= 90 => 'days_90',
            default => 'over_90',
        };
    }

    private function method(Payment $payment): string
    {
        return match ($payment->payment_method) {
            'stripe', 'authorize_net' => 'card',
            'paypal' => 'PayPal',
            Payment::METHOD_ACH => 'bank account',
            default => str_replace('_', ' ', (string) $payment->payment_method),
        };
    }
}
