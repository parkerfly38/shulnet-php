<?php

namespace App\Services\PersonalDates;

use App\Models\PersonalEvent;
use App\Models\Yahrzeit;
use App\Services\Events\ICalendar;
use App\Services\HebrewCalendarService;
use App\Services\JewishCalendar\HebrewDay;
use Carbon\CarbonImmutable;

/** Works out the civil dates a yearly date falls on. The original day itself is never one of them. */
class Occurrences
{
    public function __construct(private readonly HebrewCalendarService $hebrew) {}

    /** The synagogue's date, whatever time zone the server is in. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(ICalendar::timezone())->toDateString());
    }

    /** @return list<CarbonImmutable> both ends included */
    public function ofEvent(PersonalEvent $event, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$first, $last] = [$from->toDateString(), $to->toDateString()];
        $hebrew = $event->calendar === 'hebrew';
        $years = $hebrew
            ? range(HebrewDay::fromDate($first)->year, HebrewDay::fromDate($last)->year)
            : range($from->year, $to->year);

        $dates = [];
        foreach ($years as $year) {
            if ($event->year && $year <= $event->year) {
                continue;
            }
            $date = $hebrew ? $this->hebrewDate($event, $year) : $this->civilDate($event, $year);
            if ($date >= $first && $date <= $last) {
                $dates[] = CarbonImmutable::parse($date);
            }
        }

        return $dates;
    }

    /** @return list<CarbonImmutable> both ends included */
    public function ofYahrzeit(Yahrzeit $yahrzeit, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$day, $month] = [$yahrzeit->hebrew_day_of_death, $yahrzeit->hebrew_month_of_death];

        if ((! $day || ! $month) && $yahrzeit->date_of_death) {
            ['day' => $day, 'month' => $month] = $this->hebrew->gregorianToHebrew($yahrzeit->date_of_death->toDateString());
        }
        if (! $day || ! $month) {
            return [];
        }

        $dates = [];
        [$next, $last] = [$from->toDateString(), $to->toDateString()];

        while (($date = $this->hebrew->getNextYahrzeitDate((int) $day, $month, $next)) && $date >= $next && $date <= $last) {
            if (! $this->isDayOfDeath($yahrzeit, $date)) {
                $dates[] = CarbonImmutable::parse($date);
            }
            $next = CarbonImmutable::parse($date)->addDay()->toDateString();
        }

        return $dates;
    }

    public function next(PersonalEvent|Yahrzeit $date): ?CarbonImmutable
    {
        $today = self::today();
        // Two years, since the first yahrzeit after a recent death can be more than a year away.
        $to = $today->addYears(2);

        return ($date instanceof Yahrzeit ? $this->ofYahrzeit($date, $today, $to) : $this->ofEvent($date, $today, $to))[0] ?? null;
    }

    private function isDayOfDeath(Yahrzeit $yahrzeit, string $date): bool
    {
        return ($yahrzeit->date_of_death && $date <= $yahrzeit->date_of_death->toDateString())
            || ($yahrzeit->hebrew_year_of_death && HebrewDay::fromDate($date)->year <= $yahrzeit->hebrew_year_of_death);
    }

    /**
     * Adar and Adar II fall in Adar II in a leap year. Adar I falls in Adar in a regular year. A 30th the year
     * doesn't have falls on the 1st of the next month, which is where the calendar functions put it.
     */
    private function hebrewDate(PersonalEvent $event, int $year): string
    {
        return HebrewDay::fromJd(HebrewDay::jdOf($year, PersonalDateRules::monthNumber($event->month), $event->day))->date();
    }

    /** February 29 falls on February 28 when there is no 29th. */
    private function civilDate(PersonalEvent $event, int $year): string
    {
        $month = CarbonImmutable::create($year, (int) $event->month, 1);

        return $month->setDay(min($event->day, $month->daysInMonth))->toDateString();
    }
}
