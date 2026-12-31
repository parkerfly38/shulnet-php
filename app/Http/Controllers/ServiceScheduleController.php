<?php

namespace App\Http\Controllers;

use App\Models\Calendar;
use App\Models\EmailSetting;
use App\Models\ScheduleEmail;
use App\Models\ScheduleUnsubscribe;
use App\Models\WorshipService;
use App\Services\Events\ICalendar;
use App\Services\JewishCalendar\JewishCalendar;
use App\Services\SettingsService;
use App\Services\WorshipSchedule\DayTypes;
use App\Services\WorshipSchedule\ScheduleGenerator;
use App\Services\WorshipSchedule\ScheduleMailer;
use App\Services\WorshipSchedule\SchedulePolicy;
use App\Services\WorshipSchedule\ServiceRule;
use App\Services\WorshipSchedule\WeeklySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The office's page for service times: the week, the rules behind it, and the weekly email. */
class ServiceScheduleController extends Controller
{
    public function __construct(private readonly ScheduleGenerator $generator, private readonly WeeklySchedule $schedule) {}

    public function index(Request $request, JewishCalendar $jewishCalendar, ScheduleMailer $mailer): Response
    {
        $start = $this->week($request);
        $end = $start->addDays(WeeklySchedule::DAYS - 1)->toDateString();
        $services = WorshipService::orderBy('name')->get();
        $nextEmail = SchedulePolicy::nextEmailAfter(SchedulePolicy::now());
        $lastWeek = ScheduleEmail::max('week_start');

        return Inertia::render('admin/service-schedule', [
            'today' => SchedulePolicy::now()->toDateString(),
            'week' => [
                'start' => $start->toDateString(),
                'previous' => $start->subWeek()->toDateString(),
                'next' => $start->addWeek()->toDateString(),
                'days' => $this->schedule->from($start),
                'cancelled' => $services->flatMap(fn (WorshipService $service) => collect($service->skipped_dates)
                    ->filter(fn (string $date) => $date >= $start->toDateString() && $date <= $end)
                    ->map(fn (string $date) => ['service_id' => $service->id, 'name' => $service->name, 'date' => $date]))->sortBy('date')->values(),
            ],
            'services' => $services->map->only(['id', 'name', 'location', 'duration_minutes', 'active', 'rules']),
            'calendars' => Calendar::orderBy('name')->get(['id', 'name']),
            'settings' => SchedulePolicy::times() + [
                'calendar_id' => SchedulePolicy::calendar()?->id,
                'email_enabled' => SchedulePolicy::emailEnabled(),
            ],
            'hasLocation' => $jewishCalendar->location() !== null,
            'emailReady' => (bool) EmailSetting::get('from_address'),
            'email' => [
                'timezone' => ICalendar::timezone(),
                'next_at' => $nextEmail->format('Y-m-d H:i:s'),
                'next_week' => SchedulePolicy::weekEmailedOn($nextEmail)->toDateString(),
                'recipients' => $mailer->recipients()->count(),
                'unsubscribed' => ScheduleUnsubscribe::count(),
                'last' => $lastWeek ? [
                    'week' => substr($lastWeek, 0, 10),
                    'sent' => ScheduleEmail::where('week_start', $lastWeek)->where('status', ScheduleEmail::SENT)->count(),
                    'failed' => ScheduleEmail::where('week_start', $lastWeek)->where('status', ScheduleEmail::FAILED)->count(),
                ] : null,
            ],
        ]);
    }

    /** One week as a page to print and post. */
    public function print(Request $request, SettingsService $settings): View
    {
        return view('service-schedule.print', [
            'organization' => $settings->organizationName(),
            'days' => $this->schedule->from($this->week($request)),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'calendar_id' => 'required|exists:calendars,id',
            'week_starts' => 'required|integer|between:0,6',
            'email_enabled' => 'required|boolean',
            'email_day' => 'required|integer|between:0,6',
            'email_hour' => 'required|integer|between:0,23',
        ], ['calendar_id.*' => __('Choose a calendar for the service times.')]);

        SchedulePolicy::save((int) $validated['calendar_id'], (int) $validated['week_starts'], $request->boolean('email_enabled'),
            (int) $validated['email_day'], (int) $validated['email_hour']);

        return $this->rebuild(__('Service schedule settings saved.'));
    }

    /** For after the location or another Jewish calendar setting changes; otherwise a nightly run does this. */
    public function generate(): RedirectResponse
    {
        return $this->rebuild(__('The schedule was rebuilt. Dates changed by hand were kept.'));
    }

    public function store(Request $request): RedirectResponse
    {
        WorshipService::create($this->validated($request));

        return $this->rebuild(__('Service added.'));
    }

    public function update(Request $request, WorshipService $service): RedirectResponse
    {
        $service->update($this->validated($request));

        return $this->rebuild(__('Service saved. Dates changed by hand were kept.'));
    }

    public function destroy(WorshipService $service): RedirectResponse
    {
        $service->delete();

        return back()->with('success', __('Service deleted.'));
    }

    /** Cancel a service on one date. */
    public function cancel(Request $request, WorshipService $service): RedirectResponse
    {
        $date = $this->date($request);
        $event = $service->events()->where('service_date', $date)->first();

        // Deleting the event records the date.
        $event ? $event->delete() : $service->skip($date);

        return back()->with('success', __('The service was cancelled for that date.'));
    }

    /** Undo a cancellation or a change made by hand on one date. */
    public function reset(Request $request, WorshipService $service): RedirectResponse
    {
        $service->followRules($this->date($request));

        return $this->rebuild(__('That date follows the rules again.'));
    }

    private function rebuild(string $message): RedirectResponse
    {
        $missing = $this->generator->run();

        return back()->with('success', $message)->with('error', $missing
            ? __('Times that could not be worked out: :count. Check the latitude and longitude in Settings.', ['count' => $missing])
            : null);
    }

    private function week(Request $request): CarbonImmutable
    {
        $request->validate(['week' => 'nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before:2200-01-01']);

        return SchedulePolicy::weekOf($request->filled('week') ? CarbonImmutable::parse($request->input('week')) : SchedulePolicy::now());
    }

    /** Only from today: past services are history, and the schedule never changes them. */
    private function date(Request $request): string
    {
        return $request->validate(['date' => 'required|date_format:Y-m-d|after_or_equal:'.SchedulePolicy::now()->toDateString()])['date'];
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'duration_minutes' => 'nullable|integer|between:1,1440',
            'active' => 'required|boolean',
            'rules' => 'required|array|min:1|max:20',
            'rules.*.days' => 'required|array|min:1',
            'rules.*.days.*' => [Rule::in(DayTypes::ALL)],
            'rules.*.weekdays' => 'nullable|array',
            'rules.*.weekdays.*' => 'integer|between:0,6',
            'rules.*.anchor' => ['required', Rule::in(ServiceRule::ANCHORS)],
            'rules.*.time' => 'nullable|required_if:rules.*.anchor,'.ServiceRule::FIXED.'|date_format:H:i',
            'rules.*.offset' => 'nullable|integer|between:-300,300',
            'rules.*.round_to' => ['nullable', Rule::in(ServiceRule::ROUND_TO)],
            'rules.*.rounding' => ['nullable', Rule::in(ServiceRule::ROUNDING)],
        ], [
            'rules.required' => __('Add at least one time.'),
            'rules.*.days.required' => __('Choose at least one kind of day.'),
            'rules.*.time.*' => __('Enter a time.'),
            'rules.*.offset.*' => __('Enter a whole number of minutes, up to 300.'),
        ]);

        $validated['rules'] = array_map(fn (array $rule) => ServiceRule::fromArray($rule)->toArray(), array_values($validated['rules']));

        return $validated;
    }
}
