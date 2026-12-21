<?php

namespace App\Services\Payments\Vault;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SavedPaymentMethod;
use App\Services\Payments\BankPayments;
use Illuminate\Support\Facades\DB;

/**
 * Charges a saved method for an invoice and records the payment. Used by the member pay page and by autopay.
 */
class InvoiceCharger
{
    public function __construct(private readonly BankPayments $bank) {}

    /**
     * @return Payment completed and applied to the invoice, or pending for a bank debit that has to clear
     *
     * @throws PaymentDeclinedException nothing was charged; the attempt is recorded as a failed payment
     * @throws GatewayUnavailableException nothing was charged
     * @throws \Throwable the outcome is unknown; do not charge again until someone has checked
     */
    public function charge(Invoice $invoice, SavedPaymentMethod $method, float $amount, string $idempotencyKey): Payment
    {
        $about = ['saved_payment_method_id' => $method->id, 'method' => $method->displayName(), 'last4' => $method->last4];
        $record = [
            'invoice_id' => $invoice->id,
            'member_id' => $invoice->member_id,
            'amount' => $amount,
            'payment_method' => $method->isBank() ? Payment::METHOD_ACH : $method->processor,
        ];

        try {
            $result = SavedMethods::vault($method->processor)->charge(
                $method,
                $amount,
                "Invoice #{$invoice->invoice_number}",
                $idempotencyKey,
                ['kind' => 'invoice', 'invoice_id' => $invoice->id, 'member_id' => $invoice->member_id],
            );
        } catch (PaymentDeclinedException $e) {
            Payment::create($record + [
                'status' => Payment::STATUS_FAILED,
                'payment_details' => $about + ['processor' => $method->processor, 'error' => $e->getMessage()],
                'failure_reason' => mb_substr($e->getMessage(), 0, 255),
            ]);

            throw $e;
        }

        $details = $result['details'] + $about;

        if ($method->isBank()) {
            return $this->bank->recordInvoicePayment($invoice, $invoice->member, $amount, ['details' => $details] + $result);
        }

        return DB::transaction(function () use ($invoice, $record, $result, $details) {
            $payment = Payment::create($record + [
                'transaction_id' => $result['transaction_id'],
                'status' => Payment::STATUS_COMPLETED,
                'payment_details' => $details,
                'paid_at' => now(),
            ]);

            // Fresh and locked: the invoice may have changed while the processor was answering.
            Invoice::lockForUpdate()->find($invoice->id)->applyPayment($payment);
            $invoice->refresh();

            return $payment;
        });
    }
}
