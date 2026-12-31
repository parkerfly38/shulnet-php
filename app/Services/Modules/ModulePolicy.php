<?php

namespace App\Services\Modules;

use App\Enums\Module;
use App\Models\Setting;

/**
 * Which modules the menus and dashboards show. This is presentation only: a module that is off keeps its
 * pages, API, scheduled jobs and data, and permissions still decide who can open what.
 */
class ModulePolicy
{
    /** Settings group. These have their own screen, so the general settings page leaves the group out. */
    public const GROUP = 'modules';

    /** The modules that are off, separated by commas. Stored this way round so a new module starts on. */
    public const DISABLED = 'disabled_modules';

    /** @return list<string> */
    public static function disabled(): array
    {
        $stored = explode(',', (string) Setting::get(self::DISABLED, ''));

        return array_values(array_intersect(Module::values(), $stored));
    }

    /** @param  list<string>  $enabled  every module that is on; the rest are turned off */
    public static function save(array $enabled): void
    {
        Setting::set(self::DISABLED, implode(',', array_diff(Module::values(), $enabled)));
    }
}
