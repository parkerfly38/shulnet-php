<?php

namespace App\Services\Payments\Vault;

use App\Models\Member;
use App\Models\SavedPaymentMethod;
use net\authorize\api\constants\ANetEnvironment;
use net\authorize\api\contract\v1 as AnetAPI;
use net\authorize\api\controller as AnetController;

/**
 * Saved methods as Authorize.Net customer payment profiles (Customer Information Manager). The number passes
 * through this server once, on its way to Authorize.Net, and only its last four digits are kept.
 */
class AuthorizeNetVault implements PaymentVault
{
    private const INTERNAL_ERROR = 'E00001';

    private const DUPLICATE_RECORD = 'E00039';

    private const RECORD_NOT_FOUND = 'E00040';

    /** Bad credentials, inactive or locked account, or the service being down or too busy. Nothing was charged. */
    private const UNAVAILABLE = ['E00005', 'E00006', 'E00007', 'E00008', 'E00009', 'E00010', 'E00011', 'E00053', 'E00104'];

    /**
     * @param  array{card_number: string, expiration_date: string, cvv: string}  $card  expiration as MMYY
     * @return array<string, mixed> SavedPaymentMethod attributes
     *
     * @throws PaymentDeclinedException
     */
    public function saveCard(Member $member, array $card, ?string $customerId): array
    {
        $number = preg_replace('/\D/', '', $card['card_number']);
        $month = (int) substr($card['expiration_date'], 0, 2);
        $year = 2000 + (int) substr($card['expiration_date'], -2);

        $creditCard = new AnetAPI\CreditCardType;
        $creditCard->setCardNumber($number);
        $creditCard->setExpirationDate(sprintf('%04d-%02d', $year, $month));
        $creditCard->setCardCode($card['cvv']);

        $payment = new AnetAPI\PaymentType;
        $payment->setCreditCard($creditCard);

        return $this->save($member, $payment, $customerId) + [
            'type' => SavedPaymentMethod::TYPE_CARD,
            'label' => self::brand($number),
            'last4' => substr($number, -4),
            'exp_month' => $month,
            'exp_year' => $year,
        ];
    }

    /**
     * @param  array{account_name: string, routing_number: string, account_number: string, account_type: string}  $account
     * @return array<string, mixed> SavedPaymentMethod attributes
     *
     * @throws PaymentDeclinedException
     */
    public function saveBank(Member $member, array $account, ?string $customerId): array
    {
        $bank = new AnetAPI\BankAccountType;
        $bank->setAccountType($account['account_type']);
        $bank->setRoutingNumber($account['routing_number']);
        $bank->setAccountNumber($account['account_number']);
        $bank->setNameOnAccount(mb_substr($account['account_name'], 0, 22));
        $bank->setEcheckType('WEB');

        $payment = new AnetAPI\PaymentType;
        $payment->setBankAccount($bank);

        return $this->save($member, $payment, $customerId) + [
            'type' => SavedPaymentMethod::TYPE_BANK,
            'label' => $account['account_type'] === 'savings' ? 'Savings account' : 'Checking account',
            'last4' => substr($account['account_number'], -4),
        ];
    }

    public function charge(SavedPaymentMethod $method, float $amount, string $description, string $idempotencyKey, array $metadata = []): array
    {
        $paymentProfile = new AnetAPI\PaymentProfileType;
        $paymentProfile->setPaymentProfileId($method->gateway_method_id);

        $profile = new AnetAPI\CustomerProfilePaymentType;
        $profile->setCustomerProfileId($method->gateway_customer_id);
        $profile->setPaymentProfile($paymentProfile);

        $order = new AnetAPI\OrderType;
        $order->setDescription(mb_substr($description, 0, 255));

        $transaction = new AnetAPI\TransactionRequestType;
        $transaction->setTransactionType('authCaptureTransaction');
        $transaction->setAmount(round($amount, 2));
        $transaction->setProfile($profile);
        $transaction->setOrder($order);

        $request = new AnetAPI\CreateTransactionRequest;
        $request->setRefId(substr(md5($idempotencyKey), 0, 20));
        $request->setTransactionRequest($transaction);

        $response = $this->send($request, AnetController\CreateTransactionController::class);

        return self::chargeResult($response, $method->isBank());
    }

    /**
     * Sort an answer into paid, declined, unavailable or unknown; see PaymentVault::charge().
     *
     * @return array{transaction_id: string, settled: bool, details: array<string, mixed>}
     */
    public static function chargeResult(?AnetAPI\CreateTransactionResponse $response, bool $isBank): array
    {
        $result = $response?->getTransactionResponse();
        $code = (string) $result?->getResponseCode();
        $message = (($result?->getErrors() ?? [])[0] ?? null)?->getErrorText() ?? self::messageText($response) ?? 'The payment was declined.';

        if ($code === '1' && $response->getMessages()->getResultCode() === 'Ok') {
            return [
                'transaction_id' => (string) $result->getTransId(),
                // payments:reconcile-bank settles bank debits.
                'settled' => ! $isBank,
                'details' => ['processor' => 'authorize_net'],
            ];
        }

        // 4 is held for fraud review: the office may still approve it, so charging again could bill twice.
        if (! $response || $code === '4') {
            throw new \RuntimeException($code === '4'
                ? "Authorize.Net is holding transaction {$result->getTransId()} for review."
                : 'Authorize.Net did not answer.');
        }

        if (in_array(self::messageCode($response), self::UNAVAILABLE, true)) {
            throw new GatewayUnavailableException($message);
        }

        // "An error occurred during processing" with no transaction result says nothing about the money.
        if (self::messageCode($response) === self::INTERNAL_ERROR && $code === '') {
            throw new \RuntimeException('Authorize.Net reported an internal error.');
        }

        throw new PaymentDeclinedException($message);
    }

    public function forget(SavedPaymentMethod $method): void
    {
        $request = new AnetAPI\DeleteCustomerPaymentProfileRequest;
        $request->setCustomerProfileId($method->gateway_customer_id);
        $request->setCustomerPaymentProfileId($method->gateway_method_id);

        $response = $this->send($request, AnetController\DeleteCustomerPaymentProfileController::class);

        if ($response?->getMessages()->getResultCode() !== 'Ok' && self::messageCode($response) !== self::RECORD_NOT_FOUND) {
            throw new \RuntimeException('Authorize.Net could not remove the payment method: '.(self::messageText($response) ?? 'no answer'));
        }
    }

    /**
     * Add a payment profile to the member's customer profile, creating the customer profile first if needed.
     *
     * @return array{processor: string, gateway_customer_id: string, gateway_method_id: string}
     */
    private function save(Member $member, AnetAPI\PaymentType $payment, ?string $customerId): array
    {
        try {
            $customerId ??= $this->createCustomer($member);

            $billTo = new AnetAPI\CustomerAddressType;
            $billTo->setFirstName(mb_substr((string) $member->first_name, 0, 50));
            $billTo->setLastName(mb_substr((string) $member->last_name, 0, 50));
            $billTo->setAddress(mb_substr((string) $member->address_line_1, 0, 60) ?: null);
            $billTo->setZip(mb_substr((string) $member->zip, 0, 20) ?: null);

            $profile = new AnetAPI\CustomerPaymentProfileType;
            $profile->setCustomerType('individual');
            $profile->setBillTo($billTo);
            $profile->setPayment($payment);

            $request = new AnetAPI\CreateCustomerPaymentProfileRequest;
            $request->setCustomerProfileId($customerId);
            $request->setPaymentProfile($profile);
            // liveMode has the card's bank confirm it with a zero-dollar authorization.
            $request->setValidationMode($payment->getCreditCard() && $this->isProduction() ? 'liveMode' : 'testMode');

            $response = $this->send($request, AnetController\CreateCustomerPaymentProfileController::class);
        } catch (PaymentDeclinedException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new PaymentDeclinedException('The payment method could not be saved. Please try again later.');
        }

        // Saving a method the profile already holds returns the existing one's ID.
        $duplicate = self::messageCode($response) === self::DUPLICATE_RECORD;
        $methodId = $response?->getCustomerPaymentProfileId();

        if (! $methodId || ($response->getMessages()->getResultCode() !== 'Ok' && ! $duplicate)) {
            throw new PaymentDeclinedException(self::messageText($response) ?? 'The payment method could not be saved.');
        }

        return [
            'processor' => 'authorize_net',
            'gateway_customer_id' => $customerId,
            'gateway_method_id' => (string) $methodId,
        ];
    }

    private function createCustomer(Member $member): string
    {
        $profile = new AnetAPI\CustomerProfileType;
        $profile->setMerchantCustomerId('member-'.$member->id);
        $profile->setEmail($member->email ?: null);

        $request = new AnetAPI\CreateCustomerProfileRequest;
        $request->setProfile($profile);

        $response = $this->send($request, AnetController\CreateCustomerProfileController::class);

        if ($response?->getMessages()->getResultCode() === 'Ok') {
            return (string) $response->getCustomerProfileId();
        }

        // "A duplicate record with ID 123456 already exists."
        if (self::messageCode($response) === self::DUPLICATE_RECORD && preg_match('/ID (\d+)/', (string) self::messageText($response), $m)) {
            return $m[1];
        }

        throw new PaymentDeclinedException(self::messageText($response) ?? 'The payment method could not be saved.');
    }

    /** @param  class-string  $controller */
    private function send(AnetAPI\ANetApiRequestType $request, string $controller): mixed
    {
        $merchant = new AnetAPI\MerchantAuthenticationType;
        $merchant->setName((string) config('services.authorize_net.api_login_id'));
        $merchant->setTransactionKey((string) config('services.authorize_net.transaction_key'));
        $request->setMerchantAuthentication($merchant);

        return (new $controller($request))->executeWithApiResponse($this->isProduction() ? ANetEnvironment::PRODUCTION : ANetEnvironment::SANDBOX);
    }

    private function isProduction(): bool
    {
        return config('services.authorize_net.environment') === 'production';
    }

    private static function messageCode(mixed $response): ?string
    {
        return (($response?->getMessages()?->getMessage() ?? [])[0] ?? null)?->getCode();
    }

    private static function messageText(mixed $response): ?string
    {
        return (($response?->getMessages()?->getMessage() ?? [])[0] ?? null)?->getText();
    }

    private static function brand(string $number): string
    {
        return match (true) {
            str_starts_with($number, '4') => 'Visa',
            (bool) preg_match('/^(5[1-5]|2[2-7])/', $number) => 'Mastercard',
            (bool) preg_match('/^3[47]/', $number) => 'American Express',
            (bool) preg_match('/^6(011|4[4-9]|5)/', $number) => 'Discover',
            default => 'Card',
        };
    }
}
