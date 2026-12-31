<?php

namespace App\Services\Autopay;

use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * When a failed autopay charge is tried again: the autopay_retry_days setting lists the days to wait before
 * each retry ("3,7" is a retry after 3 days, another 7 days after that, then give up). Blank means no retries.
 */
class RetryPolicy
{
    /** Bank network (Nacha) rules allow a returned debit to be sent again at most twice. */
    private const MAX_BANK_RETRIES = 2;

    /** Up to five waits of 1 to 60 days, or blank. */
    public const FORMAT = '/^\s*(([1-9]|[1-5]\d|60)(\s*,\s*([1-9]|[1-5]\d|60)){0,4})?\s*$/';

    /** @return list<int> */
    public static function days(): array
    {
        $value = (string) Setting::get('autopay_retry_days', '3,7');

        return preg_match(self::FORMAT, $value) ? array_map('intval', array_filter(array_map('trim', explode(',', $value)))) : [3, 7];
    }

    /** The day to try again after this many failed attempts, or null to give up. */
    public function nextAttempt(int $attempts, bool $isBank, CarbonInterface $today): ?CarbonInterface
    {
        $days = $isBank ? array_slice(self::days(), 0, self::MAX_BANK_RETRIES) : self::days();

        return isset($days[$attempts - 1]) ? $today->copy()->addDays($days[$attempts - 1]) : null;
    }
}
