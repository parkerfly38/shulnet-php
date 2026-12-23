<?php

namespace App\Services\JewishCalendar;

/**
 * Holidays, fasts, Rosh Chodesh and special Shabbatot.
 *
 * `series` ties together the days of one holiday; it is null for the day before a holiday.
 *
 * @phpstan-type Holiday array{name: string, hebrew: string, category: string, yom_tov: bool, series: ?string}
 */
final class Holidays
{
    private const MONTHS = [
        2 => ['Cheshvan', 'חשון'], 3 => ['Kislev', 'כסלו'], 4 => ['Tevet', 'טבת'], 5 => ['Shevat', 'שבט'], 6 => ['Adar I', 'אדר א׳'],
        7 => ['Adar', 'אדר'], 8 => ['Nisan', 'ניסן'], 9 => ['Iyar', 'אייר'], 10 => ['Sivan', 'סיון'], 11 => ['Tammuz', 'תמוז'],
        12 => ['Av', 'אב'], 13 => ['Elul', 'אלול'],
    ];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII'];

    private const LETTERS = [1 => 'א׳', 'ב׳', 'ג׳', 'ד׳', 'ה׳', 'ו׳', 'ז׳', 'ח׳'];

    public function __construct(private readonly Parsha $parsha = new Parsha) {}

    /** @return list<Holiday> */
    public function on(HebrewDay $day, bool $israel): array
    {
        return array_values(array_filter([
            $this->festival($day, $israel),
            $this->chanukah($day),
            $this->fast($day),
            $this->minor($day),
            $this->modern($day),
            $this->specialShabbat($day),
            $this->roshChodesh($day),
        ]));
    }

    /** Whether work is forbidden as on a festival: candles are lit before, and havdalah made after. */
    public function isYomTov(HebrewDay $day, bool $israel): bool
    {
        return $this->festival($day, $israel)['yom_tov'] ?? false;
    }

    private static function holiday(string $name, string $hebrew, string $category, ?string $series, bool $yomTov = false): array
    {
        return ['name' => $name, 'hebrew' => $hebrew, 'category' => $category, 'yom_tov' => $yomTov, 'series' => $series];
    }

    private function festival(HebrewDay $day, bool $israel): ?array
    {
        $major = fn (string $name, string $hebrew, string $series) => self::holiday($name, $hebrew, 'major', $series, true);
        $eve = fn (string $name, string $hebrew) => self::holiday("Erev $name", "ערב $hebrew", 'major', null);

        return match ([$day->month, $day->day]) {
            [13, 29] => $eve('Rosh Hashana', 'ראש השנה'),
            [1, 1] => $major('Rosh Hashana', 'ראש השנה', 'rosh_hashana'),
            [1, 2] => $major('Rosh Hashana II', 'ראש השנה ב׳', 'rosh_hashana'),
            [1, 9] => $eve('Yom Kippur', 'יום כיפור'),
            [1, 10] => $major('Yom Kippur', 'יום כיפור', 'yom_kippur'),
            [1, 14] => $eve('Sukkot', 'סוכות'),
            [1, 22] => $major('Shmini Atzeret', 'שמיני עצרת', 'shmini_atzeret'),
            [1, 23] => $israel ? null : $major('Simchat Torah', 'שמחת תורה', 'simchat_torah'),
            [8, 14] => $eve('Pesach', 'פסח'),
            [10, 5] => $eve('Shavuot', 'שבועות'),
            [10, 6] => $israel ? $major('Shavuot', 'שבועות', 'shavuot') : $major('Shavuot I', 'שבועות א׳', 'shavuot'),
            [10, 7] => $israel ? null : $major('Shavuot II', 'שבועות ב׳', 'shavuot'),
            default => match (true) {
                $day->month === 1 && $day->day >= 15 && $day->day <= 21 => $this->longFestival('Sukkot', 'סוכות', $day->day - 14, $israel),
                $day->month === 8 && $day->day >= 15 && $day->day <= ($israel ? 21 : 22) => $this->longFestival('Pesach', 'פסח', $day->day - 14, $israel),
                default => null,
            },
        };
    }

    /** Sukkot and Pesach: full holidays at the start (and at the end of Pesach) with Chol HaMoed between. */
    private function longFestival(string $name, string $hebrew, int $n, bool $israel): array
    {
        $yomTov = $n === 1 || ($n === 2 && ! $israel) || ($name === 'Pesach' && $n >= 7);
        [$note, $hebrewNote] = match (true) {
            $yomTov => ['', ''],
            $n === 7 => [' (Hoshana Raba)', ' (הושענא רבה)'],
            default => [' (Chol HaMoed)', ' (חוה״מ)'],
        };

        return self::holiday($name.' '.self::ROMAN[$n].$note, $hebrew.' '.self::LETTERS[$n].$hebrewNote, 'major', strtolower($name), $yomTov);
    }

    /** Named for the candles lit that evening, so it starts the day before 25 Kislev. */
    private function chanukah(HebrewDay $day): ?array
    {
        $n = $day->jd - HebrewDay::jdOf($day->year, 3, 25) + 2;

        return match (true) {
            $n < 1 || $n > 9 => null,
            $n === 1 => self::holiday('Chanukah: 1 Candle', 'חנוכה: נר א׳', 'major', 'chanukah'),
            $n === 9 => self::holiday('Chanukah: 8th Day', 'חנוכה: יום ח׳', 'major', 'chanukah'),
            default => self::holiday("Chanukah: $n Candles", 'חנוכה: '.self::LETTERS[$n].' נרות', 'major', 'chanukah'),
        };
    }

    /** A fast that would fall on Shabbat moves to Sunday, or back to Thursday when a holiday follows it. */
    private function fast(HebrewDay $day): ?array
    {
        $fast = fn (string $name, string $hebrew) => self::holiday($name, $hebrew, 'fast', $name);
        $is = fn (int $month, int $date, int $moveBy) => $day->jd === self::avoidShabbat(HebrewDay::jdOf($day->year, $month, $date), $moveBy);

        return match (true) {
            $is(1, 3, 1) => $fast('Tzom Gedaliah', 'צום גדליה'),
            $is(4, 10, 0) => $fast("Asara B'Tevet", 'עשרה בטבת'),
            $is(7, 13, -2) => $fast("Ta'anit Esther", 'תענית אסתר'),
            $is(8, 14, -2) => $fast("Ta'anit Bechorot", 'תענית בכורות'),
            $is(11, 17, 1) => $fast('Tzom Tammuz', 'צום י״ז בתמוז'),
            $is(12, 9, 1) => $fast("Tish'a B'Av", 'תשעה באב'),
            $day->jd + 1 === self::avoidShabbat(HebrewDay::jdOf($day->year, 12, 9), 1) => self::holiday("Erev Tish'a B'Av", 'ערב תשעה באב', 'fast', null),
            default => null,
        };
    }

    private function minor(HebrewDay $day): ?array
    {
        $minor = fn (string $name, string $hebrew) => self::holiday($name, $hebrew, 'minor', $name);

        return match ([$day->month, $day->day]) {
            [5, 15] => $minor('Tu BiShvat', 'ט״ו בשבט'),
            [6, 14] => $minor('Purim Katan', 'פורים קטן'),
            [7, 13] => self::holiday('Erev Purim', 'ערב פורים', 'major', null),
            [7, 14] => self::holiday('Purim', 'פורים', 'major', 'purim'),
            [7, 15] => $minor('Shushan Purim', 'שושן פורים'),
            [9, 14] => $minor('Pesach Sheni', 'פסח שני'),
            [9, 18] => $minor('Lag BaOmer', 'ל״ג בעומר'),
            [12, 15] => $minor("Tu B'Av", 'ט״ו באב'),
            default => $day->jd === self::selichot($day->year) ? $minor('Leil Selichot', 'סליחות') : null,
        };
    }

    /** Israel's national days, on the dates the Knesset moves them to so that they don't run into Shabbat. */
    private function modern(HebrewDay $day): ?array
    {
        $modern = fn (string $name, string $hebrew) => self::holiday($name, $hebrew, 'modern', $name);

        $shoah = HebrewDay::fromJd(HebrewDay::jdOf($day->year, 8, 27));
        $independence = HebrewDay::fromJd(HebrewDay::jdOf($day->year, 9, 5));
        $independenceJd = $independence->jd + match ($independence->weekday) {
            5 => -1, 6 => -2, 1 => 1, default => 0,
        };

        return match ($day->jd) {
            $shoah->jd + match ($shoah->weekday) {
                5 => -1, 0 => 1, default => 0,
            } => $modern('Yom HaShoah', 'יום השואה'),
            $independenceJd - 1 => $modern('Yom HaZikaron', 'יום הזכרון'),
            $independenceJd => $modern("Yom HaAtzma'ut", 'יום העצמאות'),
            HebrewDay::jdOf($day->year, 9, 28) => $modern('Yom Yerushalayim', 'יום ירושלים'),
            default => null,
        };
    }

    private function specialShabbat(HebrewDay $day): ?array
    {
        if (! $day->isShabbat()) {
            return null;
        }

        $shabbat = fn (string $name, string $hebrew) => self::holiday("Shabbat $name", "שבת $hebrew", 'shabbat', $name);
        $jd = fn (int $month, int $date) => HebrewDay::jdOf($day->year, $month, $date);
        // Whether this is the last Shabbat on or before a day
        $lastBy = fn (int $target) => $day->jd <= $target && $target - $day->jd < 7;

        return match (true) {
            $day->month === 1 && $day->day >= 3 && $day->day <= 9 => $shabbat('Shuva', 'שובה'),
            // The reading has the Song at the Sea
            $day->month === 5 && ($this->parsha->on($day, false)['name'] ?? null) === 'Beshalach' => $shabbat('Shirah', 'שירה'),
            $lastBy($jd(7, 1)) => $shabbat('Shekalim', 'שקלים'),
            $lastBy($jd(7, 13)) => $shabbat('Zachor', 'זכור'),
            $lastBy($jd(8, 1)) => $shabbat('HaChodesh', 'החדש'),
            $lastBy($jd(8, 1) - 7) => $shabbat('Parah', 'פרה'),
            $lastBy($jd(8, 14)) => $shabbat('HaGadol', 'הגדול'),
            $lastBy($jd(12, 9)) => $shabbat('Chazon', 'חזון'),
            $lastBy($jd(12, 16)) => $shabbat('Nachamu', 'נחמו'),
            default => null,
        };
    }

    /** The first day of a month, and the 30th of the month before it when there is one. */
    private function roshChodesh(HebrewDay $day): ?array
    {
        $first = $day->day === 30 ? $day->addDays(1) : $day;

        if ($first->day !== 1 || $first->month === 1) {
            return null;
        }

        [$name, $hebrew] = $first->month === 7 && HebrewDay::isLeapYear($first->year) ? ['Adar II', 'אדר ב׳'] : self::MONTHS[$first->month];

        return self::holiday("Rosh Chodesh $name", "ראש חודש $hebrew", 'rosh_chodesh', "Rosh Chodesh $name");
    }

    /** The Saturday night on which Ashkenazim start Selichot, at least four days before Rosh Hashana. */
    private static function selichot(int $year): int
    {
        $roshHashana = HebrewDay::fromJd(HebrewDay::jdOf($year + 1, 1, 1));
        $daysSinceShabbat = ($roshHashana->weekday + 1) % 7 ?: 7;

        return $roshHashana->jd - $daysSinceShabbat - ($daysSinceShabbat < 4 ? 7 : 0);
    }

    private static function avoidShabbat(int $jd, int $moveBy): int
    {
        return HebrewDay::fromJd($jd)->isShabbat() ? $jd + $moveBy : $jd;
    }
}
