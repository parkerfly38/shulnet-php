<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalDateRequest;
use App\Models\Member;
use App\Models\PersonalEvent;
use App\Models\Yahrzeit;
use App\Services\PersonalDates\MemberDates;
use App\Services\PersonalDates\Occurrences;
use App\Services\PersonalDates\PersonalDateRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Birthdays, anniversaries and yahrzeits members add for themselves. See App\Services\PersonalDates\README.md. */
class PersonalDateController extends Controller
{
    public function __construct(private readonly MemberDates $dates, private readonly Occurrences $occurrences) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if (! $member = $request->user()->member) {
            return redirect()->route('dashboard')->with('error', __('No member profile found.'));
        }

        $dates = $member->personalEvents()->get()->map(fn (PersonalEvent $event) => $this->event($event))
            ->concat($this->dates->yahrzeits($member)->map(fn (Yahrzeit $yahrzeit) => $this->yahrzeit($yahrzeit)))
            ->sortBy(fn (array $date) => $date['next'] ?? '9999')
            ->values();

        return Inertia::render('member/my-dates', [
            'dates' => $dates,
            'hebrewMonths' => PersonalDateRules::hebrewMonths(),
        ]);
    }

    public function store(PersonalDateRequest $request): RedirectResponse
    {
        $this->dates->add($request->user()->member, $request->validated());

        return back()->with('success', $request->validated('type') === 'yahrzeit'
            ? __('Yahrzeit added to your calendar and sent to the office for review.')
            : __('Date added to your calendar.'));
    }

    public function updateEvent(PersonalDateRequest $request, int $id): RedirectResponse
    {
        $request->user()->member->personalEvents()->findOrFail($id)->update($request->validated() + ['year' => null]);

        return back()->with('success', __('Date saved.'));
    }

    public function destroyEvent(Request $request, int $id): RedirectResponse
    {
        $this->member($request)->personalEvents()->findOrFail($id)->delete();

        return back()->with('success', __('Date deleted.'));
    }

    public function updateYahrzeit(PersonalDateRequest $request, int $id): RedirectResponse
    {
        $this->dates->updateYahrzeit($request->user()->member, $id, $request->validated());

        return back()->with('success', __('Yahrzeit saved and sent to the office for review.'));
    }

    public function destroyYahrzeit(Request $request, int $id): RedirectResponse
    {
        $this->member($request)->unofficialYahrzeits()->findOrFail($id)->delete();

        return back()->with('success', __('Date deleted.'));
    }

    private function member(Request $request): Member
    {
        return $request->user()->member ?? abort(403);
    }

    /** @return array<string, mixed> */
    private function event(PersonalEvent $event): array
    {
        return $event->only(['id', 'type', 'name', 'calendar', 'day', 'month', 'year']) + [
            'hebrew_name' => null,
            'relationship' => null,
            'notes' => null,
            'status' => null,
            'next' => $this->occurrences->next($event)?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function yahrzeit(Yahrzeit $yahrzeit): array
    {
        $civil = $yahrzeit->date_of_death;

        return $yahrzeit->only(['id', 'name', 'hebrew_name', 'notes']) + [
            'type' => 'yahrzeit',
            'relationship' => $yahrzeit->pivot->relationship,
            'calendar' => $civil ? 'gregorian' : 'hebrew',
            'day' => $civil ? $civil->day : $yahrzeit->hebrew_day_of_death,
            'month' => $civil ? (string) $civil->month : $yahrzeit->hebrew_month_of_death,
            'year' => $civil ? $civil->year : $yahrzeit->hebrew_year_of_death,
            'status' => $yahrzeit->review_status,
            'next' => $this->occurrences->next($yahrzeit)?->toDateString(),
        ];
    }
}
