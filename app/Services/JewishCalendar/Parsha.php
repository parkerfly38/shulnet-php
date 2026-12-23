<?php

namespace App\Services\JewishCalendar;

/** The weekly Torah portion. */
final class Parsha
{
    private const NAMES = [
        ['Bereshit', 'בראשית'], ['Noach', 'נח'], ['Lech-Lecha', 'לך־לך'], ['Vayera', 'וירא'], ['Chayei Sara', 'חיי שרה'],
        ['Toldot', 'תולדות'], ['Vayetzei', 'ויצא'], ['Vayishlach', 'וישלח'], ['Vayeshev', 'וישב'], ['Miketz', 'מקץ'],
        ['Vayigash', 'ויגש'], ['Vayechi', 'ויחי'], ['Shemot', 'שמות'], ['Vaera', 'וארא'], ['Bo', 'בא'],
        ['Beshalach', 'בשלח'], ['Yitro', 'יתרו'], ['Mishpatim', 'משפטים'], ['Terumah', 'תרומה'], ['Tetzaveh', 'תצוה'],
        ['Ki Tisa', 'כי תשא'], ['Vayakhel', 'ויקהל'], ['Pekudei', 'פקודי'], ['Vayikra', 'ויקרא'], ['Tzav', 'צו'],
        ['Shmini', 'שמיני'], ['Tazria', 'תזריע'], ['Metzora', 'מצרע'], ['Achrei Mot', 'אחרי מות'], ['Kedoshim', 'קדשים'],
        ['Emor', 'אמור'], ['Behar', 'בהר'], ['Bechukotai', 'בחקתי'], ['Bamidbar', 'במדבר'], ['Nasso', 'נשא'],
        ["Beha'alotcha", 'בהעלתך'], ["Sh'lach", 'שלח־לך'], ['Korach', 'קורח'], ['Chukat', 'חוקת'], ['Balak', 'בלק'],
        ['Pinchas', 'פינחס'], ['Matot', 'מטות'], ['Masei', 'מסעי'], ['Devarim', 'דברים'], ['Vaetchanan', 'ואתחנן'],
        ['Eikev', 'עקב'], ["Re'eh", 'ראה'], ['Shoftim', 'שופטים'], ['Ki Teitzei', 'כי־תצא'], ['Ki Tavo', 'כי־תבוא'],
        ['Nitzavim', 'נצבים'], ['Vayeilech', 'וילך'], ["Ha'azinu", 'האזינו'],
    ];

    private const TZAV = 24;

    private const BAMIDBAR = 33;

    private const DEVARIM = 43;

    private const NITZAVIM = 50;

    /** First of each pair that may be read together. */
    private const VAYAKHEL = 21;

    private const TAZRIA = 26;

    private const ACHREI_MOT = 28;

    private const BEHAR = 31;

    private const CHUKAT = 38;

    private const MATOT = 41;

    /** @var array<string, array<int, list<int>>> */
    private array $years = [];

    /**
     * The portion read on a Shabbat, or null on one with a holiday reading instead.
     *
     * @return array{name: string, hebrew: string}|null
     */
    public function on(HebrewDay $shabbat, bool $israel): ?array
    {
        $year = $this->years[$shabbat->year.($israel ? 'i' : 'd')] ??= $this->year($shabbat->year, $israel);
        $portions = $year[$shabbat->jd] ?? null;

        return $portions === null ? null : [
            'name' => implode('-', array_map(fn (int $i) => self::NAMES[$i][0], $portions)),
            'hebrew' => implode('־', array_map(fn (int $i) => self::NAMES[$i][1], $portions)),
        ];
    }

    /**
     * Every weekly reading of a Hebrew year. Portions are paired when there are too few Shabbatot to reach the
     * one that must come before the next holiday, so each stretch between holidays is worked out on its own.
     *
     * @return array<int, list<int>> portion indexes by Julian day of the Shabbat
     */
    private function year(int $year, bool $israel): array
    {
        $jd = fn (int $month, int $day) => HebrewDay::jdOf($year, $month, $day);
        $extraDay = $israel ? 0 : 1;

        // Between Rosh Hashana and Sukkot
        $beforeSukkot = self::shabbatotBeforeSukkot($year);
        $readings = array_combine($beforeSukkot, count($beforeSukkot) === 2 ? [[51], [52]] : [[52]]);
        $next = 0;

        $stretch = function (int $from, int $until, int $target, array $pairs) use (&$readings, &$next): void {
            $shabbatot = self::shabbatot($from, $until);
            $pairs = array_slice($pairs, 0, max(0, $target - $next + 1 - count($shabbatot)));

            foreach ($shabbatot as $shabbat) {
                $readings[$shabbat] = in_array($next, $pairs, true) ? [$next, $next + 1] : [$next];
                $next += count($readings[$shabbat]);
            }
        };

        // Simchat Torah to Pesach, to Shavuot, to Tisha B'Av, and to Rosh Hashana
        $stretch($jd(1, 23) + $extraDay, $jd(8, 14), self::TZAV, HebrewDay::isLeapYear($year) ? [] : [self::VAYAKHEL]);
        $stretch($jd(8, 22) + $extraDay, $jd(10, 5), self::BAMIDBAR, [self::TAZRIA, self::ACHREI_MOT, self::BEHAR]);
        $stretch($jd(10, 7) + $extraDay, $jd(12, 9), self::DEVARIM, [self::MATOT, self::CHUKAT]);
        $stretch($jd(12, 10), $jd(13, 29), self::NITZAVIM, []);

        if (count(self::shabbatotBeforeSukkot($year + 1)) === 1) {
            $readings[array_key_last($readings)][] = self::NITZAVIM + 1;
        }

        return $readings;
    }

    /** @return list<int> */
    private static function shabbatotBeforeSukkot(int $year): array
    {
        $yomKippur = HebrewDay::jdOf($year, 1, 10);

        return array_values(array_diff(self::shabbatot($yomKippur - 7, $yomKippur + 4), [$yomKippur]));
    }

    /** @return list<int> Julian days of the Shabbatot from one day through another */
    private static function shabbatot(int $from, int $until): array
    {
        $shabbatot = [];

        for ($jd = $from + (12 - $from % 7) % 7; $jd <= $until; $jd += 7) {
            $shabbatot[] = $jd;
        }

        return $shabbatot;
    }
}
