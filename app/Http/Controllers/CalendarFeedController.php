<?php

namespace App\Http\Controllers;

use App\Models\Calendar;
use App\Models\Event;
use App\Models\Member;
use App\Services\Calendar\CalendarVisibility;
use App\Services\Events\ICalendar;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Subscribable iCal feeds. Calendar apps fetch these again on their own schedule, so edits
 * (including to one occurrence or a whole series) reach subscribers without any action.
 *
 *  - /calendar/feeds/{slug}.ics: a public calendar's events.
 *  - /calendar/feeds/member/{token}.ics: one member's private feed: every public and members-only
 *    event, plus anything the member registered for. The token is the only credential, so it can be reset.
 */
class CalendarFeedController extends Controller
{
    public function __construct(
        private readonly ICalendar $ical,
        private readonly CalendarVisibility $visibility,
    ) {}

    public function calendar(string $slug)
    {
        $calendar = Calendar::publiclyVisible()->whereNull('board_id')->where('slug', $slug)->firstOrFail();

        $events = $this->window(Event::publiclyVisible()->where('calendar_id', $calendar->id))->get();

        return $this->respond($this->ical->build($calendar->name, $events, fn (Event $e) => route('public-calendar.event', $e), $calendar->description));
    }

    public function member(string $token)
    {
        $member = Member::where('calendar_token', $token)->firstOrFail();
        $registered = $member->rsvps()->where('status', '!=', 'cancelled')->pluck('event_id');

        $events = $this->window(Event::query()->where(fn ($q) => $q
            ->whereIn('id', Event::visibleToMembers()->select('id'))
            ->orWhereIn('id', $this->visibility->boardEventsFor($member)->select('id'))
            ->orWhereIn('id', $registered)))
            ->get();

        $name = app(SettingsService::class)->organizationName();

        return $this->respond($this->ical->build($name, $events, fn (Event $e) => $e->isPubliclyVisible() ? route('public-calendar.event', $e) : null));
    }

    /** Recent and upcoming events: three months back, eighteen months ahead. */
    private function window(Builder $query): Builder
    {
        $now = now(ICalendar::timezone());

        return $query->with('calendar')
            ->where('event_start', '>=', $now->copy()->subMonths(3)->format('Y-m-d H:i:s'))
            ->where('event_start', '<=', $now->copy()->addMonths(18)->format('Y-m-d H:i:s'))
            ->orderBy('event_start');
    }

    private function respond(string $ics)
    {
        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="calendar.ics"',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }
}
