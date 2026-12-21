<?php

namespace App\Services\Payments\Vault;

use App\Models\Member;
use App\Models\SavedPaymentMethod;
use App\Models\Setting;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\PermissionException;
use Stripe\Exception\RateLimitException;
use Stripe\StripeClient;

/**
 * Saved methods as Stripe PaymentMethods attached to a Customer. The browser confirms a SetupIntent with
 * Stripe.js, so card and bank numbers never reach this server; confirmedMethod() then reads the result back.
 */
class StripeVault implements PaymentVault
{
    /**
     * @param  'card'|'bank'  $type
     * @return array{client_secret: string}
     */
    public function createSetupIntent(Member $member, string $type, ?string $customerId): array
    {
        $customerId ??= $this->client()->customers->create([
            'name' => trim($member->first_name.' '.$member->last_name),
            'email' => $member->email,
            'metadata' => ['member_id' => (string) $member->id],
        ])->id;

        $params = [
            'customer' => $customerId,
            'usage' => 'off_session',
            'payment_method_types' => ['card'],
            'metadata' => ['member_id' => (string) $member->id],
        ];

        if ($type === SavedPaymentMethod::TYPE_BANK) {
            $params['payment_method_types'] = ['us_bank_account'];
            // Instant only: an account waiting on micro-deposits can't be charged, so it isn't offered.
            $params['payment_method_options'] = ['us_bank_account' => [
                'verification_method' => 'instant',
                'financial_connections' => ['permissions' => ['payment_method']],
            ]];
        }

        return ['client_secret' => $this->client()->setupIntents->create($params)->client_secret];
    }

    /**
     * The method the browser saved, checked to be this member's.
     *
     * @return array<string, mixed> SavedPaymentMethod attributes
     *
     * @throws PaymentDeclinedException
     */
    public function confirmedMethod(Member $member, string $setupIntentId): array
    {
        try {
            $intent = $this->client()->setupIntents->retrieve($setupIntentId, ['expand' => ['payment_method']]);
        } catch (\Throwable $e) {
            report($e);
            throw new PaymentDeclinedException('We could not find that payment method. Please try again.');
        }

        if ((string) ($intent->metadata['member_id'] ?? '') !== (string) $member->id
            || $intent->status !== 'succeeded' || ! is_object($intent->payment_method) || ! $intent->customer) {
            throw new PaymentDeclinedException('The payment method was not saved. Please try again.');
        }

        $method = $intent->payment_method;
        $common = [
            'processor' => 'stripe',
            'gateway_customer_id' => is_string($intent->customer) ? $intent->customer : $intent->customer->id,
            'gateway_method_id' => $method->id,
        ];

        return match ($method->type) {
            'card' => $common + [
                'type' => SavedPaymentMethod::TYPE_CARD,
                'label' => ucwords((string) $method->card->brand),
                'last4' => $method->card->last4,
                'exp_month' => $method->card->exp_month,
                'exp_year' => $method->card->exp_year,
            ],
            'us_bank_account' => $common + [
                'type' => SavedPaymentMethod::TYPE_BANK,
                'label' => $method->us_bank_account->bank_name,
                'last4' => $method->us_bank_account->last4,
            ],
            default => throw new PaymentDeclinedException('That kind of payment method can\'t be saved.'),
        };
    }

    public function charge(SavedPaymentMethod $method, float $amount, string $description, string $idempotencyKey, array $metadata = []): array
    {
        try {
            $intent = $this->client()->paymentIntents->create([
                'amount' => (int) round($amount * 100),
                'currency' => 'usd',
                'customer' => $method->gateway_customer_id,
                'payment_method' => $method->gateway_method_id,
                'payment_method_types' => [$method->isBank() ? 'us_bank_account' : 'card'],
                'off_session' => true,
                'confirm' => true,
                'description' => $description,
                'metadata' => array_map('strval', $metadata),
            ], ['idempotency_key' => $idempotencyKey]);
        } catch (AuthenticationException|PermissionException|RateLimitException $e) {
            throw new GatewayUnavailableException($e->getMessage(), 0, $e);
        } catch (CardException $e) {
            throw new PaymentDeclinedException($e->getStripeCode() === 'authentication_required'
                ? 'The bank asks the cardholder to approve this payment. Please pay this invoice online.'
                : $e->getMessage(), 0, $e);
        } catch (InvalidRequestException $e) {
            throw new PaymentDeclinedException($e->getMessage(), 0, $e);
        }

        $clearing = $method->isBank() && $intent->status === 'processing';

        if (! $clearing && $intent->status !== 'succeeded') {
            // "processing" on a card could still go through, so that one is not a decline.
            throw in_array($intent->status, ['requires_payment_method', 'requires_action', 'canceled'], true)
                ? new PaymentDeclinedException($intent->last_payment_error?->message ?? 'The payment was declined.')
                : new \RuntimeException("Stripe left payment {$intent->id} in the state {$intent->status}.");
        }

        return [
            'transaction_id' => $intent->id,
            'settled' => ! $clearing,
            'details' => ['processor' => 'stripe'],
        ];
    }

    public function forget(SavedPaymentMethod $method): void
    {
        try {
            $this->client()->paymentMethods->detach($method->gateway_method_id);
        } catch (RateLimitException $e) {
            throw $e;
        } catch (InvalidRequestException) {
            // Already detached or deleted in Stripe.
        }
    }

    private function client(): StripeClient
    {
        return new StripeClient([
            'api_key' => (string) (Setting::where('key', 'stripe_secret_key')->value('value') ?: config('services.stripe.secret_key')),
        ]);
    }
}
