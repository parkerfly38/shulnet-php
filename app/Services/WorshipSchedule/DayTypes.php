<?php

namespace App\Services\WorshipSchedule;

use App\Services\JewishCalendar\HebrewDay;
use App\Services\JewishCalendar\Holidays;

/** What kinds of day a date is, for matching service rules. Needs no settings or database. */
final class DayTypes
{
    public const YOM_TOV = 'yom_tov';

    public const SHABBAT = 'shabbat';

    public const EREV = 'erev';

    public const FAST = 'fast';

    public const ROSH_CHODESH = 'rosh_chodesh';

    public const CHOL_HAMOED = 'chol_hamoed';

    public const MINOR_HOLIDAY = 'minor_holiday';

    public const WEEKDAY = 'weekday';

    /** Most particular first: when a service has rules for several of a day's types, the first one here wins. */
    public const ALL = [
        self::YOM_TOV, self::SHABBAT, self::EREV, self::FAST, self::ROSH_CHODESH, self::CHOL_HAMOED, self::MINOR_HOLIDAY, self::WEEKDAY,
    ];

    public function __construct(private readonly Holidays $holidays) {}

    /**
     * Shabbat and Yom Tov are never also a weekday, Rosh Chodesh and so on, so a weekday service with a Rosh Chodesh
     * time doesn't turn up on a Shabbat Rosh Chodesh. A Yom Tov on Shabbat is both.
     *
     * @return list<string> in the order of ALL
     */
    public function of(HebrewDay $day, bool $israel): array
    {
        $yomTov = $this->holidays->isYomTov($day, $israel);

        if ($yomTov || $day->isShabbat()) {
            return array_values(array_filter([$yomTov ? self::YOM_TOV : null, $day->isShabbat() ? self::SHABBAT : null]));
        }

        $tomorrow = $day->addDays(1);
        $types = [self::WEEKDAY];

        if ($tomorrow->isShabbat() || $this->holidays->isYomTov($tomorrow, $israel)) {
            $types[] = self::EREV;
        }

        foreach ($this->holidays->on($day, $israel) as $holiday) {
            $types[] = match (true) {
                $holiday['category'] === 'rosh_chodesh' => self::ROSH_CHODESH,
                // Only firstborns fast before Pesach, and the day before Tish'a B'Av (no series) isn't a fast.
                $holiday['category'] === 'fast' && $holiday['series'] !== null && $holiday['name'] !== "Ta'anit Bechorot" => self::FAST,
                in_array($holiday['series'], ['sukkot', 'pesach'], true) => self::CHOL_HAMOED,
                // The calendar names each day of Chanukah for that evening's candles, so "1 Candle" is the day before it.
                $holiday['series'] === 'purim', $holiday['series'] === 'chanukah' && $holiday['name'] !== 'Chanukah: 1 Candle' => self::MINOR_HOLIDAY,
                default => self::WEEKDAY,
            };
        }

        return array_values(array_intersect(self::ALL, $types));
    }
}
