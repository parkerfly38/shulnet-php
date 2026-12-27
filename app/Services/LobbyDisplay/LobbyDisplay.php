<?php

namespace App\Services\LobbyDisplay;

use App\Models\Banner;
use App\Models\Event;
use App\Models\FundraisingCampaign;
use App\Models\Yahrzeit;
use App\Services\Events\ICalendar;
use App\Services\Fundraising\CampaignReportService;
use App\Services\HebrewCalendarService;
use App\Services\JewishCalendar\JewishCalendar;
use App\Services\PersonalDates\Occurrences;
use App\Services\SettingsService;
use App\Services\WorshipSchedule\WeeklySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * What the lobby screen shows right now. Each slide is one screenful: a long list becomes several slides, and a panel
 * with nothing to show has none. See the README for what may appear on it.
 */
class LobbyDisplay
{
    private const SCHEDULE_DAYS_PER_SLIDE = 4;

    private const YAHRZEIT_DAYS = 7;

    private const YAHRZEITS_PER_SLIDE = 8;

    private const EVENTS = 6;

    /** Upcoming events looked at to find that many, since a series is listed once. */
    private const EVENTS_SEARCHED = 100;

    /** Longer announcements are cut with an ellipsis; more can't be read from across a room. */
    private const MESSAGE_LENGTH = 700;

    public function __construct(
        private readonly JewishCalendar $calendar,
        private readonly WeeklySchedule $schedule,
        private readonly Occurrences $occurrences,
        private readonly HebrewCalendarService $hebrewDates,
        private readonly CampaignReportService $campaigns,
        private readonly SettingsService $settings,
    ) {}

    /**
     * `side` is whether today's times stay at the side. Each slide has its `panel` and what that panel's view reads.
     *
     * @return array{organization: string, currency: string, now: CarbonImmutable, today: array, side: bool, slides: list<array>}
     */
    public function content(): array
    {
        $now = CarbonImmutable::now(ICalendar::timezone());
        $today = $this->calendar->summary($now->toDateString());
        $panels = DisplayPolicy::panels();
        $side = DisplayPolicy::layout() === 'side' && $today['has_location'] && in_array('zmanim', $panels, true);

        $slides = [];
        foreach ($panels as $panel) {
            $found = match ($panel) {
                'zmanim' => $side || ! $today['has_location'] ? [] : [[]],
                'services' => $this->services($now),
                'yahrzeits' => $this->yahrzeits($now),
                'announcements' => $this->announcements(),
                'events' => $this->events($now),
                'campaigns' => $this->campaigns(),
            };
            foreach ($found as $slide) {
                $slides[] = ['panel' => $panel] + $slide;
            }
        }

        return [
            'organization' => $this->settings->organizationName(),
            'currency' => $this->settings->getCurrency(),
            'now' => $now,
            'today' => $today,
            'side' => $side,
            'slides' => $slides,
        ];
    }

    /** The coming week, without days that have no service. */
    private function services(CarbonImmutable $now): array
    {
        return collect($this->schedule->from($now->startOfDay()))
            ->filter(fn (array $day) => in_array('event', array_column($day['entries'], 'kind'), true))
            ->chunk(self::SCHEDULE_DAYS_PER_SLIDE)
            ->map(fn ($days) => ['days' => $days->values()->all()])
            ->values()->all();
    }

    /** From today, for a week, by the day each is observed. */
    private function yahrzeits(CarbonImmutable $now): array
    {
        $from = CarbonImmutable::parse($now->toDateString());
        $to = $from->addDays(self::YAHRZEIT_DAYS - 1);
        $found = [];

        foreach (Yahrzeit::query()->get(['id', 'name', 'hebrew_name', 'date_of_death', 'hebrew_day_of_death', 'hebrew_month_of_death', 'hebrew_year_of_death']) as $yahrzeit) {
            foreach ($this->occurrences->ofYahrzeit($yahrzeit, $from, $to) as $date) {
                $found[] = [
                    'name' => $yahrzeit->name,
                    'hebrew_name' => $yahrzeit->hebrew_name,
                    'date' => $date->toDateString(),
                    'hebrew_date' => $this->hebrewDates->gregorianToHebrew($date->toDateString())['formatted'],
                ];
            }
        }

        return collect($found)->sortBy([['date', 'asc'], ['name', 'asc']])
            ->chunk(self::YAHRZEITS_PER_SLIDE)
            ->map(fn ($people) => ['people' => $people->values()->all()])
            ->values()->all();
    }

    /** Banners meant for everyone. Visitors see this screen, so ones for members, students or parents stay off it. */
    private function announcements(): array
    {
        return Banner::active()->where('target_audience', 'all')->orderByDesc('start_date')->orderByDesc('id')->get()
            ->map(fn (Banner $banner) => [
                'title' => $banner->title,
                'message' => Str::limit(trim($banner->message), self::MESSAGE_LENGTH, '…'),
            ])->all();
    }

    /** The next public events. Services have their own panel, and only the next date of a series is listed. */
    private function events(CarbonImmutable $now): array
    {
        $time = $now->format('Y-m-d H:i:s');
        $events = Event::publiclyVisible()->whereNull('worship_service_id')
            ->where(fn ($query) => $query->where('event_start', '>=', $time)->orWhere('event_end', '>=', $time))
            ->orderBy('event_start')->orderBy('id')->limit(self::EVENTS_SEARCHED)->get()
            ->unique(fn (Event $event) => $event->series_id ? 'series-'.$event->series_id : 'event-'.$event->id)
            ->take(self::EVENTS)
            ->map(fn (Event $event) => [
                'name' => $event->name,
                'starts_at' => $event->event_start,
                'all_day' => (bool) $event->all_day,
                'location' => $event->location,
            ])->values()->all();

        return $events === [] ? [] : [['events' => $events]];
    }

    /** Campaigns with a public page that are taking gifts. The amount is what their public page and widget show. */
    private function campaigns(): array
    {
        return FundraisingCampaign::where('is_public', true)->where('status', 'active')->orderBy('id')->get()
            ->filter(fn (FundraisingCampaign $campaign) => $campaign->isAcceptingGifts())
            ->map(function (FundraisingCampaign $campaign) {
                $summary = $this->campaigns->summary($campaign);

                return [
                    'name' => $campaign->name,
                    'raised' => $summary['committed'],
                    'goal' => $summary['goal'],
                    'percent' => $summary['goal'] > 0 ? (int) floor($summary['committed'] / $summary['goal'] * 100) : null,
                    'donors' => $summary['donor_count'],
                ];
            })->values()->all();
    }
}
