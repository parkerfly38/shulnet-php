<?php

namespace Database\Seeders;

use App\Models\Calendar;
use App\Models\Setting;
use App\Models\WorshipService;
use App\Services\WorshipSchedule\ScheduleGenerator;
use App\Services\WorshipSchedule\SchedulePolicy;
use App\Services\WorshipSchedule\ServiceRule;
use Illuminate\Database\Seeder;

/**
 * Regular services whose times follow the sun and the Jewish calendar, with their events for the coming weeks.
 * The weekly schedule email stays off.
 */
class ServiceScheduleSeeder extends Seeder
{
    /** Bangor, Maine, where the demo events are. */
    private const LOCATION = ['site_latitude' => '44.8016', 'site_longitude' => '-68.7712'];

    public function run(): void
    {
        if (WorshipService::exists()) {
            return;
        }

        foreach (self::LOCATION as $key => $value) {
            if (blank(Setting::where('key', $key)->value('value'))) {
                Setting::set($key, $value);
            }
        }

        if (! SchedulePolicy::calendar()) {
            $calendar = Calendar::firstOrCreate(
                ['name' => 'Service Times'],
                ['description' => 'Daily, Shabbat and holiday services.', 'public' => true, 'members_only' => false]
            );
            SchedulePolicy::save($calendar->id, weekStarts: 5, emailEnabled: false, emailDay: 4, emailHour: 9);
        }

        $this->service('Shacharit', 60, [
            $this->at('07:00', ['weekday']),
            $this->at('08:30', ['weekday'], [0]),
            $this->at('06:45', ['rosh_chodesh', 'fast', 'chol_hamoed']),
            $this->at('09:30', ['shabbat', 'yom_tov']),
        ]);
        $this->service('Mincha and Maariv', 45, [
            $this->from('sunset', -15, ['weekday']),
            $this->from('sunset', -30, ['shabbat', 'yom_tov']),
        ]);
        $this->service('Kabbalat Shabbat', 60, [
            // Only Fridays; the eve of a weekday holiday has Mincha as usual.
            $this->from(ServiceRule::CANDLES, 0, ['erev'], [5]),
        ]);

        app(ScheduleGenerator::class)->run();
    }

    private function service(string $name, int $minutes, array $rules): void
    {
        WorshipService::create([
            'name' => $name,
            'location' => 'Main Sanctuary',
            'duration_minutes' => $minutes,
            'active' => true,
            'rules' => array_map(fn (array $rule) => ServiceRule::fromArray($rule)->toArray(), $rules),
        ]);
    }

    private function at(string $time, array $days, array $weekdays = []): array
    {
        return ['days' => $days, 'weekdays' => $weekdays, 'anchor' => ServiceRule::FIXED, 'time' => $time];
    }

    private function from(string $anchor, int $offset, array $days, array $weekdays = []): array
    {
        return ['days' => $days, 'weekdays' => $weekdays, 'anchor' => $anchor, 'offset' => $offset, 'round_to' => 5, 'rounding' => 'down'];
    }
}
