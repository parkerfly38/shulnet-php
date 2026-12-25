<?php

namespace App\Services\Events;

use Carbon\CarbonImmutable;

/** One day in a feed that is not an Event row, such as a birthday. */
final readonly class AllDayEntry
{
    public function __construct(
        /** The same for this entry every time the feed is read, and never shared with another. */
        public string $uid,
        public CarbonImmutable $date,
        public string $title,
        public CarbonImmutable $modified,
        public ?string $description = null,
    ) {}
}
