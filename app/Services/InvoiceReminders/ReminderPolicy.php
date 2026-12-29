<?php

namespace App\Services\InvoiceReminders;

use App\Models\Setting;

/** The office's choices about reminders: on or off, which days, which kinds of invoice, and the subject line. */
class ReminderPolicy
{
    /** Settings group. These have their own screen, so the general settings page leaves the group out. */
    public const GROUP = 'invoice_reminders';

    public const ENABLED = 'invoice_reminders_enabled';

    public const DAYS = 'invoice_reminder_days';

    public const OFF_KINDS = 'invoice_reminder_off_types';

    public const SUBJECT = 'invoice_reminder_subject';

    /** Also by text, to members who agreed to texts. */
    public const TEXT = 'invoice_reminder_text';

    /** Off until the office turns it on, so upgrading never starts emailing members by itself. */
    public const DEFAULTS = [
        self::ENABLED => 'false',
        self::DAYS => '-7,0,30,60,90',
        self::OFF_KINDS => '',
        self::SUBJECT => 'Invoice {{invoice_number}} from {{organization_name}}: {{due_status}}',
        self::TEXT => 'false',
    ];

    public static function enabled(): bool
    {
        return self::get(self::ENABLED) === 'true';
    }

    /** @return list<int> days from the due date, earliest first; negative is before it */
    public static function days(): array
    {
        return collect(explode(',', self::get(self::DAYS)))->map(fn ($d) => trim($d))
            ->filter(fn ($d) => preg_match('/^-?\d+$/', $d))
            ->map(fn ($d) => (int) $d)->unique()->sort()->values()->all();
    }

    public static function covers(InvoiceKind $kind): bool
    {
        return ! in_array($kind->value, explode(',', self::get(self::OFF_KINDS)), true);
    }

    public static function text(): bool
    {
        return self::get(self::TEXT) === 'true';
    }

    public static function subject(): string
    {
        return trim(self::get(self::SUBJECT)) ?: self::DEFAULTS[self::SUBJECT];
    }

    /**
     * @param  list<int>  $days
     * @param  list<string>  $kinds  InvoiceKind values that get reminders
     */
    public static function save(bool $enabled, array $days, array $kinds, string $subject, bool $text = false): void
    {
        $off = array_diff(array_column(InvoiceKind::cases(), 'value'), $kinds);
        sort($days);

        Setting::set(self::ENABLED, $enabled ? 'true' : 'false');
        Setting::set(self::DAYS, implode(',', $days));
        Setting::set(self::OFF_KINDS, implode(',', $off));
        Setting::set(self::SUBJECT, $subject);
        Setting::set(self::TEXT, $text ? 'true' : 'false');
    }

    private static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key]);
    }
}
