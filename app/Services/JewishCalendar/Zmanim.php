<?php

namespace App\Services\JewishCalendar;

use DateTimeImmutable;

/** The halachic times of one civil date. */
final class Zmanim
{
    /** Name of each time, and whether it is the earliest time for something (rounded up) or the latest (rounded down). */
    private const TIMES = [
        'dawn' => ['Dawn (Alot HaShachar)', 'latest'],
        'misheyakir' => ['Earliest Tallit and Tefillin (Misheyakir)', 'earliest'],
        'sunrise' => ['Sunrise (HaNetz)', 'earliest'],
        'shema_mga' => ['Latest Shema (Magen Avraham)', 'latest'],
        'shema' => ['Latest Shema (Gra)', 'latest'],
        'tefillah_mga' => ['Latest Shacharit (Magen Avraham)', 'latest'],
        'tefillah' => ['Latest Shacharit (Gra)', 'latest'],
        'midday' => ['Midday (Chatzot)', 'latest'],
        'mincha_gedola' => ['Earliest Mincha (Mincha Gedola)', 'earliest'],
        'mincha_ketana' => ['Mincha Ketana', 'earliest'],
        'plag_hamincha' => ['Plag HaMincha', 'earliest'],
        'sunset' => ['Sunset (Shkiah)', 'latest'],
        'nightfall' => ['Nightfall (Tzeit HaKochavim)', 'earliest'],
    ];

    /** @var array<string, ?DateTimeImmutable> to the second; null when the sun doesn't get there, as in a northern summer */
    public readonly array $times;

    public function __construct(string $date, private readonly Location $location)
    {
        $sun = new Sun($date, $location);
        $sunrise = $sun->rising();
        $sunset = $sun->setting();

        // A seasonal hour is a twelfth of the day: sunrise to sunset (Gra), or 72 minutes longer at each end (Magen Avraham).
        $hours = function (float $hours, int $extend = 0) use ($sunrise, $sunset): ?DateTimeImmutable {
            if (! $sunrise || ! $sunset) {
                return null;
            }
            $start = $sunrise->getTimestamp() - $extend * 60;
            $length = $sunset->getTimestamp() + $extend * 60 - $start;

            return $sunrise->setTimestamp((int) round($start + $length * $hours / 12));
        };

        $this->times = [
            'dawn' => $sun->rising(16.1),
            'misheyakir' => $sun->rising(11.5),
            'sunrise' => $sunrise,
            'shema_mga' => $hours(3, 72),
            'shema' => $hours(3),
            'tefillah_mga' => $hours(4, 72),
            'tefillah' => $hours(4),
            'midday' => $hours(6),
            'mincha_gedola' => $hours(6.5),
            'mincha_ketana' => $hours(9.5),
            'plag_hamincha' => $hours(10.75),
            'sunset' => $sunset,
            'nightfall' => $sun->setting(8.5),
        ];
    }

    /** @return list<array{key: string, name: string, time: ?string}> times to the minute, ISO 8601 */
    public function toArray(): array
    {
        return array_map(fn (string $key) => [
            'key' => $key,
            'name' => self::TIMES[$key][0],
            'time' => self::toMinute($this->times[$key], self::TIMES[$key][1] === 'earliest'),
        ], array_keys(self::TIMES));
    }

    public function candleLighting(): ?string
    {
        return self::toMinute($this->times['sunset']?->modify("-{$this->location->candleLighting} minutes"), false);
    }

    /** End of Shabbat or a holiday, and candle lighting for a holiday that starts right then. */
    public function havdalah(): ?string
    {
        return self::toMinute($this->times['sunset']?->modify("+{$this->location->havdalah} minutes"), true);
    }

    /** Rounded to the minute on the safe side: never too early for an earliest time, nor too late for a latest one. */
    private static function toMinute(?DateTimeImmutable $time, bool $up): ?string
    {
        if (! $time) {
            return null;
        }
        $minutes = $time->getTimestamp() / 60;

        return $time->setTimestamp((int) ($up ? ceil($minutes) : floor($minutes)) * 60)->format(DATE_ATOM);
    }
}
