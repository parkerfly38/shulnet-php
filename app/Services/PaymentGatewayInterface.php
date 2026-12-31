<?php

namespace App\Services;

interface PaymentGatewayInterface
{
    /**
     * Process a payment
     */
    public function processPayment(float $amount, array $paymentDetails): array;

    /**
     * Return money for a completed payment; a null amount returns all of it.
     *
     * On success: refund_id and status. Otherwise error, plus unknown: false when the processor refused and no
     * money moved, true when it may have moved (a timeout, say), so nobody may retry without checking first.
     *
     * @param  string|null  $idempotencyKey  the same key never refunds twice, where the processor supports keys
     * @return array{success: bool, refund_id?: ?string, status?: ?string, error?: string, unknown?: bool, details?: mixed}
     */
    public function refundPayment(string $transactionId, ?float $amount = null, ?string $idempotencyKey = null): array;

    /**
     * Get payment details
     */
    public function getPaymentDetails(string $transactionId): array;
}
