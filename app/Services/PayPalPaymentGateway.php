<?php

namespace App\Services;

use Core\Exceptions\AuthValidationException;
use Exception;
use PaypalServerSdkLib\Authentication\ClientCredentialsAuthCredentialsBuilder;
use PaypalServerSdkLib\Environment;
use PaypalServerSdkLib\Http\ApiResponse;
use PaypalServerSdkLib\Logging\LoggingConfigurationBuilder;
use PaypalServerSdkLib\Logging\RequestLoggingConfigurationBuilder;
use PaypalServerSdkLib\Logging\ResponseLoggingConfigurationBuilder;
use PaypalServerSdkLib\Models\CapturedPayment;
use PaypalServerSdkLib\PaypalServerSdkClientBuilder;
use Psr\Log\LogLevel;

class PayPalPaymentGateway implements PaymentGatewayInterface
{
    private const PREFER_REPRESENTATION = 'return=representation';

    protected $client;

    protected string $mode;

    protected string $currency;

    public function __construct()
    {
        $clientId = config('services.paypal.client_id') ?: '';
        $clientSecret = config('services.paypal.secret') ?: '';
        $this->mode = config('services.paypal.mode', 'sandbox');
        // Default currency can be set in config/services.php as 'paypal.currency'
        // Fallback to USD
        $this->currency = strtoupper(config('services.paypal.currency', 'USD'));

        $env = $this->mode === 'production' ? Environment::PRODUCTION : Environment::SANDBOX;

        $this->client = PaypalServerSdkClientBuilder::init()
            ->clientCredentialsAuthCredentials(
                ClientCredentialsAuthCredentialsBuilder::init($clientId, $clientSecret)
            )
            ->environment($env)
            ->loggingConfiguration(
                LoggingConfigurationBuilder::init()
                    ->level(LogLevel::INFO)
                    ->requestConfiguration(RequestLoggingConfigurationBuilder::init()->body(false))
                    ->responseConfiguration(ResponseLoggingConfigurationBuilder::init()->headers(false))
            )
            ->build();
    }

    /** The currency orders are made in; the browser script has to load with the same one. */
    public function currency(): string
    {
        return $this->currency;
    }

    public function processPayment(float $amount, array $paymentDetails): array
    {
        try {
            // If we have an order_id, capture it
            if (isset($paymentDetails['order_id'])) {
                return $this->captureOrder($paymentDetails['order_id']);
            }

            // Otherwise create a new order via OrdersController
            $ordersController = $this->client->getOrdersController();

            $currency = strtoupper($paymentDetails['currency'] ?? $this->currency ?? 'USD');

            $purchaseUnit = [
                'reference_id' => $paymentDetails['reference_id'] ?? $paymentDetails['invoice_id'] ?? 'default',
                'amount' => [
                    'currency_code' => $currency,
                    'value' => number_format($amount, 2, '.', ''),
                ],
            ];

            if (! empty($paymentDetails['invoice_id'])) {
                $purchaseUnit['invoice_id'] = $paymentDetails['invoice_id'];
            }

            if (! empty($paymentDetails['custom_id'])) {
                $purchaseUnit['custom_id'] = $paymentDetails['custom_id'];
            }

            if (! empty($paymentDetails['description'])) {
                $purchaseUnit['description'] = $paymentDetails['description'];
            }

            if (! empty($paymentDetails['items']) && is_array($paymentDetails['items'])) {
                $purchaseUnit['items'] = $paymentDetails['items'];
            }

            // Allow metadata/custom fields via soft_descriptor or custom_id where supported
            $body = [
                'intent' => 'CAPTURE',
                'purchase_units' => [$purchaseUnit],
                'application_context' => [
                    // PayPal caps brand_name at 127 characters.
                    'brand_name' => mb_substr(app(SettingsService::class)->organizationName(), 0, 127),
                    'locale' => 'en-US',
                    'landing_page' => 'BILLING',
                    'user_action' => 'PAY_NOW',
                    // No eChecks, which take days to clear.
                    'payment_method' => ['payee_preferred' => 'IMMEDIATE_PAYMENT_REQUIRED'],
                ],
            ];

            $collect = [
                'body' => $body,
                'prefer' => self::PREFER_REPRESENTATION,
            ];

            $apiResponse = $ordersController->createOrder($collect);

            if ($apiResponse->isError()) {
                return ['success' => false, 'error' => self::errorText($apiResponse)];
            }

            $result = $apiResponse->getResult();

            return [
                'success' => true,
                'order_id' => $result->getId(),
                'status' => $result->getStatus(),
                'details' => $result,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * A failure carries unknown => true when the money may have been taken (a timeout, say), as refundPayment() does.
     */
    protected function captureOrder(string $orderId): array
    {
        try {
            $ordersController = $this->client->getOrdersController();

            $collect = [
                'id' => $orderId,
                'prefer' => self::PREFER_REPRESENTATION,
            ];

            $apiResponse = $ordersController->captureOrder($collect);
            $captured = false;

            // An earlier try captured the order already; then read the capture it made.
            if ($apiResponse->isError() && str_contains((string) $apiResponse->getBody(), 'ORDER_ALREADY_CAPTURED')) {
                $captured = true;
                $apiResponse = $ordersController->getOrder(['id' => $orderId]);
            }

            if ($apiResponse->isError()) {
                return ['success' => false, 'error' => self::errorText($apiResponse)]
                    + ($captured || ! self::refused($apiResponse) ? ['unknown' => true] : []);
            }

            $result = $apiResponse->getResult();
            $unit = ($result->getPurchaseUnits() ?? [])[0] ?? null;
            $capture = ($unit?->getPayments()?->getCaptures() ?? [])[0] ?? null;

            if (! $capture) {
                return ['success' => false, 'error' => 'PayPal did not return the payment it took.', 'unknown' => true];
            }

            // REFUNDED means the office already gave the money back, so it must not count as paid.
            if (! in_array($capture->getStatus(), ['COMPLETED', 'PENDING'], true)) {
                return ['success' => false, 'error' => 'PayPal did not complete the payment.'];
            }

            return [
                'success' => true,
                // Refunds need the capture's ID, not the order's.
                'transaction_id' => $capture->getId(),
                'order_id' => $result->getId(),
                'status' => $result->getStatus(),
                'details' => $result,
            ];
        } catch (AuthValidationException) {
            // Nothing is sent without credentials.
            return ['success' => false, 'error' => 'The PayPal client ID or secret is not set.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'unknown' => true];
        }
    }

    /**
     * @throws \RuntimeException when PayPal can't be asked
     */
    public function getCapture(string $captureId): CapturedPayment
    {
        $response = $this->client->getPaymentsController()->getCapturedPayment(['captureId' => $captureId]);

        return $response->isError() ? throw new \RuntimeException(self::errorText($response)) : $response->getResult();
    }

    public function refundPayment(string $transactionId, ?float $amount = null, ?string $idempotencyKey = null): array
    {
        $options = ['captureId' => $transactionId, 'prefer' => self::PREFER_REPRESENTATION]
            + ($idempotencyKey ? ['paypalRequestId' => $idempotencyKey] : [])
            + ($amount === null ? [] : ['body' => ['amount' => [
                'currency_code' => $this->currency,
                'value' => number_format($amount, 2, '.', ''),
            ]]]);

        try {
            $response = $this->client->getPaymentsController()->refundCapturedPayment($options);
        } catch (AuthValidationException) {
            // Nothing is sent without credentials.
            return ['success' => false, 'error' => 'The PayPal client ID or secret is not set.', 'unknown' => false];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'unknown' => true];
        }

        if ($response->isError()) {
            return ['success' => false, 'error' => self::errorText($response), 'unknown' => ! self::refused($response)];
        }

        $refund = $response->getResult();

        if (in_array($refund->getStatus(), ['FAILED', 'CANCELLED'], true)) {
            return ['success' => false, 'error' => 'PayPal could not complete the refund.', 'unknown' => false];
        }

        return [
            'success' => true,
            'refund_id' => $refund->getId(),
            'status' => $refund->getStatus(),
            'details' => $refund,
        ];
    }

    /** PayPal said no, so no money moved. 409 means an earlier call for this payment is still running. */
    private static function refused(ApiResponse $response): bool
    {
        return $response->getStatusCode() >= 400 && $response->getStatusCode() < 500 && $response->getStatusCode() !== 409;
    }

    /** PayPal's own explanation. The SDK hands back failed calls as ordinary responses, so check isError() first. */
    private static function errorText(ApiResponse $response): string
    {
        $body = json_decode((string) $response->getBody(), true) ?: [];

        return $body['details'][0]['description'] ?? $body['message'] ?? 'PayPal answered with an error ('.$response->getStatusCode().').';
    }

    public function getPaymentDetails(string $transactionId): array
    {
        try {
            // Try to get as an order
            $ordersController = $this->client->getOrdersController();
            $apiResponse = $ordersController->getOrder(['id' => $transactionId]);

            if ($apiResponse->isError()) {
                return ['success' => false, 'error' => self::errorText($apiResponse)];
            }

            $result = $apiResponse->getResult();

            return [
                'success' => true,
                'details' => $result,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
