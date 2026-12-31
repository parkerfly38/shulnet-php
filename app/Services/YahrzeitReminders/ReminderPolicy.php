<?php

namespace App\Services\YahrzeitReminders;

use App\Models\Setting;

/** The office's choices about automatic yahrzeit reminders: on or off, how many days before, and how they are sent. */
class ReminderPolicy
{
    /** Settings group. These have their own screen, so the general settings page leaves the group out. */
    public const GROUP = 'yahrzeit_reminders';

    public const ENABLED = 'yahrzeit_reminders_enabled';

    public const DAYS = 'yahrzeit_reminder_days';

    public const CHANNELS = 'yahrzeit_reminder_channels';

    public const EMAIL = 'email';

    public const PUSH = 'push';

    /** Only to mourners who agreed to texts. */
    public const TEXT = 'text';

    public const ALL_CHANNELS = [self::EMAIL, self::PUSH, self::TEXT];

    /** Off until the office turns it on, so upgrading never starts emailing mourners by itself. */
    public const DEFAULTS = [
        self::ENABLED => 'false',
        self::DAYS => '10',
        self::CHANNELS => self::EMAIL.','.self::PUSH,
    ];

    public static function enabled(): bool
    {
        return self::get(self::ENABLED) === 'true';
    }

    /** @return list<int> days before the yahrzeit: the first reminder, then the second if there is one */
    public static function days(): array
    {
        return collect(explode(',', self::get(self::DAYS)))->map(fn ($d) => (int) trim($d))
            ->filter(fn (int $d) => $d > 0)->unique()->sortDesc()->values()->all();
    }

    /** @return list<string> */
    public static function channels(): array
    {
        return array_values(array_intersect(self::ALL_CHANNELS, explode(',', self::get(self::CHANNELS))));
    }

    /**
     * @param  list<int>  $days
     * @param  list<string>  $channels
     */
    public static function save(bool $enabled, array $days, array $channels): void
    {
        Setting::set(self::ENABLED, $enabled ? 'true' : 'false');
        Setting::set(self::DAYS, implode(',', $days));
        Setting::set(self::CHANNELS, implode(',', $channels));
    }

    private static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key]);
    }
}
