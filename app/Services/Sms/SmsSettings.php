<?php

namespace App\Services\Sms;

use App\Models\Setting;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;

/** The Twilio account and quiet hours, edited under Settings → Integrations. */
class SmsSettings
{
    public const ENABLED = 'sms_enabled';

    public const ACCOUNT_SID = 'sms_twilio_account_sid';

    public const AUTH_TOKEN = 'sms_twilio_auth_token';

    public const FROM = 'sms_from';

    public const COUNTRY_CODE = 'sms_country_code';

    public const QUIET_START = 'sms_quiet_start';

    public const QUIET_END = 'sms_quiet_end';

    /** In the order the settings page shows them. */
    public const DEFAULTS = [
        self::ENABLED => 'false',
        self::ACCOUNT_SID => '',
        self::AUTH_TOKEN => '',
        self::FROM => '',
        self::COUNTRY_CODE => '1',
        self::QUIET_START => '21:00',
        self::QUIET_END => '08:00',
    ];

    /** Turned on, with everything needed to send. */
    public static function ready(): bool
    {
        return self::get(self::ENABLED) === 'true'
            && self::accountSid() !== '' && self::authToken() !== '' && self::from() !== '';
    }

    public static function accountSid(): string
    {
        return self::get(self::ACCOUNT_SID);
    }

    public static function authToken(): string
    {
        return self::get(self::AUTH_TOKEN);
    }

    /** A phone number, or the ID of a Twilio messaging service. */
    public static function from(): string
    {
        return self::get(self::FROM);
    }

    public static function usesMessagingService(): bool
    {
        return str_starts_with(self::from(), 'MG');
    }

    /** For phone numbers written without one. */
    public static function countryCode(): string
    {
        return ltrim(self::get(self::COUNTRY_CODE), '+') ?: self::DEFAULTS[self::COUNTRY_CODE];
    }

    /** When the quiet hours in progress end, in the synagogue's time zone. Null outside them. */
    public static function quietUntil(): ?CarbonImmutable
    {
        [$start, $end] = [self::get(self::QUIET_START), self::get(self::QUIET_END)];

        if ($start === '' || $end === '' || $start === $end) {
            return null;
        }

        $now = CarbonImmutable::now(ICalendar::timezone());
        $time = $now->format('H:i');
        $overnight = $start > $end;
        $quiet = $overnight ? $time >= $start || $time < $end : $time >= $start && $time < $end;

        if (! $quiet) {
            return null;
        }

        $endsToday = $now->setTimeFromTimeString($end);

        return $overnight && $time >= $start ? $endsToday->addDay() : $endsToday;
    }

    private static function get(string $key): string
    {
        return trim((string) Setting::get($key, self::DEFAULTS[$key]));
    }
}
