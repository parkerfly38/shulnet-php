<?php

namespace App\Http\Controllers;

use App\Models\Calendar;
use App\Models\Event;
use App\Models\Member;
use App\Services\Calendar\CalendarVisibility;
use App\Services\Events\ICalendar;
use App\Services\PersonalDates\MemberDates;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Subscribable iCal feeds. Calendar apps fetch these again on their own schedule, so edits
 * (including to one occurrence or a whole series) reach subscribers without any action.
 *
 *  - /calendar/feeds/{slug}.ics: a public calendar's events.
 *  - /calendar/feeds/member/{token}.ics: one member's private feed: every public and members-only
 *    event, anything the member registered for, and the member's yahrzeits and personal dates.
 *    The token is the only credential, so it can be reset.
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

    public function member(string $token, MemberDates $dates)
    {
        $member = Member::where('calendar_token', $token)->firstOrFail();
        $registered = $member->rsvps()->where('status', '!=', 'cancelled')->pluck('event_id');

        $events = $this->window(Event::query()->where(fn ($q) => $q
            ->whereIn('id', Event::visibleToMembers()->select('id'))
            ->orWhereIn('id', $this->visibility->boardEventsFor($member)->select('id'))
            ->orWhereIn('id', $registered)))
            ->get();

        $name = app(SettingsService::class)->organizationName();

        $ics = $this->ical->build(
            $name,
            $events,
            fn (Event $e) => $e->isPubliclyVisible() ? route('public-calendar.event', $e) : null,
            days: $dates->between($member, ...$this->range()),
        );

        return $this->respond($ics, 'private');
    }

    /**
     * What feeds cover: three months back, eighteen months ahead.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function range(): array
    {
        $now = CarbonImmutable::now(ICalendar::timezone());

        return [$now->subMonths(3), $now->addMonths(18)];
    }

    private function window(Builder $query): Builder
    {
        [$from, $to] = $this->range();

        return $query->with('calendar')
            ->where('event_start', '>=', $from->format('Y-m-d H:i:s'))
            ->where('event_start', '<=', $to->format('Y-m-d H:i:s'))
            ->orderBy('event_start');
    }

    private function respond(string $ics, string $cache = 'public')
    {
        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="calendar.ics"',
            'Cache-Control' => $cache.', max-age=900',
        ]);
    }
}
