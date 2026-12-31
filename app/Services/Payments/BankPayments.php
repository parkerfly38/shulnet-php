<?php

namespace App\Services\Payments;

use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Payments\Contracts\ReportsSettlement;
use App\Services\Payments\PayPal\PayPalCheckout;
use App\Services\PaymentService;

/**
 * Whether bank payments are offered, and recording one once the processor has accepted it. A bank payment
 * starts "pending"; BankSettlement applies it when the processor says it cleared.
 */
class BankPayments
{
    /** Processors with a bank account option. */
    public const PROCESSORS = ['stripe', 'authorize_net'];

    public function __construct(private readonly BankSettlement $settlement) {}

    /** ACH is turned on in Settings and the active processor supports it and is set up. */
    public static function enabled(): bool
    {
        return Setting::where('key', 'ach_enabled')->value('value') === 'true'
            && in_array(PaymentService::activeProcessor(), self::PROCESSORS, true)
            && PaymentService::onlinePaymentsEnabled();
    }

    public function gateway(string $processor): ReportsSettlement
    {
        return match ($processor) {
            'stripe' => app(StripeAch::class),
            'authorize_net' => app(AuthorizeNetEcheck::class),
            // No bank payments, but a PayPal payment held for review is pending too.
            'paypal' => app(PayPalCheckout::class),
            default => throw new \InvalidArgumentException("{$processor} has no bank payments."),
        };
    }

    /**
     * Record an accepted bank payment on an invoice. Submitting the same transaction twice records it once.
     *
     * @param  array{transaction_id: string, settled: bool, details: array<string, mixed>}  $result
     */
    public function recordInvoicePayment(Invoice $invoice, Member $member, float $amount, array $result): Payment
    {
        $existing = Payment::where('payment_method', Payment::METHOD_ACH)->where('transaction_id', $result['transaction_id'])->first();
        if ($existing) {
            return $existing;
        }

        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'member_id' => $member->id,
            'amount' => round($amount, 2),
            'payment_method' => Payment::METHOD_ACH,
            'transaction_id' => $result['transaction_id'],
            'status' => Payment::STATUS_PENDING,
            'payment_details' => $result['details'] + ['submitted_at' => now()->toIso8601String()],
            'paid_at' => now(),
        ]);

        if ($result['settled']) {
            $this->settlement->settlePayment($payment);
        }

        return $payment->refresh();
    }

    /**
     * Record an accepted bank gift. It stays out of the campaign's totals, and no receipt goes out, until it clears.
     *
     * @param  array<string, mixed>  $attributes  the Gift's other attributes
     * @param  array{transaction_id: string, settled: bool, details: array<string, mixed>}  $result
     */
    public function recordGift(array $attributes, array $result): Gift
    {
        $existing = Gift::withoutGlobalScope('settled')->where('reference', $result['transaction_id'])->first();
        if ($existing) {
            return $existing;
        }

        $gift = Gift::create($attributes + [
            'reference' => $result['transaction_id'],
            'settlement_status' => Gift::SETTLEMENT_PENDING,
            'settlement_processor' => $result['details']['processor'] ?? PaymentService::activeProcessor(),
        ]);

        if ($result['settled']) {
            $this->settlement->settleGift($gift);
        }

        return $gift;
    }
}
