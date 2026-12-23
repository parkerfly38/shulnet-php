<?php

namespace App\Services\JewishCalendar;

use App\Services\Events\ICalendar;
use App\Services\HebrewCalendarService;
use App\Services\SettingsService;
use DateTimeZone;

/** The way in: one date's zmanim, holidays and parsha, using the synagogue's settings. See the README. */
class JewishCalendar
{
    /** How far ahead, and how many, upcoming holidays are listed. */
    private const UPCOMING_DAYS = 60;

    private const UPCOMING_LIMIT = 4;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly HebrewCalendarService $hebrewDates,
        private readonly Holidays $holidays,
        private readonly Parsha $parsha,
    ) {}

    /** The synagogue's location, or null until both coordinates are entered. */
    public function location(): ?Location
    {
        $latitude = $this->settings->get('site_latitude');
        $longitude = $this->settings->get('site_longitude');

        return ! is_numeric($latitude) || ! is_numeric($longitude) ? null : new Location(
            (float) $latitude,
            (float) $longitude,
            new DateTimeZone(ICalendar::timezone()),
            $this->settings->getCandleLightingOffset(),
            $this->settings->getHavdalahOffset(),
        );
    }

    /**
     * Everything the API, dashboards and website widget show. Zmanim, candle lighting and havdalah are null
     * without a location; holidays and the parsha don't need one.
     *
     * @param  string|null  $date  Y-m-d; today at the synagogue by default
     */
    public function summary(?string $date = null): array
    {
        $date ??= now(ICalendar::timezone())->toDateString();
        $location = $this->location();
        $israel = $this->settings->isIsrael();
        $day = HebrewDay::fromDate($date);
        $shabbat = $day->addDays(6 - $day->weekday);

        return [
            'date' => $date,
            'hebrew_date' => $this->hebrewDates->gregorianToHebrew($date)['formatted'],
            'timezone' => ICalendar::timezone(),
            'israel' => $israel,
            'has_location' => $location !== null,
            'holidays' => $this->present($day, $israel),
            'candle_lighting' => $this->candleLighting($day, $location, $israel),
            'havdalah' => $this->havdalah($day, $location, $israel),
            'zmanim' => $location ? (new Zmanim($date, $location))->toArray() : null,
            'shabbat' => [
                'date' => $shabbat->date(),
                'parsha' => $this->parsha->on($shabbat, $israel),
                'holidays' => $this->present($shabbat, $israel),
                'candle_lighting' => $this->candleLighting($shabbat->addDays(-1), $location, $israel),
                'havdalah' => $this->havdalah($shabbat, $location, $israel),
            ],
            'upcoming_holidays' => $this->upcoming($day, $israel),
        ];
    }

    /** Candles are lit before sunset, or after nightfall when one holy day follows another. */
    public function candleLighting(HebrewDay $day, ?Location $location, bool $israel): ?string
    {
        $tomorrow = $day->addDays(1);

        if (! $location || ! $this->isHoly($tomorrow, $israel)) {
            return null;
        }

        $zmanim = new Zmanim($day->date(), $location);

        return $this->isHoly($day, $israel) && ! $tomorrow->isShabbat() ? $zmanim->havdalah() : $zmanim->candleLighting();
    }

    /** Null when another holy day follows. */
    public function havdalah(HebrewDay $day, ?Location $location, bool $israel): ?string
    {
        return $location && $this->isHoly($day, $israel) && ! $this->isHoly($day->addDays(1), $israel)
            ? (new Zmanim($day->date(), $location))->havdalah()
            : null;
    }

    private function isHoly(HebrewDay $day, bool $israel): bool
    {
        return $day->isShabbat() || $this->holidays->isYomTov($day, $israel);
    }

    /** The first day of each holiday after this date, without the eves or any holiday already under way. */
    private function upcoming(HebrewDay $day, bool $israel): array
    {
        $seen = array_column($this->holidays->on($day, $israel), 'series');
        $upcoming = [];

        for ($ahead = 1; $ahead <= self::UPCOMING_DAYS; $ahead++) {
            $date = $day->addDays($ahead);

            foreach ($this->holidays->on($date, $israel) as $holiday) {
                if ($holiday['series'] === null || in_array($holiday['series'], $seen, true)) {
                    continue;
                }
                $seen[] = $holiday['series'];
                $upcoming[] = ['date' => $date->date()] + self::public($holiday);

                if (count($upcoming) === self::UPCOMING_LIMIT) {
                    return $upcoming;
                }
            }
        }

        return $upcoming;
    }

    private function present(HebrewDay $day, bool $israel): array
    {
        return array_map(self::public(...), $this->holidays->on($day, $israel));
    }

    private static function public(array $holiday): array
    {
        unset($holiday['series']);

        return $holiday;
    }
}
