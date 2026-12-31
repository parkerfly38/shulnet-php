<?php

namespace App\Services;

use App\Models\Setting;
use Exception;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\InvalidArgumentException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Stripe;

class StripePaymentGateway implements PaymentGatewayInterface
{
    protected string $secretKey;

    public function __construct()
    {
        // Check database settings first, fall back to config
        // A blank setting falls back too; the settings row starts out as an empty string.
        $this->secretKey = Setting::where('key', 'stripe_secret_key')->value('value')
            ?: config('services.stripe.secret_key')
            ?: '';
        Stripe::setApiKey($this->secretKey);
    }

    public function processPayment(float $amount, array $paymentDetails): array
    {
        try {
            $paymentIntent = PaymentIntent::create([
                'amount' => (int) round($amount * 100), // Convert to cents
                'currency' => 'usd',
                'payment_method' => $paymentDetails['payment_method_id'] ?? null,
                'confirm' => true,
                // Cards only: they answer at once. Bank debits settle days later and go through StripeAch.
                'payment_method_types' => ['card'],
                // Decline a card that needs the bank's extra check, which our card forms can't show.
                'error_on_requires_action' => true,
                'description' => $paymentDetails['description'] ?? 'Invoice Payment',
                'metadata' => [
                    'invoice_id' => $paymentDetails['invoice_id'] ?? null,
                    'member_id' => $paymentDetails['member_id'] ?? null,
                ],
            ]);

            // Any other status means the money has not been taken.
            if ($paymentIntent->status !== 'succeeded') {
                return ['success' => false, 'error' => 'The card was not charged ('.$paymentIntent->status.'). Please try another card.'];
            }

            return [
                'success' => true,
                'transaction_id' => $paymentIntent->id,
                'status' => $paymentIntent->status,
                'details' => $paymentIntent->toArray(),
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function refundPayment(string $transactionId, ?float $amount = null, ?string $idempotencyKey = null): array
    {
        try {
            $refund = Refund::create(
                ['payment_intent' => $transactionId] + ($amount === null ? [] : ['amount' => (int) round($amount * 100)]),
                $idempotencyKey ? ['idempotency_key' => $idempotencyKey] : [],
            );
        } catch (Exception $e) {
            // A 4xx is Stripe saying no, and without a usable key nothing is sent. A dropped connection or a 5xx
            // says nothing about the money.
            $refused = $e instanceof AuthenticationException || $e instanceof InvalidArgumentException
                || ($e instanceof ApiErrorException && $e->getHttpStatus() >= 400 && $e->getHttpStatus() < 500);

            return ['success' => false, 'error' => $e->getMessage(), 'unknown' => ! $refused];
        }

        // "pending" is normal for bank refunds; Stripe sends a webhook if one fails later.
        if (in_array($refund->status, ['failed', 'canceled'], true)) {
            return ['success' => false, 'error' => 'Stripe could not complete the refund ('.($refund->failure_reason ?? $refund->status).').', 'unknown' => false];
        }

        return [
            'success' => true,
            'refund_id' => $refund->id,
            'status' => $refund->status,
            'details' => $refund->toArray(),
        ];
    }

    public function getPaymentDetails(string $transactionId): array
    {
        try {
            $paymentIntent = PaymentIntent::retrieve($transactionId);

            return [
                'success' => true,
                'details' => $paymentIntent->toArray(),
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
