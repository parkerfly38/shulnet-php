<?php

namespace App\Services\Payments\PayPal;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\Contracts\ReportsSettlement;
use App\Services\Payments\FinanceNotifier;
use App\Services\Payments\Vault\GatewayUnavailableException;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\PayPalPaymentGateway;
use Illuminate\Support\Facades\DB;
use PaypalServerSdkLib\Models\Order;
use PaypalServerSdkLib\Models\OrdersCapture;

/**
 * Pays an invoice with PayPal: the server creates the order, the member approves it in the browser, and the
 * server checks it, captures it and records it once. See README.md.
 */
class PayPalCheckout implements ReportsSettlement
{
    public function __construct(
        private readonly PayPalPaymentGateway $gateway,
        private readonly FinanceNotifier $office,
    ) {}

    /**
     * @param  float  $amount  already checked against the invoice's balance
     * @return string the order ID for the browser to approve
     *
     * @throws GatewayUnavailableException
     */
    public function createOrder(Invoice $invoice, float $amount): string
    {
        $result = $this->gateway->processPayment($amount, [
            'custom_id' => self::reference($invoice),
            'description' => mb_substr("Invoice #{$invoice->invoice_number}", 0, 127),
        ]);

        if (! $result['success'] || empty($result['order_id'])) {
            throw new GatewayUnavailableException('PayPal order: '.($result['error'] ?? 'no order ID'));
        }

        return $result['order_id'];
    }

    /** The payment this order already made on this invoice, if any. */
    public function recorded(Invoice $invoice, string $orderId): ?Payment
    {
        return $invoice->payments()->where('paypal_order_id', $orderId)->first();
    }

    /**
     * Capture an order the member approved and record it. The same order again returns the first payment.
     *
     * @return Payment completed and applied to the invoice, or pending while PayPal reviews it
     *
     * @throws PaymentDeclinedException nothing was charged
     * @throws GatewayUnavailableException nothing was charged
     * @throws \Throwable the money may have been taken; the office has been told
     */
    public function pay(Invoice $invoice, float $amount, string $orderId): Payment
    {
        if ($payment = $this->recorded($invoice, $orderId)) {
            return $payment;
        }

        $this->checkOrder($invoice, $amount, $orderId);
        $result = $this->capture($invoice, $amount, $orderId);

        try {
            $capture = self::captureIn($result['details']);

            if (! $this->isFor($invoice, $amount, $capture?->getAmount(), $capture?->getCustomId() ?? self::reference($invoice))) {
                throw new \RuntimeException("PayPal captured order {$orderId}, but not for this invoice and amount.");
            }

            return $this->record($invoice, $amount, $orderId, $capture, $result['details']);
        } catch (\Throwable $e) {
            $this->tellOffice($invoice, $amount, $orderId, 'PayPal took the money (transaction '.$result['transaction_id'].'), but it could not be recorded: '.$e->getMessage());

            throw $e;
        }
    }

    public function settlementStatus(string $transactionId): array
    {
        $capture = $this->gateway->getCapture($transactionId);

        return match ($capture->getStatus()) {
            'COMPLETED', 'PARTIALLY_REFUNDED' => ['status' => self::SETTLED, 'reason' => null],
            'PENDING' => ['status' => self::PENDING, 'reason' => null],
            default => ['status' => self::FAILED, 'reason' => 'PayPal did not complete the payment ('.$capture->getStatus().').'],
        };
    }

    /** Before any money moves: the order must be one made for this invoice and amount. */
    private function checkOrder(Invoice $invoice, float $amount, string $orderId): void
    {
        $result = $this->gateway->getPaymentDetails($orderId);

        if (! $result['success']) {
            throw new GatewayUnavailableException('PayPal order: '.$result['error']);
        }

        $units = $result['details']->getPurchaseUnits() ?? [];

        if (count($units) !== 1 || ! $this->isFor($invoice, $amount, $units[0]->getAmount(), $units[0]->getCustomId())) {
            throw new PaymentDeclinedException(__('This PayPal payment does not match this invoice. You were not charged. Please start again.'));
        }
    }

    /** @return array{transaction_id: string, details: Order} */
    private function capture(Invoice $invoice, float $amount, string $orderId): array
    {
        $result = $this->gateway->processPayment($amount, ['order_id' => $orderId]);

        // PayPal captures an order only once, so asking again is safe and usually settles what happened.
        if ($result['unknown'] ?? false) {
            $result = $this->gateway->processPayment($amount, ['order_id' => $orderId]);
        }

        if ($result['success']) {
            return $result;
        }

        if ($result['unknown'] ?? false) {
            $this->tellOffice($invoice, $amount, $orderId, 'PayPal did not say whether the payment went through: '.$result['error']);

            throw new \RuntimeException("PayPal order {$orderId} is unconfirmed: {$result['error']}");
        }

        Payment::create([
            'invoice_id' => $invoice->id,
            'member_id' => $invoice->member_id,
            'amount' => $amount,
            'payment_method' => 'paypal',
            'status' => Payment::STATUS_FAILED,
            'payment_details' => ['order_id' => $orderId, 'error' => $result['error']],
            'failure_reason' => mb_substr($result['error'], 0, 255),
        ]);

        throw new PaymentDeclinedException($result['error']);
    }

    private function record(Invoice $invoice, float $amount, string $orderId, OrdersCapture $capture, Order $details): Payment
    {
        return DB::transaction(function () use ($invoice, $amount, $orderId, $capture, $details) {
            // Fresh and locked: the same order may be arriving twice, or the invoice may have changed meanwhile.
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if ($payment = $this->recorded($locked, $orderId)) {
                return $payment;
            }

            $held = $capture->getStatus() === 'PENDING';
            $payment = Payment::create([
                'invoice_id' => $locked->id,
                'member_id' => $locked->member_id,
                'amount' => $amount,
                'payment_method' => 'paypal',
                'transaction_id' => $capture->getId(),
                'paypal_order_id' => $orderId,
                'status' => $held ? Payment::STATUS_PENDING : Payment::STATUS_COMPLETED,
                'payment_details' => $details,
                'paid_at' => now(),
            ]);

            if (! $held) {
                $locked->applyPayment($payment);
            }

            $invoice->refresh();

            return $payment;
        });
    }

    /** @param  ?object  $money  the SDK's Money or AmountWithBreakdown */
    private function isFor(Invoice $invoice, float $amount, ?object $money, ?string $reference): bool
    {
        return $money !== null
            && $reference === self::reference($invoice)
            && $money->getCurrencyCode() === $this->gateway->currency()
            && (int) round((float) $money->getValue() * 100) === (int) round($amount * 100);
    }

    private static function reference(Invoice $invoice): string
    {
        return 'invoice-'.$invoice->id;
    }

    private static function captureIn(Order $order): ?OrdersCapture
    {
        return (($order->getPurchaseUnits() ?? [])[0] ?? null)?->getPayments()?->getCaptures()[0] ?? null;
    }

    private function tellOffice(Invoice $invoice, float $amount, string $orderId, string $problem): void
    {
        $this->office->notify('PayPal payment needs checking: invoice '.$invoice->invoice_number, [
            'Member: '.trim($invoice->member?->first_name.' '.$invoice->member?->last_name),
            'Amount: $'.number_format($amount, 2),
            'PayPal order: '.$orderId,
            $problem,
            'Look the order up in PayPal. If the member was charged, record the payment on the invoice or refund it in PayPal.',
        ], url('/admin/invoices/'.$invoice->id));
    }
}
