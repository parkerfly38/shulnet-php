<?php

namespace App\Services\Payments;

use App\Models\Setting;
use App\Services\Payments\Contracts\ReportsSettlement;
use Stripe\Event;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Stripe ACH Direct Debit (us_bank_account). The page asks for an intent, the payer links their bank with
 * Stripe (Financial Connections, or micro-deposits) and confirms it in the browser, and the server checks
 * the confirmed intent before recording anything. Settlement arrives by webhook a few business days later.
 */
class StripeAch implements ReportsSettlement
{
    /** Intent states after the payer confirmed: clearing, cleared, or waiting for micro-deposit verification. */
    private const SUBMITTED = ['processing', 'succeeded', 'requires_action'];

    /**
     * @param  array<string, string|int>  $metadata  what the intent is for; checked again when it comes back
     * @return array{id: string, client_secret: string}
     */
    public function createIntent(float $amount, array $metadata, string $description): array
    {
        $intent = $this->client()->paymentIntents->create([
            'amount' => self::cents($amount),
            'currency' => 'usd',
            'payment_method_types' => ['us_bank_account'],
            'payment_method_options' => [
                'us_bank_account' => [
                    'verification_method' => 'automatic',
                    'financial_connections' => ['permissions' => ['payment_method']],
                ],
            ],
            'description' => $description,
            'metadata' => array_map('strval', $metadata),
        ]);

        return ['id' => $intent->id, 'client_secret' => $intent->client_secret];
    }

    /**
     * The intent the browser confirmed, checked against what this page asked for.
     *
     * @param  array<string, string|int>  $metadata
     * @return array{transaction_id: string, settled: bool, details: array<string, mixed>}
     *
     * @throws BankPaymentException
     */
    public function confirmedIntent(string $intentId, float $amount, array $metadata): array
    {
        try {
            $intent = $this->client()->paymentIntents->retrieve($intentId, ['expand' => ['payment_method']]);
        } catch (\Throwable $e) {
            report($e);
            throw new BankPaymentException('We could not find that bank payment. Please try again.');
        }

        $matches = $intent->amount === self::cents($amount)
            && $intent->currency === 'usd'
            && in_array('us_bank_account', (array) $intent->payment_method_types, true)
            && collect($metadata)->every(fn ($value, $key) => (string) ($intent->metadata[$key] ?? '') === (string) $value);

        if (! $matches) {
            throw new BankPaymentException('That bank payment does not match this page. Please start again.');
        }

        if (! in_array($intent->status, self::SUBMITTED, true)) {
            throw new BankPaymentException($intent->last_payment_error?->message ?? 'The bank payment was not completed.');
        }

        $bank = $intent->payment_method?->us_bank_account ?? null;

        return [
            'transaction_id' => $intent->id,
            'settled' => $intent->status === 'succeeded',
            'details' => array_filter([
                'processor' => 'stripe',
                'bank_name' => $bank?->bank_name,
                'last4' => $bank?->last4,
                'verification_url' => $intent->status === 'requires_action'
                    ? ($intent->next_action?->verify_with_microdeposits?->hosted_verification_url ?? null)
                    : null,
            ]),
        ];
    }

    public function settlementStatus(string $transactionId): array
    {
        $intent = $this->client()->paymentIntents->retrieve($transactionId);

        return self::statusOf($intent);
    }

    /** @return array{status: string, reason: ?string} */
    public static function statusOf(PaymentIntent $intent): array
    {
        return match ($intent->status) {
            'succeeded' => ['status' => self::SETTLED, 'reason' => null],
            'processing', 'requires_action', 'requires_confirmation' => ['status' => self::PENDING, 'reason' => null],
            default => ['status' => self::FAILED, 'reason' => $intent->last_payment_error?->message ?? 'The bank debit was not completed ('.$intent->status.').'],
        };
    }

    /**
     * A webhook delivery, verified with the signing secret from Settings.
     *
     * @throws \UnexpectedValueException|\Stripe\Exception\SignatureVerificationException
     */
    public function webhookEvent(string $payload, string $signature): Event
    {
        $secret = (string) Setting::where('key', 'stripe_webhook_secret')->value('value');

        if ($secret === '') {
            throw new \UnexpectedValueException('The Stripe webhook signing secret is not set.');
        }

        return Webhook::constructEvent($payload, $signature, $secret);
    }

    private function client(): StripeClient
    {
        return new StripeClient((string) (Setting::where('key', 'stripe_secret_key')->value('value') ?: config('services.stripe.secret_key')));
    }

    private static function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
