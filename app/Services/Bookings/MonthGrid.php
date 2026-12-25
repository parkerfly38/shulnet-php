<?php

namespace App\Services\Bookings;

use Carbon\CarbonImmutable;

/** The six weeks a month calendar shows, starting on a Sunday. The page draws the same days. */
class MonthGrid
{
    private function __construct(
        /** YYYY-MM */
        public readonly string $month,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /** The month asked for, or this month when that is missing or makes no sense. */
    public static function fromInput(mixed $month): self
    {
        $first = is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month)
            ? CarbonImmutable::parse($month.'-01')
            : Availability::now()->startOfMonth();
        $from = $first->startOfWeek(CarbonImmutable::SUNDAY);

        return new self($first->format('Y-m'), $from, $from->addDays(42));
    }
}
