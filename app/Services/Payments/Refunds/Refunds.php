<?php

namespace App\Services\Payments\Refunds;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Autopay\Autopay;
use App\Services\Payments\FinanceNotifier;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;

/**
 * Refunds a payment. A refund is a negative Payment pointing at the original. It is written down as "processing"
 * before the processor is called, so a crash or double-click can't send the money twice.
 */
class Refunds
{
    /** Return the money through the processor that took it. */
    public const ORIGINAL = 'original';

    /** Only record it: the office returned the money itself, by check for example. */
    public const MANUAL = 'manual';

    /** How long a refund may be processing before staff are asked what became of it. */
    private const STALE_MINUTES = 10;

    public function __construct(
        private readonly PaymentService $processors,
        private readonly RefundLedger $ledger,
        private readonly Autopay $autopay,
        private readonly AuditLogger $audit,
        private readonly FinanceNotifier $office,
    ) {}

    /**
     * @param  self::ORIGINAL|self::MANUAL  $method
     * @param  string  $key  one per form shown; submitting it again returns the first refund
     * @return Payment the refund: completed, or still "processing" when the processor's answer was unclear
     *
     * @throws RefundRefusedException
     */
    public function refund(Payment $payment, float $amount, string $reason, string $method, string $key, User $by): Payment
    {
        $amount = round($amount, 2);
        $refund = $this->claim($payment, $amount, $reason, $method, $key, $by);

        if (! $refund->wasRecentlyCreated) {
            return $refund;
        }

        if ($method === self::MANUAL) {
            return $this->complete($refund, null);
        }

        try {
            $result = $this->processors->gatewayFor($payment->refundProcessor())
                ->refundPayment($payment->processorReference(), $amount, 'refund-'.$refund->refund_key);
        } catch (\Throwable $e) {
            report($e);
            $result = ['success' => false, 'error' => $e->getMessage(), 'unknown' => true];
        }

        if ($result['success']) {
            try {
                return $this->complete($refund, $result['refund_id'] ?? null);
            } catch (\Throwable $e) {
                // The money went back but the books didn't follow. Leave it for staff to confirm.
                report($e);
                $result = ['error' => 'The processor returned the money (refund '.($result['refund_id'] ?? 'ID unknown').'), but it could not be recorded.', 'unknown' => true];
            }
        }

        $refund->refresh()->update([
            'status' => $result['unknown'] ?? true ? Payment::STATUS_PROCESSING : Payment::STATUS_FAILED,
            'failure_reason' => mb_substr($result['error'], 0, 255),
        ]);

        if ($refund->status === Payment::STATUS_FAILED) {
            throw new RefundRefusedException($result['error']);
        }

        return $refund;
    }

    /** Whether staff need to look a refund up in the processor and say if it went through. */
    public static function needsAnswer(Payment $refund): bool
    {
        return $refund->isRefund()
            && $refund->status === Payment::STATUS_PROCESSING
            && ($refund->failure_reason !== null || $refund->created_at->lt(now()->subMinutes(self::STALE_MINUTES)));
    }

    /**
     * Staff looked an unclear refund up in the processor.
     *
     * @throws RefundRefusedException
     */
    public function answer(Payment $refund, bool $wentThrough): Payment
    {
        if (! self::needsAnswer($refund)) {
            throw new RefundRefusedException(__('This refund does not need checking.'));
        }

        if ($wentThrough) {
            return $this->complete($refund, null);
        }

        Payment::whereKey($refund->id)->where('status', Payment::STATUS_PROCESSING)->first()?->update([
            'status' => Payment::STATUS_FAILED,
            'failure_reason' => 'Staff confirmed that no money was returned.',
        ]);

        return $refund->refresh();
    }

    /** The processor accepted a refund and later gave up on it: put the money back on the invoice. */
    public function failedAtProcessor(string $processor, string $refundId, string $reason): int
    {
        $refund = DB::transaction(function () use ($processor, $refundId, $reason) {
            $refund = Payment::whereNotNull('refund_of_id')->where('transaction_id', $refundId)
                ->where('status', Payment::STATUS_COMPLETED)->lockForUpdate()->first();

            if (! $refund || $refund->refundOf->refundProcessor() !== $processor) {
                return null;
            }

            $refund->update(['status' => Payment::STATUS_FAILED, 'failure_reason' => mb_substr($reason, 0, 255)]);

            // A returned debit has already been taken off the invoice, refund included.
            if ($refund->refundOf->status === Payment::STATUS_COMPLETED) {
                $this->ledger->putBack(Invoice::lockForUpdate()->find($refund->invoice_id), $refund->refundOf, -(float) $refund->amount);
            }

            return $refund;
        });

        if (! $refund) {
            return 0;
        }

        $this->office->notify('Refund failed: invoice '.$refund->invoice?->invoice_number, [
            'Member: '.trim($refund->member?->first_name.' '.$refund->member?->last_name),
            'Amount: $'.number_format(-(float) $refund->amount, 2),
            'Reason: '.$reason,
            'The money is back in your processor account, and the payment counts toward the invoice again. Return it another way, such as by check.',
        ], url('/admin/invoices/'.$refund->invoice_id));

        return 1;
    }

    /** Reserve the amount. Everything is checked under a lock, so two people can't refund the same money. */
    private function claim(Payment $payment, float $amount, string $reason, string $method, string $key, User $by): Payment
    {
        return DB::transaction(function () use ($payment, $amount, $reason, $method, $key, $by) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($existing = Payment::where('refund_key', $key)->first()) {
                return $existing->refund_of_id === $payment->id
                    ? $existing
                    : throw new RefundRefusedException(__('Please reload the page and try again.'));
            }

            if ($payment->refunds->contains('status', Payment::STATUS_PROCESSING)) {
                throw new RefundRefusedException(__('Another refund of this payment is still being processed. Finish that one first.'));
            }

            if ($amount <= 0 || $amount > $payment->refundableAmount()) {
                throw new RefundRefusedException(__('Only :amount of this payment can be refunded.', ['amount' => number_format($payment->refundableAmount(), 2)]));
            }

            if ($method === self::ORIGINAL && ! $payment->refundProcessor()) {
                throw new RefundRefusedException(__('This payment was not taken online, so return the money yourself and record it here.'));
            }

            return Payment::create([
                'invoice_id' => $payment->invoice_id,
                'member_id' => $payment->member_id,
                'refund_of_id' => $payment->id,
                'amount' => -$amount,
                // Money returned by hand for an online payment didn't go back through that processor.
                'payment_method' => $method === self::MANUAL && $payment->refundProcessor() ? 'other' : $payment->payment_method,
                'status' => Payment::STATUS_PROCESSING,
                'refund_reason' => $reason,
                'refunded_by' => $by->id,
                'refund_key' => $key,
            ]);
        });
    }

    private function complete(Payment $refund, ?string $processorId): Payment
    {
        return DB::transaction(function () use ($refund, $processorId) {
            $payment = Payment::lockForUpdate()->findOrFail($refund->refund_of_id);
            $refund = Payment::lockForUpdate()->findOrFail($refund->id);

            if ($refund->status !== Payment::STATUS_PROCESSING) {
                return $refund;
            }

            $amount = -(float) $refund->amount;

            // If the bank took the whole payment back meanwhile, the invoice has already been reopened.
            if ($payment->status === Payment::STATUS_COMPLETED) {
                $invoice = Invoice::lockForUpdate()->findOrFail($refund->invoice_id);
                $this->ledger->takeOff($invoice, $payment, $amount, $refund->refund_reason);

                if ($invoice->balance > 0) {
                    $this->autopay->stop($invoice);
                }
            }

            $refund->update([
                'status' => Payment::STATUS_COMPLETED,
                'transaction_id' => $processorId,
                'failure_reason' => null,
                'paid_at' => now(),
            ]);

            $this->audit->change('refunded', $payment, array_map(fn ($new) => ['old' => null, 'new' => $new], array_filter([
                'refund_amount' => number_format($amount, 2, '.', ''),
                'refund_reason' => $refund->refund_reason,
                'refunded_by' => $refund->refundedBy?->name,
                'refund_payment_id' => $refund->id,
                'transaction_id' => $processorId,
            ])));

            return $refund;
        });
    }
}
