<?php

namespace App\Services\LobbyDisplay;

use App\Models\Setting;

/** The office's choices about the lobby display, and the secret in its address. */
class DisplayPolicy
{
    /** Settings group. These have their own screen, so the general settings page leaves the group out. */
    public const GROUP = 'lobby_display';

    public const ENABLED = 'lobby_display_enabled';

    public const TOKEN = 'lobby_display_token';

    public const LAYOUT = 'lobby_display_layout';

    public const PANELS = 'lobby_display_panels';

    public const SECONDS = 'lobby_display_seconds';

    public const LOCALE = 'lobby_display_locale';

    /** One panel at a time, or today's times always at the side while the others take turns. */
    public const LAYOUTS = ['rotate', 'side'];

    /** Every panel, in the order shown until the office changes it. */
    public const ALL_PANELS = ['zmanim', 'services', 'yahrzeits', 'announcements', 'events', 'campaigns'];

    public const MIN_SECONDS = 5;

    public const MAX_SECONDS = 120;

    /** Off, with no address, until the office turns it on. */
    public const DEFAULTS = [
        self::ENABLED => 'false',
        self::TOKEN => '',
        self::LAYOUT => 'rotate',
        self::PANELS => 'zmanim,services,yahrzeits,announcements,events,campaigns',
        self::SECONDS => '15',
        self::LOCALE => 'en',
    ];

    /** Someone types this with a TV remote: 16 characters (79 bits), lower case, none that look alike. */
    private const TOKEN_LENGTH = 16;

    private const TOKEN_CHARACTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function enabled(): bool
    {
        return self::get(self::ENABLED) === 'true';
    }

    public static function layout(): string
    {
        return self::get(self::LAYOUT);
    }

    /** @return list<string> the chosen panels, in order */
    public static function panels(): array
    {
        return array_values(array_intersect(explode(',', self::get(self::PANELS)), self::ALL_PANELS));
    }

    public static function seconds(): int
    {
        return (int) self::get(self::SECONDS);
    }

    /** The screen's language. A TV can't choose one, and its browser's own is often wrong. */
    public static function locale(): string
    {
        return self::get(self::LOCALE);
    }

    /** Null until the display is first turned on. */
    public static function token(): ?string
    {
        return self::get(self::TOKEN) ?: null;
    }

    /** Whether an address opens the display: it is on, and the secret is right. */
    public static function opens(string $token): bool
    {
        return self::enabled() && self::token() !== null && hash_equals(self::token(), $token);
    }

    /** @param  list<string>  $panels  in order */
    public static function save(bool $enabled, string $layout, array $panels, int $seconds, string $locale): void
    {
        $values = [
            self::ENABLED => $enabled ? 'true' : 'false',
            self::LAYOUT => $layout,
            self::PANELS => implode(',', $panels),
            self::SECONDS => (string) $seconds,
            self::LOCALE => $locale,
        ];

        foreach ($values as $key => $value) {
            Setting::set($key, $value);
        }

        if ($enabled && self::token() === null) {
            self::newToken();
        }
    }

    /** Gives the display a new address. Screens showing the old one go blank at their next update. */
    public static function newToken(): void
    {
        $token = '';
        for ($i = 0; $i < self::TOKEN_LENGTH; $i++) {
            $token .= self::TOKEN_CHARACTERS[random_int(0, strlen(self::TOKEN_CHARACTERS) - 1)];
        }

        Setting::set(self::TOKEN, $token);
    }

    private static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key]);
    }
}
