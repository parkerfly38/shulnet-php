<?php

namespace App\Services\Statements;

use App\Models\Donor;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Member;
use App\Models\ParentModel;
use App\Models\Payment;
use App\Models\SeatAssignment;
use App\Models\SeatingSeason;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What each person gave in a calendar year: campaign gifts, plus invoice payments that went to deductible
 * lines. Everything else they paid (seats, tuition, fees) is listed apart. See README.md for the rules.
 */
class TaxStatements
{
    public const DUES_SETTING = 'membership_dues_tax_deductible';

    /**
     * Statements for everyone with at least one contribution.
     *
     * @param  list<string>|null  $keys  only these people: "m12" for a member, "d4" for a non-member donor
     * @return Collection<string, array{
     *     person: Member|Donor, year: int, given: float, benefit: float, deductible: float, other_total: float,
     *     contributions: list<array{date: CarbonImmutable, description: string, amount: float, benefit: float, deductible: float}>,
     *     other: list<array{date: CarbonImmutable, description: string, amount: float}>
     * }>
     */
    public function forYear(int $year, ?array $keys = null): Collection
    {
        $ids = fn (string $prefix) => $keys === null ? null
            : collect($keys)->filter(fn ($k) => str_starts_with($k, $prefix))->map(fn ($k) => (int) substr($k, 1))->values()->all();

        $contributions = [];
        $other = [];

        foreach ($this->gifts($year, $ids('m'), $ids('d')) as $gift) {
            $benefit = min((float) $gift->amount, (float) $gift->benefit_value);
            $contributions[$gift->giver_key][] = [
                'date' => PaymentRecords::giftDate($gift),
                'description' => $gift->campaign->name.($gift->dedication_text ? ', '.lcfirst($gift->dedication_text) : ''),
                'amount' => (float) $gift->amount,
                'benefit' => $benefit,
                'deductible' => round((float) $gift->amount - $benefit, 2),
            ];
        }

        $invoices = $this->invoices($year, $ids('m'));
        $pledgeGifts = Gift::whereIn('payment_id', $invoices->flatMap->payments->pluck('id'))->get(['id', 'payment_id', 'amount'])->groupBy('payment_id')
            ->map(fn (Collection $gifts) => (float) $gifts->sum('amount'));
        $seats = SeatAssignment::whereIn('invoice_item_id', $invoices->flatMap->items->pluck('id'))->pluck('invoice_item_id')->flip();

        foreach ($invoices as $invoice) {
            [$given, $rest] = $this->split($invoice, $year, $pledgeGifts, $seats);
            $key = 'm'.$invoice->member_id;
            $contributions[$key] = array_merge($contributions[$key] ?? [], $given);
            $other[$key] = array_merge($other[$key] ?? [], $rest);
        }

        $contributions = collect($contributions)->filter();
        $people = $this->people($contributions->keys());

        return $contributions->intersectByKeys($people)->map(function (array $rows, string $key) use ($people, $other, $year) {
            $rows = collect($rows)->sortBy('date')->values();
            $rest = collect($other[$key] ?? [])->sortBy('date')->values();

            return [
                'person' => $people[$key],
                'year' => $year,
                'given' => round($rows->sum('amount'), 2),
                'benefit' => round($rows->sum('benefit'), 2),
                'deductible' => round($rows->sum('deductible'), 2),
                'other_total' => round($rest->sum('amount'), 2),
                'contributions' => $rows->all(),
                'other' => $rest->all(),
            ];
        })->sortBy(fn (array $s) => mb_strtolower($s['person']->last_name.' '.$s['person']->first_name));
    }

    private function gifts(int $year, ?array $memberIds, ?array $donorIds): Collection
    {
        return Gift::with(['campaign', 'payment'])
            // One day over, since an evening gift on December 31 can be stored as January 1.
            ->whereDate('received_on', '>=', "{$year}-01-01")->whereDate('received_on', '<=', ($year + 1).'-01-01')
            ->when($memberIds !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('member_id', $memberIds)
                ->orWhere(fn ($q) => $q->whereNull('member_id')->whereIn('donor_id', $donorIds))))
            ->get()->filter(fn (Gift $g) => PaymentRecords::giftDate($g)->year === $year);
    }

    private function invoices(int $year, ?array $memberIds): Collection
    {
        return Invoice::whereNotNull('member_id')
            ->when($memberIds !== null, fn ($q) => $q->whereIn('member_id', $memberIds))
            ->whereHas('payments', fn ($q) => $q->where('status', Payment::STATUS_COMPLETED)
                // A day either side, for the time zone; a payment with no date uses its created_at.
                ->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [($year - 1).'-12-31 00:00:00', ($year + 1).'-01-02 00:00:00']))
            ->with([...PaymentRecords::WITH, 'items.glAccount', 'membershipPeriods:id,invoice_id', 'invoiceable'])
            ->get();
    }

    /**
     * Work out which lines the year's payments on an invoice paid. Payments fill lines from the top, the way
     * Invoice::applyPayment spreads them. Refunds come off the payment they refund, in the year it was made.
     *
     * @param  Collection<int, float>  $pledgeGifts  campaign gifts recorded by each payment, keyed by payment id
     * @param  Collection<int, int>  $seats  keyed by the invoice lines that bill a seat
     * @return array{0: list<array>, 1: list<array>} contributions and everything else
     */
    private function split(Invoice $invoice, int $year, Collection $pledgeGifts, Collection $seats): array
    {
        $contributions = [];
        $other = [];
        // An amount typed on the invoice with no payment record has no date, so it can't be put on a statement.
        $start = max(0, PaymentRecords::unrecorded($invoice));

        foreach (PaymentRecords::counted($invoice)->reject->isRefund() as $payment) {
            $net = max(0, $payment->netAmount());
            $end = round($start + $net, 2);

            if ($net > 0 && ($date = PaymentRecords::date($payment))->year === $year) {
                $rows = $this->linesPaid($invoice, $start, $end, $seats);

                // Pledge lines are already listed as campaign gifts.
                $rows = $this->withoutGifts($rows, $pledgeGifts->get($payment->id, 0.0));

                foreach ($rows as $row) {
                    $description = "{$row['description']} (invoice {$invoice->invoice_number})";

                    if ($row['deductible']) {
                        $contributions[] = ['date' => $date, 'description' => $description, 'amount' => $row['amount'], 'benefit' => $row['benefit'],
                            'deductible' => round($row['amount'] - $row['benefit'], 2)];
                    } else {
                        $other[] = ['date' => $date, 'description' => $description, 'amount' => $row['amount']];
                    }
                }
            }

            $start = $end;
        }

        return [$contributions, $other];
    }

    /**
     * The lines covered by the invoice's money from $start to $end, e.g. the 60th to the 100th dollar.
     *
     * @return Collection<int, array{description: string, amount: float, benefit: float, deductible: bool, pledge: bool}>
     */
    private function linesPaid(Invoice $invoice, float $start, float $end, Collection $seats): Collection
    {
        $rows = collect();
        $top = 0.0;

        // Money paid on a cancelled invoice paid for nothing on it.
        foreach ($invoice->status === 'cancelled' ? [] : $invoice->items->sortBy([['sort_order', 'asc'], ['id', 'asc']]) as $item) {
            $from = max($start, $top);
            $to = min($end, $top + (float) $item->total);

            if ($to > $from) {
                $rows->push([
                    'description' => $item->description,
                    'amount' => round($to - $from, 2),
                    // The first dollars of a line pay for what the member received; only what's above is a gift.
                    'benefit' => round(max(0, min($to, $top + (float) $item->benefit_value) - $from), 2),
                    'deductible' => $this->isDeductible($invoice, $item, $seats),
                    'pledge' => $item->pledge_id !== null,
                ]);
            }

            $top = round($top + (float) $item->total, 2);
        }

        if (round($end - max($start, $top), 2) > 0) {
            $rows->push(['description' => 'Tax or overpayment', 'amount' => round($end - max($start, $top), 2), 'benefit' => 0.0, 'deductible' => false, 'pledge' => false]);
        }

        return $rows;
    }

    /**
     * Take off what this payment recorded as campaign gifts: from pledge lines, then (when editing the invoice
     * replaced its pledge line) from deductible lines, so nothing is counted twice.
     */
    private function withoutGifts(Collection $rows, float $gifted): Collection
    {
        return $rows->sortBy(fn (array $r) => $r['pledge'] ? 0 : ($r['deductible'] ? 1 : 2))
            ->map(function (array $row) use (&$gifted) {
                $taken = min($gifted, $row['amount']);
                $gifted = round($gifted - $taken, 2);
                $row['amount'] = round($row['amount'] - $taken, 2);
                $row['benefit'] = min($row['benefit'], $row['amount']);
                // A pledge payment whose gift the office deleted isn't a contribution.
                $row['deductible'] = $row['deductible'] && ! $row['pledge'];

                return $row;
            })
            ->filter(fn (array $r) => $r['amount'] > 0);
    }

    private function isDeductible(Invoice $invoice, InvoiceItem $item, Collection $seats): bool
    {
        // Seats and tuition, whatever account they post to. Editing a seat invoice replaces its lines, so a line
        // on the season's own account still counts as a seat.
        if ($seats->has($item->id) || $invoice->invoiceable_type === ParentModel::class
            || ($invoice->invoiceable instanceof SeatingSeason && $item->gl_account_id === $invoice->invoiceable->gl_account_id)) {
            return false;
        }

        $dues = $invoice->invoiceable_type === Member::class || $invoice->membershipPeriods->isNotEmpty();

        return (bool) $item->glAccount?->tax_deductible || ($dues && ! $item->gl_account_id && self::duesAreDeductible());
    }

    public static function duesAreDeductible(): bool
    {
        return Setting::get(self::DUES_SETTING, 'false') === 'true';
    }

    /** @return Collection<string, Member|Donor> */
    private function people(Collection $keys): Collection
    {
        $ids = fn (string $prefix) => $keys->filter(fn ($k) => str_starts_with($k, $prefix))->map(fn ($k) => (int) substr($k, 1));

        return Member::whereIn('id', $ids('m'))->get()->keyBy(fn (Member $m) => 'm'.$m->id)
            ->toBase()->merge(Donor::whereIn('id', $ids('d'))->get()->keyBy(fn (Donor $d) => 'd'.$d->id));
    }
}
