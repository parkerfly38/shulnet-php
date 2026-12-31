<?php

namespace Database\Seeders;

use App\Models\BookableResource;
use App\Services\Bookings\Availability;
use App\Services\Bookings\Bookings;
use Carbon\CarbonInterface;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/** Rooms and a Torah scroll to book, with bookings past and coming in every status. */
class BookingSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(Bookings $bookings): void
    {
        if (BookableResource::exists()) {
            return;
        }

        $rental = $this->account('4800')->id;
        // Sunday to Thursday, and Friday morning; closed on Shabbat.
        $hours = array_fill(0, 5, ['from' => '09:00', 'to' => '22:00']) + [5 => ['from' => '09:00', 'to' => '13:00']];

        $hall = BookableResource::create([
            'name' => 'Social Hall', 'kind' => 'room', 'description' => 'Seats 120 at tables. Kosher kitchen next door.', 'weekly_hours' => $hours,
            'notice_days' => 7, 'advance_days' => 180, 'max_hours' => 8, 'buffer_minutes' => 60, 'fee' => 250, 'gl_account_id' => $rental,
        ]);
        $library = BookableResource::create([
            'name' => 'Library', 'kind' => 'room', 'description' => 'A quiet room for up to 15 people.', 'weekly_hours' => $hours,
            'notice_days' => 1, 'advance_days' => 90, 'max_hours' => 3,
        ]);
        $scroll = BookableResource::create([
            'name' => 'Travel Torah Scroll', 'kind' => 'item', 'description' => 'A light scroll for services away from the synagogue, with its case.',
            'weekly_hours' => $hours, 'notice_days' => 3, 'advance_days' => 365, 'allows_overnight' => true,
        ]);

        [$portalMember, $second, $third, $fourth] = $this->demoMembers(4)->all();
        $sunday = Availability::now()->startOfDay()->addWeeks(2)->next(CarbonInterface::SUNDAY);

        $past = $bookings->book($hall, $third, $this->time($sunday->subWeeks(7), '13:00', '17:00', 'Fiftieth anniversary party'), 250);
        $this->pay($past->invoice()->firstOrFail(), 'check', now()->subWeeks(5), 'DEMO-HALL-CHECK');

        $bookings->book($hall, null, $this->time($sunday, '09:00', '12:00', 'Religious school open house'), 0);
        $approved = $bookings->request($hall, $portalMember, $this->time($sunday->addWeek(), '12:00', '16:00', 'Rachel\'s birthday party'));
        $bookings->approve($approved, 200, 'Member discount applied. Please leave the kitchen as you found it.');
        $bookings->request($hall, $second, $this->time($sunday->addWeeks(2), '17:00', '21:00', 'Engagement party') + ['notes' => 'About 80 guests. We will need the kitchen.']);
        $declined = $bookings->request($hall, $fourth, $this->time($sunday->addWeeks(3), '10:00', '14:00', 'Yard sale'));
        $bookings->decline($declined, 'The hall will be closed that day for floor repairs.');

        $study = $bookings->request($library, $portalMember, $this->time($sunday->addDays(3), '19:00', '21:00', 'Study group'));
        $bookings->approve($study, 0);
        $cancelled = $bookings->request($library, $second, $this->time($sunday->addDays(4), '18:00', '19:00', 'Book club'));
        $bookings->cancel($cancelled);

        $bookings->request($scroll, $third, [
            'title' => 'Bar mitzvah at a family retreat',
            'starts_at' => $sunday->addDays(4)->setTime(10, 0)->toDateTimeString(),
            'ends_at' => $sunday->addWeek()->setTime(18, 0)->toDateTimeString(),
        ]);
    }

    /** @return array{title: string, starts_at: string, ends_at: string} */
    private function time(CarbonInterface $day, string $from, string $to, string $title): array
    {
        return ['title' => $title, 'starts_at' => "{$day->toDateString()} {$from}", 'ends_at' => "{$day->toDateString()} {$to}"];
    }
}
