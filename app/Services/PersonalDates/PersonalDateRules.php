<?php

namespace App\Services\PersonalDates;

use App\Services\JewishCalendar\HebrewDay;
use Illuminate\Validation\Rule;

/** What a member may enter as a date: a day and month on either calendar, with or without the year. */
class PersonalDateRules
{
    /** In order, with their HebrewDay numbers. "Adar" is the only Adar of a regular year. */
    private const HEBREW_MONTHS = [
        'Tishrei' => 1, 'Cheshvan' => 2, 'Kislev' => 3, 'Tevet' => 4, 'Shevat' => 5, 'Adar' => 7, 'Adar I' => 6, 'Adar II' => 7,
        'Nisan' => 8, 'Iyar' => 9, 'Sivan' => 10, 'Tammuz' => 11, 'Av' => 12, 'Elul' => 13,
    ];

    /** Months that never have a 30th. */
    private const SHORT_MONTHS = ['Tevet', 'Adar', 'Adar II', 'Iyar', 'Tammuz', 'Elul'];

    /** @return list<string> */
    public static function hebrewMonths(): array
    {
        return array_keys(self::HEBREW_MONTHS);
    }

    public static function monthNumber(string $hebrewMonth): int
    {
        return self::HEBREW_MONTHS[$hebrewMonth];
    }

    /** @return array<string, mixed> */
    public static function rules(?string $calendar, bool $yahrzeit): array
    {
        $hebrew = $calendar === 'hebrew';

        return [
            'calendar' => 'required|in:hebrew,gregorian',
            'day' => 'required|integer|min:1|max:'.($hebrew ? 30 : 31),
            'month' => ['required', Rule::in($hebrew ? self::hebrewMonths() : array_map('strval', range(1, 12)))],
            // A yahrzeit goes by its Hebrew date, which can't be worked out from a civil date without the year.
            'year' => [$yahrzeit && ! $hebrew ? 'required' : 'nullable', 'integer', $hebrew ? 'between:5500,6500' : 'between:1740,2740'],
        ];
    }

    /** What is wrong with a date that passed rules(), as [field, message], or null. */
    public static function problem(string $calendar, int $day, string $month, ?int $year): ?array
    {
        return $calendar === 'hebrew' ? self::hebrewProblem($day, $month, $year) : self::civilProblem($day, (int) $month, $year);
    }

    private static function civilProblem(int $day, int $month, ?int $year): ?array
    {
        // 2000 had a February 29
        if (! checkdate($month, $day, $year ?? 2000)) {
            return ['day', __('That month does not have that many days.')];
        }

        return $year && sprintf('%04d-%02d-%02d', $year, $month, $day) > Occurrences::today()->toDateString()
            ? ['year', __('This date is in the future.')]
            : null;
    }

    private static function hebrewProblem(int $day, string $month, ?int $year): ?array
    {
        if ($day === 30 && in_array($month, self::SHORT_MONTHS, true)) {
            return ['day', __('That month does not have that many days.')];
        }
        if (! $year) {
            return null;
        }

        $leap = HebrewDay::isLeapYear($year);
        if ($leap && $month === 'Adar') {
            return ['month', __(':year was a leap year. Choose Adar I or Adar II.', ['year' => $year])];
        }
        if (! $leap && in_array($month, ['Adar I', 'Adar II'], true)) {
            return ['month', __(':year was not a leap year. Choose Adar.', ['year' => $year])];
        }

        $date = HebrewDay::fromJd(HebrewDay::jdOf($year, self::monthNumber($month), $day));
        if ($date->day !== $day) {
            return ['day', __('That month does not have that many days.')];
        }

        // Tonight already belongs to tomorrow's Hebrew date.
        return $date->date() > Occurrences::today()->addDay()->toDateString() ? ['year', __('This date is in the future.')] : null;
    }
}
