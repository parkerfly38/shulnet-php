<?php

namespace App\Services\Fundraising;

use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Pledge;
use Illuminate\Support\Facades\DB;

/**
 * Creates pledges, bills members' pledges through invoices, and records the gifts that pay them.
 */
class PledgeService
{
    /**
     * Create a pledge. A member's pledge gets one open invoice per installment, so it shows on their
     * invoices with a Pay button and in the usual billing reports. A non-member's pledge is tracked here only.
     */
    public function createPledge(FundraisingCampaign $campaign, array $data): Pledge
    {
        return DB::transaction(function () use ($campaign, $data) {
            $pledge = $campaign->pledges()->create($data + [
                'pledged_on' => now()->toDateString(),
                'status' => 'active',
            ]);

            if ($pledge->member_id) {
                $this->billPledge($pledge);
            }

            return $pledge;
        });
    }

    private function billPledge(Pledge $pledge): void
    {
        $campaign = $pledge->campaign;
        $plan = $pledge->installmentPlan();
        $count = count($plan);

        foreach ($plan as $index => $installment) {
            $description = $campaign->name.' pledge'.($count > 1 ? ' (installment '.($index + 1)." of {$count})" : '');

            $invoice = Invoice::create([
                'member_id' => $pledge->member_id,
                'invoiceable_type' => Pledge::class,
                'invoiceable_id' => $pledge->id,
                'invoice_number' => Invoice::generateInvoiceNumber(),
                'invoice_date' => ($pledge->pledged_on ?? now())->toDateString(),
                'due_date' => $installment['due_on']->toDateString(),
                'status' => 'open',
                'subtotal' => $installment['amount'],
                'tax_amount' => 0,
                'total' => $installment['amount'],
                'amount_paid' => 0,
                'notes' => $pledge->dedication_text,
            ]);

            $invoice->items()->create([
                'description' => $description,
                'gl_account_id' => $campaign->gl_account_id,
                'pledge_id' => $pledge->id,
                'quantity' => 1,
                'unit_price' => $installment['amount'],
                'total' => $installment['amount'],
                'amount_paid' => 0,
                'sort_order' => 0,
            ]);
        }
    }

    /**
     * Called by Invoice::applyPayment for each pledge line a payment reaches.
     */
    public function recordInvoiceItemPayment(InvoiceItem $item, float $amount, Payment $payment): Gift
    {
        $pledge = $item->pledge;

        return Gift::create([
            'campaign_id' => $pledge->campaign_id,
            'pledge_id' => $pledge->id,
            'member_id' => $pledge->member_id,
            'donor_id' => $pledge->donor_id,
            'amount' => $amount,
            'received_on' => ($payment->paid_at ?? now())->toDateString(),
            'method' => self::giftMethod((string) $payment->payment_method),
            'reference' => $payment->transaction_id,
            'payment_id' => $payment->id,
            'invoice_item_id' => $item->id,
            'dedication_type' => $pledge->dedication_type,
            'dedication_name' => $pledge->dedication_name,
            'yahrzeit_id' => $pledge->yahrzeit_id,
            'is_anonymous' => $pledge->is_anonymous,
        ]);
    }

    /**
     * Record money received in the office. Against a member's pledge it pays the pledge's open invoices,
     * oldest first, so the invoices and the pledge agree; anything beyond them, or a gift with no
     * invoices, is recorded as a gift directly.
     *
     * @param  array{amount: float|string, method: string, received_on?: string, reference?: ?string, notes?: ?string, benefit_value?: float|string|null}  $data
     */
    public function recordOfficeGift(FundraisingCampaign $campaign, array $data, ?Pledge $pledge = null, array $giver = []): void
    {
        DB::transaction(function () use ($campaign, $data, $pledge, $giver) {
            $remaining = round((float) $data['amount'], 2);
            $receivedOn = $data['received_on'] ?? now()->toDateString();

            if ($pledge) {
                $items = $pledge->invoiceItems()->with('invoice')->get()
                    ->filter(fn (InvoiceItem $item) => $item->balance > 0 && $item->invoice && $item->invoice->status !== 'cancelled')
                    ->sortBy(fn (InvoiceItem $item) => $item->invoice->due_date);

                foreach ($items as $item) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $invoice = $item->invoice;
                    $applied = min($remaining, round($invoice->balance, 2));

                    if ($applied <= 0) {
                        continue;
                    }

                    $payment = Payment::create([
                        'invoice_id' => $invoice->id,
                        'member_id' => $invoice->member_id,
                        'amount' => $applied,
                        'payment_method' => self::paymentMethod($data['method']),
                        'transaction_id' => $data['reference'] ?? null,
                        'status' => 'completed',
                        'payment_details' => filled($data['notes'] ?? null) ? ['note' => $data['notes']] : null,
                        'paid_at' => $receivedOn,
                    ]);

                    $invoice->applyPayment($payment);
                    $remaining = round($remaining - $applied, 2);
                }
            }

            if ($remaining > 0) {
                Gift::create([
                    'campaign_id' => $campaign->id,
                    'pledge_id' => $pledge?->id,
                    'member_id' => $pledge?->member_id ?? ($giver['member_id'] ?? null),
                    'donor_id' => $pledge?->donor_id ?? ($giver['donor_id'] ?? null),
                    'amount' => $remaining,
                    'benefit_value' => (float) ($data['benefit_value'] ?? 0),
                    'received_on' => $receivedOn,
                    'method' => $data['method'],
                    'reference' => $data['reference'] ?? null,
                    'dedication_type' => $pledge?->dedication_type ?? ($giver['dedication_type'] ?? 'none'),
                    'dedication_name' => $pledge?->dedication_name ?? ($giver['dedication_name'] ?? null),
                    'yahrzeit_id' => $pledge?->yahrzeit_id ?? ($giver['yahrzeit_id'] ?? null),
                    'is_anonymous' => $pledge?->is_anonymous ?? (bool) ($giver['is_anonymous'] ?? false),
                    'notes' => $data['notes'] ?? null,
                ]);
            }
        });
    }

    /**
     * Cancel a pledge and its unpaid invoices. Money already received stays recorded as gifts.
     */
    public function cancelPledge(Pledge $pledge): void
    {
        DB::transaction(function () use ($pledge) {
            $pledge->update(['status' => 'cancelled']);

            $invoiceIds = $pledge->invoiceItems()->pluck('invoice_id')->unique();

            Invoice::whereIn('id', $invoiceIds)
                ->where('amount_paid', '<=', 0)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->update(['status' => 'cancelled']);
        });
    }

    /** Invoice payment methods (stripe, check, ...) mapped to gift methods. */
    public static function giftMethod(string $paymentMethod): string
    {
        return match ($paymentMethod) {
            'check', 'cash', 'wire_transfer', 'other', 'stock' => $paymentMethod,
            default => 'online',
        };
    }

    /** Gift methods mapped to the invoice payment methods the invoice screens know. */
    private static function paymentMethod(string $giftMethod): string
    {
        return in_array($giftMethod, ['check', 'cash', 'wire_transfer'], true) ? $giftMethod : 'other';
    }
}
