<?php

namespace App\Services\Events;

use App\Models\EventSeries;
use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Expands a repeat rule into occurrence start times. The supported rules are a subset of RFC 5545 RRULE:
 *
 *  - daily:   every N days
 *  - weekly:  every N weeks on one or more weekdays (by_day; defaults to the first event's weekday)
 *  - monthly: every N months on the same day of the month, or on the same weekday position
 *             ("2nd Tuesday", "last Friday")
 *
 * A rule must end, by date (until) or by number of occurrences (count). Both are capped at MAX_OCCURRENCES.
 */
class Recurrence
{
    public const MAX_OCCURRENCES = 366;

    private const DAY_INDEX = ['SU' => 0, 'MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6];

    /**
     * Occurrence start times, first one included, in order. Dates in $exdates (Y-m-d) are skipped
     * but still count toward `count`, as in RRULE + EXDATE.
     *
     * @param  array{frequency:string, interval?:int|null, by_day?:array|null, monthly_mode?:string|null, until?:string|null, count?:int|null}  $rule
     * @return list<Carbon>
     */
    public static function occurrences(Carbon $start, array $rule, array $exdates = []): array
    {
        $frequency = $rule['frequency'] ?? null;
        if (! in_array($frequency, EventSeries::FREQUENCIES, true)) {
            throw new InvalidArgumentException('Unknown repeat frequency.');
        }

        $interval = max(1, (int) ($rule['interval'] ?? 1));
        $count = isset($rule['count']) && $rule['count'] ? min((int) $rule['count'], self::MAX_OCCURRENCES) : null;
        $until = ! empty($rule['until']) ? Carbon::parse($rule['until'])->endOfDay() : null;

        if (! $count && ! $until) {
            throw new InvalidArgumentException('A repeating event needs an end date or a number of occurrences.');
        }

        $candidates = match ($frequency) {
            'daily' => self::daily($start, $interval),
            'weekly' => self::weekly($start, $interval, $rule['by_day'] ?? []),
            'monthly' => self::monthly($start, $interval, $rule['monthly_mode'] ?? 'day_of_month'),
        };

        $skip = array_flip($exdates);
        $result = [];
        $produced = 0;

        foreach ($candidates as $candidate) {
            if ($until && $candidate->gt($until)) {
                break;
            }
            if ($count && $produced >= $count) {
                break;
            }
            if ($produced >= self::MAX_OCCURRENCES) {
                break;
            }

            $produced++;

            if (! isset($skip[$candidate->toDateString()])) {
                $result[] = $candidate;
            }
        }

        return $result;
    }

    /** The RRULE value for a rule, e.g. "FREQ=WEEKLY;INTERVAL=2;BYDAY=MO,WE;COUNT=10". */
    public static function toRRule(Carbon $start, array $rule): string
    {
        $parts = ['FREQ='.strtoupper($rule['frequency'])];

        if (($rule['interval'] ?? 1) > 1) {
            $parts[] = 'INTERVAL='.(int) $rule['interval'];
        }

        if ($rule['frequency'] === 'weekly') {
            $parts[] = 'BYDAY='.implode(',', self::weekdays($start, $rule['by_day'] ?? []));
        } elseif ($rule['frequency'] === 'monthly') {
            if (($rule['monthly_mode'] ?? 'day_of_month') === 'weekday') {
                [$position, $code] = self::weekdayPosition($start);
                $parts[] = 'BYDAY='.$position.$code;
            } else {
                $parts[] = 'BYMONTHDAY='.$start->day;
            }
        }

        if (! empty($rule['count'])) {
            $parts[] = 'COUNT='.(int) $rule['count'];
        } elseif (! empty($rule['until'])) {
            $parts[] = 'UNTIL='.Carbon::parse($rule['until'])->format('Ymd');
        }

        return implode(';', $parts);
    }

    /** "2nd Tuesday" style description of the start's weekday position in its month: [position, code]. */
    public static function weekdayPosition(Carbon $date): array
    {
        $code = array_search($date->dayOfWeek, self::DAY_INDEX, true);
        $nth = intdiv($date->day - 1, 7) + 1;

        // A 5th weekday exists only in some months, so it repeats as "last".
        return [$nth >= 5 ? -1 : $nth, $code];
    }

    private static function daily(Carbon $start, int $interval): \Generator
    {
        $current = $start->copy();
        while (true) {
            yield $current->copy();
            $current->addDays($interval);
        }
    }

    private static function weekly(Carbon $start, int $interval, array $byDay): \Generator
    {
        $days = array_map(fn ($code) => self::DAY_INDEX[$code], self::weekdays($start, $byDay));
        sort($days);

        // Walk week by week from the Sunday of the start's week.
        $weekStart = $start->copy()->subDays($start->dayOfWeek);

        while (true) {
            foreach ($days as $day) {
                $candidate = $weekStart->copy()->addDays($day)->setTime($start->hour, $start->minute, $start->second);
                if ($candidate->gte($start)) {
                    yield $candidate;
                }
            }
            $weekStart->addWeeks($interval);
        }
    }

    private static function monthly(Carbon $start, int $interval, string $mode): \Generator
    {
        [$position, $code] = self::weekdayPosition($start);
        $dayIndex = self::DAY_INDEX[$code];

        for ($i = 0; ; $i += $interval) {
            $month = $start->copy()->startOfMonth()->addMonthsNoOverflow($i);

            if ($mode === 'weekday') {
                $candidate = $position === -1
                    ? self::lastWeekday($month, $dayIndex)
                    : self::nthWeekday($month, $dayIndex, $position);
            } else {
                // Months without that day (the 31st in April) are skipped, as RRULE does.
                if ($start->day > $month->daysInMonth) {
                    continue;
                }
                $candidate = $month->copy()->day($start->day);
            }

            if ($candidate) {
                yield $candidate->setTime($start->hour, $start->minute, $start->second);
            }
        }
    }

    private static function nthWeekday(Carbon $month, int $dayIndex, int $nth): ?Carbon
    {
        $first = $month->copy()->startOfMonth();
        $offset = ($dayIndex - $first->dayOfWeek + 7) % 7;
        $day = 1 + $offset + ($nth - 1) * 7;

        return $day <= $first->daysInMonth ? $first->day($day) : null;
    }

    private static function lastWeekday(Carbon $month, int $dayIndex): Carbon
    {
        $last = $month->copy()->endOfMonth()->startOfDay();
        $offset = ($last->dayOfWeek - $dayIndex + 7) % 7;

        return $last->subDays($offset);
    }

    /** Selected weekday codes in Monday-first order, or the start's own weekday. */
    private static function weekdays(Carbon $start, array $byDay): array
    {
        $byDay = array_values(array_intersect(EventSeries::WEEKDAYS, $byDay));

        return $byDay ?: [array_search($start->dayOfWeek, self::DAY_INDEX, true)];
    }
}
