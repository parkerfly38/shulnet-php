<?php

namespace Database\Seeders;

use App\Models\Board;
use App\Models\Calendar;
use App\Models\EventSeries;
use App\Services\Events\EventSeriesService;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

/** Recurring events, one of them on a board's private calendar. */
class EventSeriesSeeder extends Seeder
{
    public function run(EventSeriesService $service): void
    {
        if (EventSeries::exists()) {
            return;
        }

        $community = Calendar::firstOrCreate(['name' => 'Community Events'], ['public' => true, 'members_only' => false]);
        $community->update(['description' => $community->description ?? 'Classes, meals and programs open to everyone.']);

        $class = $service->create($this->event($community, 'Lunch and Learn', now()->next(CarbonInterface::TUESDAY)->setTime(12, 0), 60, [
            'description' => 'A weekly class on the Torah portion. Bring your own lunch.',
            'location' => 'Library',
        ]), ['frequency' => 'weekly', 'by_day' => ['TU'], 'count' => 12]);

        // One meeting moved to another room, and one called off.
        [, , $moved, , $cancelled] = $class->events()->get()->all();
        $service->updateOccurrence($moved, ['location' => 'Social Hall', 'tagline' => 'This week in the Social Hall']);
        $service->deleteOccurrence($cancelled);

        $service->create($this->event($community, 'Rosh Chodesh Circle', now()->addMonthNoOverflow()->firstOfMonth(CarbonInterface::SUNDAY)->setTime(19, 0), 90, [
            'description' => 'Study and song on the first Sunday of the month. For members.',
            'location' => 'Library',
            'members_only' => true,
        ]), ['frequency' => 'monthly', 'monthly_mode' => 'weekday', 'count' => 6]);

        $board = Board::firstOrCreate(['name' => 'Board of Directors'], ['description' => 'Provides governance and strategic oversight.']);
        // A board calendar can be neither public nor members-only: only the board sees it.
        $boardCalendar = Calendar::firstOrCreate(
            ['name' => 'Board of Directors Calendar'],
            ['description' => 'Meetings and deadlines for board members.', 'public' => false, 'members_only' => false, 'board_id' => $board->id]
        );
        $service->create($this->event($boardCalendar, 'Monthly Board Meeting', now()->addMonthNoOverflow()->firstOfMonth(CarbonInterface::WEDNESDAY)->setTime(19, 30), 120, [
            'description' => 'Regular monthly meeting of the board.',
            'location' => 'Conference Room',
        ]), ['frequency' => 'monthly', 'monthly_mode' => 'weekday', 'count' => 6]);
    }

    private function event(Calendar $calendar, string $name, CarbonInterface $start, int $minutes, array $attributes): array
    {
        return $attributes + [
            'calendar_id' => $calendar->id,
            'name' => $name,
            'event_start' => $start->format('Y-m-d H:i:s'),
            'event_end' => $start->copy()->addMinutes($minutes)->format('Y-m-d H:i:s'),
            'public' => true,
            'members_only' => false,
            'registration_required' => false,
            'all_day' => false,
            'online' => false,
        ];
    }
}
