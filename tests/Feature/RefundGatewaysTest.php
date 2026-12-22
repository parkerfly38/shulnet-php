<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\AuthorizeNetPaymentGateway;
use App\Services\PayPalPaymentGateway;
use App\Services\StripePaymentGateway;
use Core\Exceptions\AuthValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use net\authorize\api\contract\v1 as AnetAPI;
use PaypalServerSdkLib\Http\ApiResponse;
use PaypalServerSdkLib\Models\Order;
use PaypalServerSdkLib\Models\OrdersCapture;
use PaypalServerSdkLib\Models\PaymentCollection;
use PaypalServerSdkLib\Models\PurchaseUnit;
use PaypalServerSdkLib\Models\Refund;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/** What each gateway sends for a refund, and how it reads the answer. The processors themselves are not called. */
class RefundGatewaysTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function stripe(array|\Throwable $answer): ClientInterface
    {
        Setting::set('stripe_secret_key', 'sk_test_x');
        $http = new class($answer) implements ClientInterface
        {
            public array $sent = [];

            public function __construct(private array|\Throwable $answer) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->sent[] = compact('absUrl', 'headers', 'params');

                return $this->answer instanceof \Throwable ? throw $this->answer : [json_encode($this->answer[1]), $this->answer[0], []];
            }
        };
        ApiRequestor::setHttpClient($http);

        return $http;
    }

    public function test_stripe_refunds_whole_cents_with_an_idempotency_key(): void
    {
        $http = $this->stripe([200, ['id' => 're_1', 'object' => 'refund', 'status' => 'pending']]);

        $result = (new StripePaymentGateway)->refundPayment('pi_1', 19.99, 'refund-k');

        $this->assertTrue($result['success']);
        $this->assertSame('re_1', $result['refund_id']);
        $this->assertStringEndsWith('/v1/refunds', $http->sent[0]['absUrl']);
        $this->assertSame(['payment_intent' => 'pi_1', 'amount' => 1999], $http->sent[0]['params']);
        $this->assertContains('Idempotency-Key: refund-k', $http->sent[0]['headers']);
    }

    public function test_stripe_tells_a_refusal_from_an_unknown_outcome(): void
    {
        $refund = function (array|\Throwable $answer) {
            $this->stripe($answer);

            return array_intersect_key((new StripePaymentGateway)->refundPayment('pi_1', 5.0, 'k'), ['success' => 1, 'unknown' => 1]);
        };
        $refused = ['success' => false, 'unknown' => false];
        $unknown = ['success' => false, 'unknown' => true];

        $this->assertSame($refused, $refund([400, ['error' => ['type' => 'invalid_request_error', 'message' => 'Already refunded.']]]));
        $this->assertSame($refused, $refund([200, ['id' => 're_1', 'object' => 'refund', 'status' => 'failed']]));
        $this->stripe([200, []]);
        Setting::set('stripe_secret_key', '');
        config(['services.stripe.secret_key' => '']);
        $this->assertFalse((new StripePaymentGateway)->refundPayment('pi_1', 5.0, 'k')['unknown'], 'Nothing is sent without a key.');

        $this->assertSame($unknown, $refund([500, ['error' => ['type' => 'api_error', 'message' => 'Oops.']]]));
        $this->assertSame($unknown, $refund(new ApiConnectionException('timed out')));
    }

    private function paypal(?object $orders = null, ?object $payments = null): PayPalPaymentGateway
    {
        $gateway = new PayPalPaymentGateway;
        (new \ReflectionProperty($gateway, 'client'))->setValue($gateway, new class($orders, $payments)
        {
            public function __construct(private ?object $orders, private ?object $payments) {}

            public function getOrdersController(): ?object
            {
                return $this->orders;
            }

            public function getPaymentsController(): ?object
            {
                return $this->payments;
            }
        });

        return $gateway;
    }

    private function paypalAnswer(int $status, mixed $result, string $body = '{}'): ApiResponse
    {
        return new ApiResponse(null, $status, null, [], $result, $body);
    }

    public function test_paypal_refunds_a_capture(): void
    {
        $refund = new Refund;
        $refund->setId('R-1');
        $refund->setStatus('COMPLETED');
        $payments = \Mockery::mock();
        $payments->shouldReceive('refundCapturedPayment')->once()->withArgs(fn ($o) => $o['captureId'] === 'CAP-1'
            && $o['paypalRequestId'] === 'refund-k' && $o['body']['amount'] === ['currency_code' => 'USD', 'value' => '19.99'])
            ->andReturn($this->paypalAnswer(201, $refund));

        $result = $this->paypal(payments: $payments)->refundPayment('CAP-1', 19.99, 'refund-k');

        $this->assertSame([true, 'R-1'], [$result['success'], $result['refund_id']]);
    }

    public function test_paypal_error_responses_are_not_mistaken_for_refunds(): void
    {
        $payments = \Mockery::mock();
        $payments->shouldReceive('refundCapturedPayment')->andThrow(AuthValidationException::init(['no client ID']));
        $this->assertFalse($this->paypal(payments: $payments)->refundPayment('CAP-1', 5.0, 'k')['unknown']);

        foreach ([[422, false], [409, true], [500, true]] as [$status, $unknown]) {
            $payments = \Mockery::mock();
            $payments->shouldReceive('refundCapturedPayment')->andReturn($this->paypalAnswer($status, [], '{"details":[{"description":"The capture has already been fully refunded."}]}'));

            $this->assertSame(
                ['success' => false, 'error' => 'The capture has already been fully refunded.', 'unknown' => $unknown],
                $this->paypal(payments: $payments)->refundPayment('CAP-1', 5.0, 'k'),
            );
        }
    }

    public function test_a_paypal_payment_keeps_the_capture_id_and_a_failed_one_is_a_failure(): void
    {
        $capture = new OrdersCapture;
        $capture->setId('CAP-1');
        $capture->setStatus('COMPLETED');
        $collection = new PaymentCollection;
        $collection->setCaptures([$capture]);
        $unit = new PurchaseUnit;
        $unit->setPayments($collection);
        $order = new Order;
        $order->setId('ORDER-1');
        $order->setStatus('COMPLETED');
        $order->setPurchaseUnits([$unit]);

        $orders = \Mockery::mock();
        $orders->shouldReceive('captureOrder')->times(3)->andReturn(
            $this->paypalAnswer(201, $order),
            $this->paypalAnswer(422, [], '{"details":[{"issue":"ORDER_ALREADY_CAPTURED"}]}'),
            $this->paypalAnswer(422, [], '{"details":[{"issue":"INSTRUMENT_DECLINED","description":"The card was declined."}]}'),
        );
        $orders->shouldReceive('getOrder')->once()->andReturn($this->paypalAnswer(200, $order));
        $gateway = $this->paypal($orders);

        $this->assertSame('CAP-1', $gateway->processPayment(5, ['order_id' => 'ORDER-1'])['transaction_id']);
        $this->assertSame('CAP-1', $gateway->processPayment(5, ['order_id' => 'ORDER-1'])['transaction_id']);
        $this->assertSame(['success' => false, 'error' => 'The card was declined.'], $gateway->processPayment(5, ['order_id' => 'ORDER-1']));
    }

    private function transaction(string $status): AnetAPI\TransactionDetailsType
    {
        $card = new AnetAPI\CreditCardMaskedType;
        $card->setCardNumber('XXXX1111');
        $payment = new AnetAPI\PaymentMaskedType;
        $payment->setCreditCard($card);
        $transaction = new AnetAPI\TransactionDetailsType;
        $transaction->setTransId('6001');
        $transaction->setTransactionStatus($status);
        $transaction->setSettleAmount(50.0);
        $transaction->setPayment($payment);

        return $transaction;
    }

    public function test_authorize_net_refunds_settled_payments_and_voids_unsettled_ones(): void
    {
        $refund = AuthorizeNetPaymentGateway::refundRequest($this->transaction('settledSuccessfully'), 20.0);
        $this->assertSame(['refundTransaction', 20.0, '6001', '1111'], [
            $refund->getTransactionType(), $refund->getAmount(), $refund->getRefTransId(), $refund->getPayment()->getCreditCard()->getCardNumber(),
        ]);

        $void = AuthorizeNetPaymentGateway::refundRequest($this->transaction('capturedPendingSettlement'), 50.0);
        $this->assertSame(['voidTransaction', '6001'], [$void->getTransactionType(), $void->getRefTransId()]);

        foreach ([['capturedPendingSettlement', 20.0], ['voided', 50.0]] as [$status, $amount]) {
            try {
                AuthorizeNetPaymentGateway::refundRequest($this->transaction($status), $amount);
                $this->fail("{$status} should be refused");
            } catch (\DomainException $e) {
                $this->assertStringContainsString('Authorize.Net', $e->getMessage());
            }
        }
    }

    public function test_authorize_net_answers_are_sorted(): void
    {
        $answer = function (string $result, ?string $code, string $message = 'I00001') {
            $response = new AnetAPI\CreateTransactionResponse;
            $response->set(['messages' => ['resultCode' => $result, 'message' => [['code' => $message, 'text' => 'text']]]]
                + ($code === null ? [] : ['transactionResponse' => ['responseCode' => $code, 'transId' => '7001']]));

            return AuthorizeNetPaymentGateway::refundResult($response);
        };

        $this->assertSame('7001', $answer('Ok', '1')['refund_id']);
        $this->assertFalse($answer('Error', '3', 'E00027')['unknown']);
        $this->assertTrue($answer('Ok', '4')['unknown']);
        $this->assertTrue($answer('Error', null, 'E00001')['unknown']);
        $this->assertTrue(AuthorizeNetPaymentGateway::refundResult(null)['unknown']);
    }
}
