<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\SavedPaymentMethod;
use App\Models\Setting;
use App\Services\Payments\Vault\GatewayUnavailableException;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\Payments\Vault\StripeVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/**
 * Runs the real Stripe SDK against canned HTTP answers: what is sent, and how each answer is understood.
 */
class StripeVaultTest extends TestCase
{
    use RefreshDatabase;

    private ClientInterface $http;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('stripe_secret_key', 'sk_test_x');

        $this->http = new class implements ClientInterface
        {
            public array $sent = [];

            /** @var array{0: int, 1: array<string, mixed>}|\Throwable */
            public array|\Throwable $answer = [200, []];

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->sent[] = compact('method', 'absUrl', 'headers', 'params');

                if ($this->answer instanceof \Throwable) {
                    throw $this->answer;
                }

                return [json_encode($this->answer[1]), $this->answer[0], []];
            }
        };
        ApiRequestor::setHttpClient($this->http);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function method(string $type = 'card'): SavedPaymentMethod
    {
        return new SavedPaymentMethod(['processor' => 'stripe', 'type' => $type, 'gateway_customer_id' => 'cus_1', 'gateway_method_id' => 'pm_1']);
    }

    private function charge(string $type = 'card'): array
    {
        return app(StripeVault::class)->charge($this->method($type), 19.99, 'Invoice #1', 'key-1', ['invoice_id' => 5]);
    }

    private function intent(string $status): array
    {
        return [200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => $status, 'last_payment_error' => null]];
    }

    public function test_charges_the_token_off_session_with_an_idempotency_key(): void
    {
        $this->http->answer = $this->intent('succeeded');

        $this->assertSame(['transaction_id' => 'pi_1', 'settled' => true, 'details' => ['processor' => 'stripe']], $this->charge());

        $sent = $this->http->sent[0];
        $this->assertStringEndsWith('/v1/payment_intents', $sent['absUrl']);
        $this->assertContains('Idempotency-Key: key-1', $sent['headers']);
        $this->assertSame([1999, 'cus_1', 'pm_1', ['card']], [$sent['params']['amount'], $sent['params']['customer'], $sent['params']['payment_method'], $sent['params']['payment_method_types']]);
        $this->assertContains($sent['params']['off_session'], [true, 'true']);
    }

    public function test_a_bank_debit_is_clearing_but_a_card_left_processing_is_unknown(): void
    {
        $this->http->answer = $this->intent('processing');

        $this->assertFalse($this->charge('bank')['settled']);

        $this->assertSame(\RuntimeException::class, $this->thrownBy(fn () => $this->charge()));
    }

    public function test_errors_are_sorted_into_declined_unavailable_and_unknown(): void
    {
        $error = fn (int $status, array $error) => [$status, ['error' => $error + ['message' => 'No.']]];

        $cases = [
            [PaymentDeclinedException::class, $error(402, ['type' => 'card_error', 'code' => 'card_declined'])],
            [PaymentDeclinedException::class, $error(402, ['type' => 'card_error', 'code' => 'authentication_required'])],
            [PaymentDeclinedException::class, $error(400, ['type' => 'invalid_request_error', 'code' => 'resource_missing'])],
            [GatewayUnavailableException::class, $error(401, ['type' => 'invalid_request_error'])],
            [GatewayUnavailableException::class, $error(429, ['type' => 'invalid_request_error'])],
            [PaymentDeclinedException::class, $this->intent('requires_payment_method')],
        ];

        foreach ($cases as $i => [$expected, $answer]) {
            $this->http->answer = $answer;
            $this->assertSame($expected, $this->thrownBy(fn () => $this->charge()), "Case {$i}");
        }

        // A lost connection or a Stripe failure says nothing about the money, so it must be neither of the above.
        foreach ([new ApiConnectionException('timeout'), $error(500, ['type' => 'api_error'])] as $answer) {
            $this->http->answer = $answer;
            $this->assertNotContains($this->thrownBy(fn () => $this->charge()), [null, PaymentDeclinedException::class, GatewayUnavailableException::class]);
        }
    }

    public function test_a_confirmed_setup_belongs_to_the_member_who_started_it(): void
    {
        $member = Member::factory()->create();
        $this->http->answer = [200, [
            'id' => 'seti_1', 'object' => 'setup_intent', 'status' => 'succeeded', 'customer' => 'cus_1', 'metadata' => ['member_id' => (string) $member->id],
            'payment_method' => ['id' => 'pm_1', 'object' => 'payment_method', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 4, 'exp_year' => 2040]],
        ]];
        $vault = app(StripeVault::class);

        $saved = $vault->confirmedMethod($member, 'seti_1');
        $this->assertSame(['pm_1', 'cus_1', 'Visa', '4242'], [$saved['gateway_method_id'], $saved['gateway_customer_id'], $saved['label'], $saved['last4']]);

        $this->assertSame(PaymentDeclinedException::class, $this->thrownBy(fn () => $vault->confirmedMethod(Member::factory()->create(), 'seti_1')));
    }

    public function test_removing_a_method_that_is_already_gone_succeeds(): void
    {
        $this->http->answer = [400, ['error' => ['type' => 'invalid_request_error', 'message' => 'Not attached.']]];
        app(StripeVault::class)->forget($this->method());

        $this->http->answer = [500, ['error' => ['type' => 'api_error', 'message' => 'Down.']]];
        $this->assertNotNull($this->thrownBy(fn () => app(StripeVault::class)->forget($this->method())));
    }

    /** @return class-string|null */
    private function thrownBy(callable $callback): ?string
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            return $e::class;
        }

        return null;
    }
}
