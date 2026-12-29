<?php

namespace App\Http\Controllers;

use App\Models\EmailSetting;
use App\Models\PdfTemplate;
use App\Models\YahrzeitReminder;
use App\Services\FirebaseService;
use App\Services\Sms\SmsSettings;
use App\Services\YahrzeitLetterService;
use App\Services\YahrzeitReminders\PlannedReminder;
use App\Services\YahrzeitReminders\ReminderPolicy;
use App\Services\YahrzeitReminders\ReminderSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The office's settings for automatic yahrzeit reminders, with a preview of what will go out. */
class YahrzeitReminderController extends Controller
{
    private const PREVIEW_DAYS = 30;

    public function edit(ReminderSchedule $schedule): Response
    {
        $today = ReminderSchedule::today();
        $days = ReminderPolicy::days();

        return Inertia::render('admin/yahrzeit-reminders', [
            'settings' => [
                'enabled' => ReminderPolicy::enabled(),
                'first' => $days[0] ?? null,
                'second' => $days[1] ?? null,
                'channels' => ReminderPolicy::channels(),
            ],
            'templateId' => PdfTemplate::where('slug', YahrzeitLetterService::TEMPLATE_SLUG)->value('id'),
            'emailReady' => (bool) EmailSetting::get('from_address'),
            'pushReady' => FirebaseService::configured(),
            'textReady' => SmsSettings::ready(),
            'undated' => $schedule->undated(),
            'previewDays' => self::PREVIEW_DAYS,
            'upcoming' => $schedule->between($today, $today->addDays(self::PREVIEW_DAYS))->map(fn (PlannedReminder $r) => [
                'key' => $r->key(),
                'send_on' => $r->sendOn->toDateString(),
                'observed_on' => $r->observedOn->toDateString(),
                'hebrew_date' => "{$r->yahrzeit->hebrew_day_of_death} {$r->yahrzeit->hebrew_month_of_death}",
                'yahrzeit_id' => $r->yahrzeit->id,
                'name' => $r->yahrzeit->name,
                'member' => $r->memberName(),
                'email' => $r->email,
                'devices' => count($r->deviceTokens),
                'phone' => $r->phone,
            ]),
            'recent' => YahrzeitReminder::with(['yahrzeit:id,name', 'member:id,first_name,last_name'])
                ->latest('updated_at')->latest('id')->limit(20)->get()->map(fn (YahrzeitReminder $r) => [
                    'id' => $r->id,
                    'name' => $r->yahrzeit->name,
                    'member' => trim("{$r->member->first_name} {$r->member->last_name}"),
                    'status' => $r->status,
                    'sent_by' => $r->sent_by,
                    'error' => $r->error,
                    'at' => ($r->sent_at ?? $r->updated_at)->toIso8601String(),
                ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'first' => 'required|integer|between:1,60',
            'second' => 'nullable|integer|min:1|lt:first',
            'channels' => 'required|array|min:1',
            'channels.*' => [Rule::in(ReminderPolicy::ALL_CHANNELS)],
        ], [
            'first.*' => __('Enter a number of days from 1 to 60.'),
            'second.*' => __('The second reminder must be closer to the yahrzeit than the first.'),
            'channels.required' => __('Choose at least one way to send reminders.'),
        ]);

        ReminderPolicy::save(
            $request->boolean('enabled'),
            array_values(array_filter([(int) $validated['first'], (int) ($validated['second'] ?? 0)])),
            $validated['channels'],
        );

        return back()->with('success', __('Yahrzeit reminder settings saved.'));
    }
}
