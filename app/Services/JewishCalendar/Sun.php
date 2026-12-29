<?php

namespace App\Services\JewishCalendar;

use DateTimeImmutable;
use DateTimeZone;

/** The sun's position on one civil date, from NOAA's solar equations (Meeus, "Astronomical Algorithms"). */
final readonly class Sun
{
    /** Degrees below the horizon at sunrise and sunset: refraction (34') plus the sun's radius (16'). */
    public const HORIZON = 0.8333;

    /** Unix time of 00:00 UTC on the date whose solar noon falls on the requested local date. */
    private int $midnight;

    public function __construct(string $date, private Location $location)
    {
        $midnight = (new DateTimeImmutable($date.' 00:00:00', new DateTimeZone('UTC')))->getTimestamp();

        // Past the date line (UTC+13 at 172° west, for example) UTC's date is a day off from the local one.
        $noon = (new DateTimeImmutable('@'.($midnight + (int) round(43200 - 240 * $location->longitude))))->setTimezone($location->timezone);
        $this->midnight = $midnight + 86400 * ($date <=> $noon->format('Y-m-d'));
    }

    /** When the rising sun is this many degrees below the horizon, or null if it never is on this date. */
    public function rising(float $degreesBelow = self::HORIZON): ?DateTimeImmutable
    {
        return $this->at($degreesBelow, 1);
    }

    /** When the setting sun is this many degrees below the horizon, or null if it never is on this date. */
    public function setting(float $degreesBelow = self::HORIZON): ?DateTimeImmutable
    {
        return $this->at($degreesBelow, -1);
    }

    private function at(float $degreesBelow, int $side): ?DateTimeImmutable
    {
        $latitude = deg2rad($this->location->latitude);
        $minutes = 720 - 4 * $this->location->longitude;

        // The sun moves while we solve for the time, so solve again from each answer.
        for ($pass = 0; $pass < 3; $pass++) {
            [$declination, $equationOfTime] = $this->position($minutes);
            $cosine = (cos(deg2rad(90 + $degreesBelow)) - sin($latitude) * sin($declination)) / (cos($latitude) * cos($declination));

            if (abs($cosine) > 1) {
                return null;
            }

            $minutes = 720 - 4 * ($this->location->longitude + $side * rad2deg(acos($cosine))) - $equationOfTime;
        }

        return (new DateTimeImmutable('@'.($this->midnight + (int) round($minutes * 60))))->setTimezone($this->location->timezone);
    }

    /** @return array{float, float} declination in radians, equation of time in minutes */
    private function position(float $minutes): array
    {
        // Julian centuries since noon on January 1, 2000
        $t = (($this->midnight + $minutes * 60) / 86400 + 2440587.5 - 2451545) / 36525;

        $meanLongitude = deg2rad(fmod(280.46646 + $t * (36000.76983 + 0.0003032 * $t), 360));
        $anomaly = deg2rad(357.52911 + $t * (35999.05029 - 0.0001537 * $t));
        $eccentricity = 0.016708634 - $t * (0.000042037 + 0.0000001267 * $t);
        $center = sin($anomaly) * (1.914602 - $t * (0.004817 + 0.000014 * $t))
            + sin(2 * $anomaly) * (0.019993 - 0.000101 * $t)
            + sin(3 * $anomaly) * 0.000289;
        $omega = deg2rad(125.04 - 1934.136 * $t);
        $longitude = $meanLongitude + deg2rad($center - 0.00569 - 0.00478 * sin($omega));
        $obliquity = deg2rad(23 + (26 + (21.448 - $t * (46.815 + $t * (0.00059 - 0.001813 * $t))) / 60) / 60 + 0.00256 * cos($omega));

        $y = tan($obliquity / 2) ** 2;
        $equationOfTime = 4 * rad2deg(
            $y * sin(2 * $meanLongitude)
            - 2 * $eccentricity * sin($anomaly)
            + 4 * $eccentricity * $y * sin($anomaly) * cos(2 * $meanLongitude)
            - 0.5 * $y * $y * sin(4 * $meanLongitude)
            - 1.25 * $eccentricity * $eccentricity * sin(2 * $anomaly)
        );

        return [asin(sin($obliquity) * sin($longitude)), $equationOfTime];
    }
}
