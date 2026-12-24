<?php

namespace App\Services\WorshipSchedule;

use App\Models\Calendar;
use App\Models\Event;
use App\Models\WorshipService;
use App\Services\JewishCalendar\HebrewDay;
use App\Services\JewishCalendar\JewishCalendar;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the calendar in line with the rules, from today on. Each service has at most one event a day.
 * Events changed by hand and dates cancelled by hand are left alone; see WorshipService for how those are recorded.
 */
class ScheduleGenerator
{
    /** How far ahead service times are put on the calendar. */
    public const DAYS_AHEAD = 91;

    public function __construct(
        private readonly JewishCalendar $calendar,
        private readonly DayTypes $dayTypes,
        private readonly SettingsService $settings,
    ) {}

    /** @return int times that couldn't be worked out: no location, or the sun doesn't get there that day */
    public function run(): int
    {
        $calendar = SchedulePolicy::calendar();

        return ! $calendar ? 0 : Cache::lock('service-schedule', 120)
            ->block(20, fn () => DB::transaction(fn () => $this->sync($calendar)));
    }

    private function sync(Calendar $calendar): int
    {
        $services = WorshipService::all();
        $location = $this->calendar->location();
        $clock = new RuleClock($this->calendar, $location, $this->settings->isIsrael());
        $today = SchedulePolicy::now()->toDateString();
        $missing = 0;

        $events = Event::whereNotNull('worship_service_id')->where('service_date', '>=', $today)->withCount('rsvps')->get()
            ->keyBy(fn (Event $event) => self::key($event->worship_service_id, $event->service_date));
        $day = HebrewDay::fromDate($today);

        for ($ahead = 0; $ahead < self::DAYS_AHEAD; $ahead++, $day = $day->addDays(1)) {
            $types = $this->dayTypes->of($day, $this->settings->isIsrael());

            foreach ($services as $service) {
                $rule = $service->active ? ServiceRule::choose($service->serviceRules(), $types, $day->weekday) : null;
                $start = $rule ? $clock->time($rule, $day) : null;
                // Candles aren't lit every day, so a candle lighting rule may rightly give nothing.
                $missing += $rule && ! $start && (! $location || $rule->anchor !== ServiceRule::CANDLES) ? 1 : 0;

                if ($start && ! $service->isSkipped($day->date())) {
                    $this->put($events->pull(self::key($service->id, $day->date())), [
                        'worship_service_id' => $service->id,
                        'service_date' => $day->date(),
                        'calendar_id' => $calendar->id,
                        'name' => $service->name,
                        'location' => $service->location,
                        'event_start' => $start->format('Y-m-d H:i:s'),
                        'event_end' => $service->duration_minutes ? $start->addMinutes($service->duration_minutes)->format('Y-m-d H:i:s') : null,
                        // Not changed by the rules, but following them again after a change by hand puts these back.
                        'description' => null,
                        'public' => 1,
                        'members_only' => 0,
                        'all_day' => 0,
                    ]);
                }
            }
        }

        // What the rules no longer give. Someone may be registered for one, so that one stays.
        foreach ($events as $event) {
            if (! $event->is_exception && $event->rsvps_count === 0) {
                $event->deleteQuietly();
            }
        }

        return $missing;
    }

    private function put(?Event $event, array $attributes): void
    {
        if (! $event) {
            Event::create($attributes);
        } elseif (! $event->is_exception) {
            // Quietly, so this doesn't count as a change by hand.
            $event->updateQuietly($attributes);
        }
    }

    private static function key(int $serviceId, string $date): string
    {
        return $serviceId.' '.substr($date, 0, 10);
    }
}
