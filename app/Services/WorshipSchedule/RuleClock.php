<?php

namespace App\Services\WorshipSchedule;

use App\Services\JewishCalendar\HebrewDay;
use App\Services\JewishCalendar\JewishCalendar;
use App\Services\JewishCalendar\Location;
use App\Services\JewishCalendar\Zmanim;
use Carbon\CarbonImmutable;

/** Works out the time a rule gives on one date. Offsets count from the zmanim as members see them, to the minute. */
final class RuleClock
{
    /** @var array<string, array<string, ?string>> zmanim by date, since every service asks for the same ones */
    private array $zmanim = [];

    public function __construct(
        private readonly JewishCalendar $calendar,
        private readonly ?Location $location,
        private readonly bool $israel,
    ) {}

    /** Wall-clock time at the synagogue. Null when there is no location, or the sun doesn't get there that day. */
    public function time(ServiceRule $rule, HebrewDay $day): ?CarbonImmutable
    {
        if ($rule->anchor === ServiceRule::FIXED) {
            return CarbonImmutable::parse("{$day->date()} {$rule->time}");
        }

        $zman = ($this->zmanim[$day->date()] ??= $this->zmanim($day))[$rule->anchor] ?? null;

        // Dropping the UTC offset keeps the clock time, so rounding works on what members read.
        return $zman ? $this->round(CarbonImmutable::parse(substr($zman, 0, 19))->addMinutes($rule->offset), $rule) : null;
    }

    private function zmanim(HebrewDay $day): array
    {
        if (! $this->location) {
            return [];
        }
        $zmanim = new Zmanim($day->date(), $this->location);

        return array_column($zmanim->toArray(), 'time', 'key') + [
            ServiceRule::CANDLES => $this->calendar->candleLighting($day, $this->location, $this->israel),
            // Also when one holy day runs into the next: evening services still wait for this time.
            ServiceRule::HAVDALAH => $zmanim->havdalah(),
        ];
    }

    private function round(CarbonImmutable $time, ServiceRule $rule): CarbonImmutable
    {
        $midnight = $time->startOfDay();
        $steps = ($time->hour * 60 + $time->minute) / $rule->roundTo;

        return $midnight->addMinutes($rule->roundTo * (int) match ($rule->rounding) {
            'down' => floor($steps),
            'up' => ceil($steps),
            default => round($steps),
        });
    }
}
