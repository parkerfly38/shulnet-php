<?php

namespace App\Services;

use Exception;
use net\authorize\api\constants\ANetEnvironment;
use net\authorize\api\contract\v1 as AnetAPI;
use net\authorize\api\controller as AnetController;

class AuthorizeNetPaymentGateway implements PaymentGatewayInterface
{
    protected string $apiLoginId;

    protected string $transactionKey;

    protected string $environment;

    public function __construct()
    {
        $this->apiLoginId = config('services.authorize_net.api_login_id') ?: '';
        $this->transactionKey = config('services.authorize_net.transaction_key') ?: '';
        $this->environment = config('services.authorize_net.environment', 'sandbox');
    }

    public function processPayment(float $amount, array $paymentDetails): array
    {
        try {
            // Set the transaction's reference ID
            $refId = 'ref'.time();

            // Create the payment object
            $creditCard = new AnetAPI\CreditCardType;
            $creditCard->setCardNumber($paymentDetails['card_number']);
            $creditCard->setExpirationDate($paymentDetails['expiration_date']);
            $creditCard->setCardCode($paymentDetails['cvv']);

            $paymentOne = new AnetAPI\PaymentType;
            $paymentOne->setCreditCard($creditCard);

            // Create the transaction request
            $transactionRequestType = new AnetAPI\TransactionRequestType;
            $transactionRequestType->setTransactionType('authCaptureTransaction');
            $transactionRequestType->setAmount($amount);
            $transactionRequestType->setPayment($paymentOne);

            // Create the request
            $request = new AnetAPI\CreateTransactionRequest;
            $request->setMerchantAuthentication($this->getMerchantAuthentication());
            $request->setRefId($refId);
            $request->setTransactionRequest($transactionRequestType);

            // Execute the request
            $controller = new AnetController\CreateTransactionController($request);
            $response = $controller->executeWithApiResponse(
                $this->environment === 'production'
                    ? ANetEnvironment::PRODUCTION
                    : ANetEnvironment::SANDBOX
            );

            if ($response != null) {
                if ($response->getMessages()->getResultCode() == 'Ok') {
                    $tresponse = $response->getTransactionResponse();

                    if ($tresponse != null && $tresponse->getMessages() != null) {
                        return [
                            'success' => true,
                            'transaction_id' => $tresponse->getTransId(),
                            'status' => 'completed',
                            'details' => [
                                'auth_code' => $tresponse->getAuthCode(),
                                'message' => $tresponse->getMessages()[0]->getDescription(),
                            ],
                        ];
                    }
                }

                $errorMessages = $response->getMessages()->getMessage();

                return [
                    'success' => false,
                    'error' => $errorMessages[0]->getText(),
                ];
            }

            return [
                'success' => false,
                'error' => 'No response from Authorize.NET',
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Authorize.Net refunds only settled transactions (settlement is nightly). Before that the whole payment can
     * be voided, but not part of it. It has no idempotency keys, so callers must not repeat an unknown outcome.
     */
    public function refundPayment(string $transactionId, ?float $amount = null, ?string $idempotencyKey = null): array
    {
        try {
            $lookup = $this->getPaymentDetails($transactionId);
        } catch (\Throwable $e) {
            $lookup = ['success' => false, 'error' => $e->getMessage()];
        }

        if (! $lookup['success']) {
            return ['success' => false, 'error' => 'Authorize.Net could not look up the payment: '.$lookup['error'], 'unknown' => false];
        }

        try {
            $request = new AnetAPI\CreateTransactionRequest;
            $request->setMerchantAuthentication($this->getMerchantAuthentication());
            $request->setRefId(substr(md5($idempotencyKey ?? uniqid('', true)), 0, 20));
            $request->setTransactionRequest(self::refundRequest($lookup['details'], $amount));
        } catch (\DomainException $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'unknown' => false];
        }

        try {
            return self::refundResult($this->sendTransaction($request));
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'unknown' => true];
        }
    }

    /**
     * The void or refund that returns this money, from the original transaction as Authorize.Net reports it.
     *
     * @throws \DomainException when it can't be refunded now
     */
    public static function refundRequest(AnetAPI\TransactionDetailsType $original, ?float $amount): AnetAPI\TransactionRequestType
    {
        $total = round((float) $original->getSettleAmount(), 2);
        $amount = round($amount ?? $total, 2);

        $transaction = new AnetAPI\TransactionRequestType;
        $transaction->setRefTransId($original->getTransId());

        if ($original->getTransactionStatus() === 'capturedPendingSettlement') {
            if ($amount !== $total) {
                throw new \DomainException('Authorize.Net has not settled this payment yet, so only the full amount can be returned today. Try a partial refund tomorrow.');
            }

            $transaction->setTransactionType('voidTransaction');

            return $transaction;
        }

        if ($original->getTransactionStatus() !== 'settledSuccessfully') {
            throw new \DomainException('Authorize.Net can\'t refund this payment (status: '.$original->getTransactionStatus().').');
        }

        // Authorize.Net matches a refund to its payment by the masked numbers it reported.
        $payment = new AnetAPI\PaymentType;

        if ($card = $original->getPayment()?->getCreditCard()) {
            $creditCard = new AnetAPI\CreditCardType;
            $creditCard->setCardNumber(substr((string) $card->getCardNumber(), -4));
            $creditCard->setExpirationDate('XXXX');
            $payment->setCreditCard($creditCard);
        } elseif ($account = $original->getPayment()?->getBankAccount()) {
            $bank = new AnetAPI\BankAccountType;
            $bank->setAccountType($account->getAccountType());
            $bank->setRoutingNumber($account->getRoutingNumber());
            $bank->setAccountNumber($account->getAccountNumber());
            $bank->setNameOnAccount($account->getNameOnAccount());
            $payment->setBankAccount($bank);
        } else {
            throw new \DomainException('Authorize.Net did not report which card or bank account paid.');
        }

        $transaction->setTransactionType('refundTransaction');
        $transaction->setAmount($amount);
        $transaction->setPayment($payment);

        return $transaction;
    }

    /** @return array{success: bool, refund_id?: string, status?: string, error?: string, unknown?: bool} */
    public static function refundResult(?AnetAPI\CreateTransactionResponse $response): array
    {
        $result = $response?->getTransactionResponse();
        $code = (string) $result?->getResponseCode();

        if ($code === '1' && $response->getMessages()->getResultCode() === 'Ok') {
            return ['success' => true, 'refund_id' => (string) $result->getTransId(), 'status' => 'completed'];
        }

        $message = (($response?->getMessages()?->getMessage() ?? [])[0] ?? null);

        return [
            'success' => false,
            'error' => (($result?->getErrors() ?? [])[0] ?? null)?->getErrorText() ?? $message?->getText() ?? 'Authorize.Net did not answer.',
            // No answer, held for review (4), or an internal error with no transaction result.
            'unknown' => ! $response || $code === '4' || ($code === '' && $message?->getCode() === 'E00001'),
        ];
    }

    protected function sendTransaction(AnetAPI\CreateTransactionRequest $request): ?AnetAPI\CreateTransactionResponse
    {
        return (new AnetController\CreateTransactionController($request))->executeWithApiResponse(
            $this->environment === 'production'
                ? ANetEnvironment::PRODUCTION
                : ANetEnvironment::SANDBOX
        );
    }

    public function getPaymentDetails(string $transactionId): array
    {
        try {
            $request = new AnetAPI\GetTransactionDetailsRequest;
            $request->setMerchantAuthentication($this->getMerchantAuthentication());
            $request->setTransId($transactionId);

            $controller = new AnetController\GetTransactionDetailsController($request);
            $response = $controller->executeWithApiResponse(
                $this->environment === 'production'
                    ? ANetEnvironment::PRODUCTION
                    : ANetEnvironment::SANDBOX
            );

            if ($response != null && $response->getMessages()->getResultCode() == 'Ok') {
                return [
                    'success' => true,
                    'details' => $response->getTransaction(),
                ];
            }

            return [
                'success' => false,
                'error' => 'Transaction not found',
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    protected function getMerchantAuthentication(): AnetAPI\MerchantAuthenticationType
    {
        $merchantAuthentication = new AnetAPI\MerchantAuthenticationType;
        $merchantAuthentication->setName($this->apiLoginId);
        $merchantAuthentication->setTransactionKey($this->transactionKey);

        return $merchantAuthentication;
    }
}
