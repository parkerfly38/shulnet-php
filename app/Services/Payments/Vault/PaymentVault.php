<?php

namespace App\Services\Payments\Vault;

use App\Models\SavedPaymentMethod;

/**
 * A processor that keeps members' cards and bank accounts and charges them by token. How a method gets into
 * the vault differs per processor (see StripeVault and AuthorizeNetVault); charging and removing do not.
 */
interface PaymentVault
{
    /**
     * Charge a saved method while the member is not present.
     *
     * Exceptions other than the two below mean the outcome is unknown: the money may have been taken, so the
     * caller must not charge again until someone has checked.
     *
     * @param  string  $idempotencyKey  the same key never charges twice, where the processor supports it
     * @param  array<string, string|int>  $metadata
     * @return array{transaction_id: string, settled: bool, details: array<string, mixed>} settled is false for a bank debit still clearing
     *
     * @throws PaymentDeclinedException|GatewayUnavailableException
     */
    public function charge(SavedPaymentMethod $method, float $amount, string $description, string $idempotencyKey, array $metadata = []): array;

    /** Remove the method from the processor. Removing one that is already gone succeeds. */
    public function forget(SavedPaymentMethod $method): void;
}
