<?php

namespace App\Http\Controllers;

use App\Models\HtmlPage;
use App\Models\Setting;
use App\Services\Autopay\RetryPolicy;
use App\Services\InvoiceReminders\ReminderPolicy;
use App\Services\GLBatches\BatchAccounts;
use App\Services\LobbyDisplay\DisplayPolicy;
use App\Services\MemberDirectory\DirectoryPolicy;
use App\Services\Modules\ModulePolicy;
use App\Services\Sms\SmsSettings;
use App\Services\Website\PublicSite;
use App\Services\WorshipSchedule\SchedulePolicy;
use App\Services\YahrzeitReminders\ReminderPolicy as YahrzeitReminderPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SettingController extends Controller
{
    /**
     * Where settings appear within their group: the basics, then the payment processor followed by
     * each processor's credentials, grouped by processor. Zoom lists its on/off switch before its credentials.
     */
    private const DISPLAY_ORDER = [
        'site_name',
        'site_timezone',
        'currency',
        'payment_processor',
        'ach_enabled',
        'authorize_net_api_login_id',
        'authorize_net_transaction_key',
        'authorize_net_environment',
        'paypal_client_id',
        'paypal_secret',
        'paypal_mode',
        'stripe_public_key',
        'stripe_secret_key',
        'stripe_webhook_secret',
        'autopay_retry_days',
        'zoom_enabled',
        'zoom_account_id',
        'zoom_client_id',
        'zoom_client_secret',
        'zoom_user_id',
        SmsSettings::ENABLED,
        SmsSettings::ACCOUNT_SID,
        SmsSettings::AUTH_TOKEN,
        SmsSettings::FROM,
        SmsSettings::COUNTRY_CODE,
        SmsSettings::QUIET_START,
        SmsSettings::QUIET_END,
        'jewish_calendar_location',
        'site_latitude',
        'site_longitude',
        'shabbat_candle_lighting_offset',
        'havdalah_offset',
    ];

    /**
     * Display and edit settings.
     */
    public function index()
    {
        // Settings listed in DISPLAY_ORDER come first in that order; the rest follow alphabetically.
        // Membership billing, invoice and yahrzeit reminders, the service schedule, the lobby display, modules, and email have their own pages (the email page saves to email_settings;
        // nothing reads the SMTP rows in this table), so they aren't edited here.
        $position = array_flip(self::DISPLAY_ORDER);
        $settings = Setting::whereNotIn('group', ['membership', 'email', ReminderPolicy::GROUP, YahrzeitReminderPolicy::GROUP, SchedulePolicy::GROUP, DirectoryPolicy::GROUP, BatchAccounts::GROUP, DisplayPolicy::GROUP, ModulePolicy::GROUP])->get()
            ->sortBy(fn (Setting $s) => [$s->group, $position[$s->key] ?? PHP_INT_MAX, $s->key])
            // Secrets never go to the browser: a stored one shows as the mask, which saving leaves alone.
            ->each(function (Setting $s) {
                if ($s->isSecret() && filled($s->value)) {
                    $s->setRawAttributes(['value' => Setting::MASK] + $s->getAttributes());
                }
            })
            ->values()
            ->groupBy('group');

        return Inertia::render('settings/index', [
            'settings' => $settings,
            // Choices for the website home page: published pages (a scheduled one shows once its date arrives).
            'websitePages' => HtmlPage::where('status', 'published')->orderBy('title')->get(['slug', 'title']),
        ]);
    }

    /**
     * Update settings.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'settings' => 'required|array',
            'settings.*' => 'nullable',
        ]);

        // The website folder is stored without slashes ("/site/" → "site") and must not be an app address.
        if (array_key_exists('website_path_prefix', $validated['settings'])) {
            $prefix = strtolower(trim((string) $validated['settings']['website_path_prefix'], "/ "));
            $validated['settings']['website_path_prefix'] = $prefix;

            Validator::make(['settings' => ['website_path_prefix' => $prefix]], [
                'settings.website_path_prefix' => ['nullable', 'max:50', 'regex:/^[a-z0-9-]*$/', Rule::notIn(PublicSite::reservedSlugs())],
            ], [
                'settings.website_path_prefix.regex' => 'The website folder may contain only letters, numbers and dashes.',
                'settings.website_path_prefix.not_in' => 'That website folder is already used by ShulNET. Choose another name.',
            ])->validate();
        }

        if (array_key_exists('autopay_retry_days', $validated['settings'])) {
            Validator::make($validated, [
                'settings.autopay_retry_days' => ['nullable', 'regex:'.RetryPolicy::FORMAT],
            ], [
                'settings.autopay_retry_days.regex' => 'Enter up to five waits of 1 to 60 days, separated by commas, such as 3,7.',
            ])->validate();
        }

        Validator::make($validated, [
            'settings.site_latitude' => ['nullable', 'required_with:settings.site_longitude', 'numeric', 'between:-90,90'],
            'settings.site_longitude' => ['nullable', 'required_with:settings.site_latitude', 'numeric', 'between:-180,180'],
            'settings.shabbat_candle_lighting_offset' => ['nullable', 'integer', 'between:0,120'],
            'settings.havdalah_offset' => ['nullable', 'integer', 'between:0,120'],
            'settings.'.SmsSettings::ACCOUNT_SID => ['nullable', 'regex:/^\s*AC\w+\s*$/'],
            'settings.'.SmsSettings::FROM => ['nullable', 'regex:/^\s*(\+[1-9]\d{4,14}|MG\w+)\s*$/'],
            'settings.'.SmsSettings::COUNTRY_CODE => ['nullable', 'regex:/^\s*\+?[1-9]\d{0,2}\s*$/'],
            'settings.'.SmsSettings::QUIET_START => ['nullable', 'required_with:settings.'.SmsSettings::QUIET_END, 'date_format:H:i'],
            'settings.'.SmsSettings::QUIET_END => ['nullable', 'required_with:settings.'.SmsSettings::QUIET_START, 'date_format:H:i'],
        ], [
            'settings.site_latitude.*' => 'Enter the latitude as a number from -90 to 90, such as 40.7128, or leave both coordinates blank.',
            'settings.site_longitude.*' => 'Enter the longitude as a number from -180 to 180, such as -74.0060, or leave both coordinates blank.',
            'settings.shabbat_candle_lighting_offset.*' => 'Enter a whole number of minutes from 0 to 120.',
            'settings.havdalah_offset.*' => 'Enter a whole number of minutes from 0 to 120.',
            'settings.'.SmsSettings::ACCOUNT_SID.'.*' => 'The Account SID starts with AC.',
            'settings.'.SmsSettings::FROM.'.*' => 'Enter your Twilio number with + and the country code, such as +12125550123, or a messaging service SID starting with MG.',
            'settings.'.SmsSettings::COUNTRY_CODE.'.*' => 'Enter a country code, such as 1 or 972.',
            'settings.'.SmsSettings::QUIET_START.'.*' => 'Enter both times, or leave both blank for no quiet hours.',
            'settings.'.SmsSettings::QUIET_END.'.*' => 'Enter both times, or leave both blank for no quiet hours.',
        ])->validate();

        $types = Setting::whereIn('key', array_keys($validated['settings']))->pluck('type', 'key');

        foreach ($validated['settings'] as $key => $value) {
            // The mask stands for the stored secret, unchanged.
            if (Setting::isSecretKey($key, $types[$key] ?? null) && Setting::isMasked($value)) {
                continue;
            }

            Setting::set($key, $value);
        }

        Setting::clearCache();

        return redirect()
            ->route('settings.index')
            ->with('success', 'Settings updated successfully.');
    }
}
