<?php

namespace App\Services\JewishCalendar;

use DateTimeZone;

/** Where zmanim are calculated for, at sea level. Longitude is negative west of Greenwich. */
final readonly class Location
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public DateTimeZone $timezone,
        /** Minutes before sunset */
        public int $candleLighting = 18,
        /** Minutes after sunset */
        public int $havdalah = 42,
    ) {}
}
