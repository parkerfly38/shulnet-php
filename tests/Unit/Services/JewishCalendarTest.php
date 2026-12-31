<?php

namespace Tests\Unit\Services;

use App\Services\JewishCalendar\HebrewDay;
use App\Services\JewishCalendar\Holidays;
use App\Services\JewishCalendar\Location;
use App\Services\JewishCalendar\Parsha;
use App\Services\JewishCalendar\Zmanim;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The calculations, checked against answers saved from Hebcal (see tests/Fixtures/hebcal). */
class JewishCalendarTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/hebcal/';

    public static function places(): array
    {
        return ['diaspora' => ['diaspora'], 'israel' => ['israel']];
    }

    /** Every day of a Hebrew year of each of the 14 kinds, so every way portions can be combined. */
    #[DataProvider('places')]
    public function test_holidays_and_parsha_match_hebcal_every_day(string $place): void
    {
        $expected = [];
        foreach (file(self::FIXTURES.'calendar.tsv', FILE_IGNORE_NEW_LINES) as $line) {
            [$year, $where, $date, $name] = explode("\t", $line);
            if ($where === 'both' || $where === $place) {
                $expected[$year][] = "$date $name";
            }
        }
        $this->assertCount(14, $expected);

        $holidays = new Holidays;
        $parsha = new Parsha;
        $israel = $place === 'israel';

        foreach ($expected as $year => $days) {
            $actual = [];
            // From Erev Rosh Hashana, which Hebcal lists with the year it leads into
            for ($jd = HebrewDay::jdOf($year, 1, 1) - 1; $jd < HebrewDay::jdOf($year + 1, 1, 1); $jd++) {
                $day = HebrewDay::fromJd($jd);
                foreach ($holidays->on($day, $israel) as $holiday) {
                    $actual[] = $day->date().' '.$holiday['name'];
                }
                if ($day->isShabbat() && $portion = $parsha->on($day, $israel)) {
                    $actual[] = $day->date().' Parashat '.$portion['name'];
                }
            }
            sort($days);
            sort($actual);
            $this->assertSame($days, $actual, "$place $year");
        }
    }

    public static function cities(): array
    {
        $cities = json_decode(file_get_contents(self::FIXTURES.'zmanim.json'), true);

        return array_map(fn (array $city) => [$city], $cities);
    }

    #[DataProvider('cities')]
    public function test_zmanim_match_hebcal_within_a_minute(array $city): void
    {
        $location = new Location($city['latitude'], $city['longitude'], new DateTimeZone($city['timezone']));

        foreach ($city['zmanim'] as $date => $expected) {
            $zmanim = new Zmanim($date, $location);
            $this->assertSame(array_keys($expected), array_keys($zmanim->times));

            foreach ($expected as $key => $time) {
                $actual = $zmanim->times[$key];
                if ($time === null) {
                    $this->assertNull($actual, "$date $key");

                    continue;
                }
                $this->assertNotNull($actual, "$date $key");
                $this->assertEqualsWithDelta((new DateTimeImmutable($time))->getTimestamp(), $actual->getTimestamp(), 60, "$date $key");
            }
        }
    }

    public function test_times_fall_on_the_local_date_across_the_date_line(): void
    {
        // Apia is 172° west but keeps UTC+13.
        $times = (new Zmanim('2026-12-23', new Location(-13.83, -171.77, new DateTimeZone('Pacific/Apia'))))->times;

        $this->assertSame('2026-12-23 05', $times['sunrise']->format('Y-m-d H'));
        $this->assertSame('2026-12-23 18', $times['sunset']->format('Y-m-d H'));
    }

    public function test_times_round_to_the_safe_side(): void
    {
        $zmanim = new Zmanim('2026-12-23', new Location(40.7128, -74.0060, new DateTimeZone('America/New_York')));
        $times = array_column($zmanim->toArray(), 'time', 'key');

        $this->assertSame('07:17:3', substr($zmanim->times['sunrise']->format('H:i:s'), 0, 7));
        $this->assertSame('2026-12-23T07:18:00-05:00', $times['sunrise']);
        $this->assertSame('16:32:5', substr($zmanim->times['sunset']->format('H:i:s'), 0, 7));
        $this->assertSame('2026-12-23T16:32:00-05:00', $times['sunset']);
    }
}
