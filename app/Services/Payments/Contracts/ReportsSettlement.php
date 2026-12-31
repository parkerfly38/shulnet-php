<?php

namespace App\Services\Payments\Contracts;

/**
 * A processor that can say whether a bank payment has cleared.
 */
interface ReportsSettlement
{
    public const PENDING = 'pending';

    public const SETTLED = 'settled';

    /** Rejected before it settled. */
    public const FAILED = 'failed';

    /** Settled, then sent back by the bank (an ACH return). */
    public const RETURNED = 'returned';

    /**
     * @return array{status: string, reason: ?string}
     */
    public function settlementStatus(string $transactionId): array;
}
