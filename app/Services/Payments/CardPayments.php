<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;

/**
 * Charges a card the member just entered for an invoice, and records the payment. Used by the member pay page
 * and the mobile API. The server always makes the charge itself; a caller's word that it was paid is never enough.
 */
class CardPayments
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * What the caller must send for the active processor to charge a card. PayPal has its own flow.
     *
     * @return array<string, string>
     */
    public static function rules(): array
    {
        return match (PaymentService::activeProcessor()) {
            'stripe' => ['payment_method_id' => 'required|string|max:255'],
            'authorize_net' => [
                'card_number' => 'required|string',
                'expiration_date' => 'required|string',
                'cvv' => 'required|string',
            ],
            default => [],
        };
    }

    /**
     * @param  float  $amount  already checked against the invoice's payable balance
     * @param  array<string, string>  $card  validated against rules()
     *
     * @throws PaymentDeclinedException the attempt is recorded as a failed payment
     * @throws \Throwable the card may have been charged; do not charge again until someone has checked
     */
    public function pay(Invoice $invoice, float $amount, array $card): Payment
    {
        $record = [
            'invoice_id' => $invoice->id,
            'member_id' => $invoice->member_id,
            'amount' => $amount,
            'payment_method' => PaymentService::activeProcessor(),
        ];

        $result = $this->payments->processPayment($amount, $card + [
            'invoice_id' => $invoice->id,
            'member_id' => $invoice->member_id,
            'description' => "Invoice #{$invoice->invoice_number}",
        ]);

        if (! $result['success']) {
            $error = $result['error'] ?? 'Unknown error';
            Payment::create($record + ['status' => Payment::STATUS_FAILED, 'payment_details' => ['error' => $error]]);

            throw new PaymentDeclinedException($error);
        }

        return DB::transaction(function () use ($invoice, $record, $result) {
            $payment = Payment::create($record + [
                'transaction_id' => $result['transaction_id'] ?? null,
                'status' => Payment::STATUS_COMPLETED,
                'payment_details' => $result['details'] ?? null,
                'paid_at' => now(),
            ]);

            // Fresh and locked: the invoice may have changed while the processor was answering.
            Invoice::lockForUpdate()->findOrFail($invoice->id)->applyPayment($payment);
            $invoice->refresh();

            return $payment;
        });
    }
}
