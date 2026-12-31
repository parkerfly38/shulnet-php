<?php

namespace App\Services\Payments;

use App\Services\Payments\Contracts\ReportsSettlement;
use net\authorize\api\constants\ANetEnvironment;
use net\authorize\api\contract\v1 as AnetAPI;
use net\authorize\api\controller as AnetController;

/**
 * Authorize.Net eCheck.Net (WEB debits). Authorize.Net sends no settlement webhook for eChecks, so
 * `payments:reconcile-bank` asks for each pending transaction's status, and keeps checking settled ones
 * for a while because a bank can return a debit days after it settled.
 */
class AuthorizeNetEcheck implements ReportsSettlement
{
    public const ACCOUNT_TYPES = ['checking', 'savings', 'businessChecking'];

    private const PENDING_STATUSES = [
        'authorizedPendingCapture', 'capturedPendingSettlement', 'pendingSettlement', 'pendingFinalSettlement',
        'FDSPendingReview', 'FDSAuthorizedPendingReview', 'underReview',
    ];

    /**
     * Debit a bank account. Account details go straight to Authorize.Net and are never stored.
     *
     * @param  array{name: string, routing_number: string, account_number: string, account_type: string}  $account
     * @return array{transaction_id: string, settled: bool, details: array<string, mixed>}
     *
     * @throws BankPaymentException
     */
    public function charge(float $amount, array $account, string $description): array
    {
        $bank = new AnetAPI\BankAccountType;
        $bank->setAccountType($account['account_type']);
        $bank->setRoutingNumber($account['routing_number']);
        $bank->setAccountNumber($account['account_number']);
        $bank->setNameOnAccount(mb_substr($account['name'], 0, 22));
        $bank->setEcheckType('WEB');

        $payment = new AnetAPI\PaymentType;
        $payment->setBankAccount($bank);

        $order = new AnetAPI\OrderType;
        $order->setDescription(mb_substr($description, 0, 255));

        $transaction = new AnetAPI\TransactionRequestType;
        $transaction->setTransactionType('authCaptureTransaction');
        $transaction->setAmount(round($amount, 2));
        $transaction->setPayment($payment);
        $transaction->setOrder($order);

        $request = new AnetAPI\CreateTransactionRequest;
        $request->setMerchantAuthentication($this->merchant());
        $request->setRefId('ach'.time());
        $request->setTransactionRequest($transaction);

        try {
            $response = (new AnetController\CreateTransactionController($request))->executeWithApiResponse($this->endpoint());
        } catch (\Throwable $e) {
            report($e);
            throw new BankPaymentException('The bank payment could not be sent. Please try again later.');
        }

        $result = $response?->getTransactionResponse();

        if ($response?->getMessages()->getResultCode() !== 'Ok' || ! $result || $result->getResponseCode() !== '1') {
            $error = (($result?->getErrors() ?? [])[0] ?? null)?->getErrorText()
                ?? (($response?->getMessages()?->getMessage() ?? [])[0] ?? null)?->getText()
                ?? 'The bank payment was declined.';

            throw new BankPaymentException($error);
        }

        return [
            'transaction_id' => (string) $result->getTransId(),
            'settled' => false,
            'details' => [
                'processor' => 'authorize_net',
                'last4' => substr(preg_replace('/\D/', '', $account['account_number']), -4),
                'account_type' => $account['account_type'],
            ],
        ];
    }

    public function settlementStatus(string $transactionId): array
    {
        $request = new AnetAPI\GetTransactionDetailsRequest;
        $request->setMerchantAuthentication($this->merchant());
        $request->setTransId($transactionId);

        $response = (new AnetController\GetTransactionDetailsController($request))->executeWithApiResponse($this->endpoint());

        if ($response?->getMessages()->getResultCode() !== 'Ok') {
            throw new \RuntimeException('Authorize.Net could not look up transaction '.$transactionId.'.');
        }

        return self::statusFor((string) $response->getTransaction()->getTransactionStatus());
    }

    /** @return array{status: string, reason: ?string} */
    public static function statusFor(string $status): array
    {
        return match (true) {
            $status === 'settledSuccessfully' => ['status' => self::SETTLED, 'reason' => null],
            $status === 'returnedItem' => ['status' => self::RETURNED, 'reason' => 'The bank returned the debit.'],
            in_array($status, self::PENDING_STATUSES, true) => ['status' => self::PENDING, 'reason' => null],
            default => ['status' => self::FAILED, 'reason' => 'The eCheck was not completed ('.$status.').'],
        };
    }

    private function merchant(): AnetAPI\MerchantAuthenticationType
    {
        $merchant = new AnetAPI\MerchantAuthenticationType;
        $merchant->setName((string) config('services.authorize_net.api_login_id'));
        $merchant->setTransactionKey((string) config('services.authorize_net.transaction_key'));

        return $merchant;
    }

    private function endpoint(): string
    {
        return config('services.authorize_net.environment') === 'production' ? ANetEnvironment::PRODUCTION : ANetEnvironment::SANDBOX;
    }
}
