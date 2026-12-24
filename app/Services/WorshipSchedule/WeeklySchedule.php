<?php

namespace App\Services\WorshipSchedule;

use App\Models\Event;
use App\Services\JewishCalendar\JewishCalendar;
use Carbon\CarbonImmutable;

/**
 * Seven days of service times with their holidays, parsha and candle lighting: what the email, the printed sheet and
 * the admin page show, and what a lobby display would. It is everything listed on the schedule's calendar, so a one-off
 * event added there is included.
 */
class WeeklySchedule
{
    public const DAYS = 7;

    public function __construct(private readonly JewishCalendar $calendar) {}

    /**
     * Entries are in time order. Their `kind` is "event", "candle_lighting" or "havdalah"; only events have more than a
     * time. Times are wall-clock times at the synagogue ("Y-m-d H:i:s"), or null for an all-day event.
     *
     * @return list<array{date: string, hebrew_date: string, holidays: array, parsha: ?array, entries: list<array>}>
     */
    public function from(CarbonImmutable $start): array
    {
        $calendar = SchedulePolicy::calendar();
        $end = $start->addDays(self::DAYS - 1);

        $events = ! $calendar ? collect() : Event::where('calendar_id', $calendar->id)->where('public', true)
            ->whereBetween('event_start', [$start->format('Y-m-d 00:00:00'), $end->format('Y-m-d 23:59:59')])
            ->orderBy('event_start')->orderBy('name')->get()
            ->groupBy(fn (Event $event) => $event->startsAt()->toDateString());

        return array_map(function (int $n) use ($start, $events) {
            $date = $start->addDays($n)->toDateString();
            $day = $this->calendar->summary($date);

            return [
                'date' => $date,
                'hebrew_date' => $day['hebrew_date'],
                'holidays' => $day['holidays'],
                'parsha' => $day['shabbat']['date'] === $date ? $day['shabbat']['parsha'] : null,
                'entries' => $events->get($date, collect())->map(fn (Event $event) => [
                    'kind' => 'event',
                    'event_id' => $event->id,
                    'name' => $event->name,
                    'starts_at' => $event->all_day ? null : $event->event_start,
                    'location' => $event->location,
                    'service_id' => $event->worship_service_id,
                    'service_date' => $event->service_date,
                    'changed' => $event->worship_service_id !== null && $event->is_exception,
                ])->concat(collect(['candle_lighting', 'havdalah'])->filter(fn (string $kind) => $day[$kind] !== null)
                    // Without its UTC offset, an ISO 8601 time is the synagogue's clock time.
                    ->map(fn (string $kind) => ['kind' => $kind, 'starts_at' => str_replace('T', ' ', substr($day[$kind], 0, 19))]))
                    ->sortBy('starts_at')->values()->all(),
            ];
        }, range(0, self::DAYS - 1));
    }
}
