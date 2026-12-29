<?php

namespace App\Services\WorshipSchedule;

use App\Models\Calendar;
use App\Models\Setting;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;

/** The office's choices about the service schedule: its calendar, its week, and when the weekly email goes out. */
class SchedulePolicy
{
    /** Settings group. These have their own screen, so the general settings page leaves the group out. */
    public const GROUP = 'service_schedule';

    public const CALENDAR = 'service_schedule_calendar';

    public const WEEK_STARTS = 'service_schedule_week_starts';

    public const EMAIL_ENABLED = 'service_schedule_email_enabled';

    public const EMAIL_DAY = 'service_schedule_email_day';

    public const EMAIL_HOUR = 'service_schedule_email_hour';

    public const EMAIL_SINCE = 'service_schedule_email_since';

    /** An email this late is skipped: most of what it says about the first day would be over. */
    private const LATE_HOURS = 24;

    /** The email is off until the office turns it on. Thursday at 9, for the week from Friday. */
    public const DEFAULTS = [
        self::CALENDAR => '',
        self::WEEK_STARTS => '5',
        self::EMAIL_ENABLED => 'false',
        self::EMAIL_DAY => '4',
        self::EMAIL_HOUR => '9',
        self::EMAIL_SINCE => '',
    ];

    /** Null until one is chosen, or after it is deleted. */
    public static function calendar(): ?Calendar
    {
        return Calendar::find((int) self::get(self::CALENDAR));
    }

    public static function emailEnabled(): bool
    {
        return self::get(self::EMAIL_ENABLED) === 'true';
    }

    /** @return array{week_starts: int, email_day: int, email_hour: int} */
    public static function times(): array
    {
        return [
            'week_starts' => (int) self::get(self::WEEK_STARTS),
            'email_day' => (int) self::get(self::EMAIL_DAY),
            'email_hour' => (int) self::get(self::EMAIL_HOUR),
        ];
    }

    public static function save(int $calendarId, int $weekStarts, bool $emailEnabled, int $emailDay, int $emailHour): void
    {
        $email = [
            self::EMAIL_ENABLED => $emailEnabled ? 'true' : 'false',
            self::EMAIL_DAY => (string) $emailDay,
            self::EMAIL_HOUR => (string) $emailHour,
            self::WEEK_STARTS => (string) $weekStarts,
        ];

        // Saving a time that has already passed this week must not send an email at once.
        if (array_filter($email, fn (string $value, string $key) => self::get($key) !== $value, ARRAY_FILTER_USE_BOTH)) {
            $email[self::EMAIL_SINCE] = now()->toIso8601String();
        }

        foreach ([self::CALENDAR => (string) $calendarId] + $email as $key => $value) {
            Setting::set($key, $value);
        }
    }

    /** Now, at the synagogue. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(ICalendar::timezone());
    }

    /** The first day of the schedule week that includes a date. */
    public static function weekOf(CarbonImmutable $date): CarbonImmutable
    {
        return $date->startOfDay()->subDays(($date->dayOfWeek - self::times()['week_starts'] + 7) % 7);
    }

    /** The week an email sent on a date covers: the first to start on that day or later. */
    public static function weekEmailedOn(CarbonImmutable $date): CarbonImmutable
    {
        return $date->startOfDay()->addDays((self::times()['week_starts'] - $date->dayOfWeek + 7) % 7);
    }

    /** The first day of the week to email now, or null when no email is due. */
    public static function weekDue(): ?CarbonImmutable
    {
        if (! self::emailEnabled()) {
            return null;
        }

        $now = self::now();
        $last = self::nextEmailAfter($now)->subWeek();
        $since = self::get(self::EMAIL_SINCE);

        return $last->diffInHours($now) >= self::LATE_HOURS || ($since !== '' && $last->lt(CarbonImmutable::parse($since)))
            ? null
            : self::weekEmailedOn($last);
    }

    /** When the next email goes out, whether or not it is turned on. */
    public static function nextEmailAfter(CarbonImmutable $now): CarbonImmutable
    {
        ['email_day' => $day, 'email_hour' => $hour] = self::times();
        $next = $now->startOfDay()->addDays(($day - $now->dayOfWeek + 7) % 7)->setTime($hour, 0);

        return $next->gt($now) ? $next : $next->addWeek();
    }

    private static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key]);
    }
}
