<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\WeeklyScheduleMail;
use App\Models\Calendar;
use App\Models\Event;
use App\Models\EventRSVP;
use App\Models\Member;
use App\Models\ScheduleEmail;
use App\Models\ScheduleUnsubscribe;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorshipService;
use App\Services\WorshipSchedule\ScheduleGenerator;
use App\Services\WorshipSchedule\ScheduleMailer;
use App\Services\WorshipSchedule\SchedulePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Service times from rules, changes made by hand, and the weekly email (issue #94). March 1, 2027 is a Monday, in New York. */
class ServiceScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Calendar $calendar;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-03-01 13:00:00');
        Setting::set('site_timezone', 'America/New_York');
        Setting::set('site_latitude', '40.7128');
        Setting::set('site_longitude', '-74.0060');
        $this->calendar = Calendar::factory()->create(['name' => 'Services', 'public' => true, 'members_only' => false]);
        // Emailed Thursday at 9 for the week from Friday
        SchedulePolicy::save($this->calendar->id, 5, true, 4, 9);
    }

    private function office(): User
    {
        return User::factory()->create(['roles' => [UserRole::Admin]]);
    }

    private function fixed(string $time, array $days = ['weekday'], array $weekdays = []): array
    {
        return ['days' => $days, 'weekdays' => $weekdays, 'anchor' => 'fixed', 'time' => $time];
    }

    private function zman(string $anchor, int $offset, array $days = ['weekday'], int $roundTo = 1, string $rounding = 'nearest'): array
    {
        return ['days' => $days, 'anchor' => $anchor, 'offset' => $offset, 'round_to' => $roundTo, 'rounding' => $rounding];
    }

    private function service(string $name, array $rules, array $attributes = []): WorshipService
    {
        return WorshipService::create($attributes + ['name' => $name, 'rules' => $rules, 'active' => true]);
    }

    private function generate(): int
    {
        return app(ScheduleGenerator::class)->run();
    }

    private function mincha(): WorshipService
    {
        $service = $this->service('Mincha', [$this->zman('sunset', -15)]);
        $this->generate();

        return $service;
    }

    private function timeOn(WorshipService $service, string $date): ?string
    {
        $start = $service->events()->where('service_date', $date)->value('event_start');

        return $start ? substr($start, 0, 16) : null;
    }

    private function eventOn(WorshipService $service, string $date): Event
    {
        return $service->events()->where('service_date', $date)->firstOrFail();
    }

    private function member(string $email, array $attributes = []): Member
    {
        return Member::factory()->create($attributes + ['email' => $email, 'member_type' => 'member', 'deceased' => false]);
    }

    /**
     * Worked out by hand. Sunset is Hebcal's, for 40.7128, -74.0060 (saved December 24, 2026). ShulNET shows the minute
     * sunset falls in rather than the nearest one, so its sunset can be a minute earlier, and the rules count from that.
     * The month has Rosh Chodesh (9 and 10), the start of daylight saving time (14), Ta'anit Esther (22) and Purim (23).
     */
    private const MARCH = [
        // day => [Hebcal sunset, Shacharit, Mincha]
        1 => ['17:47', '07:00', '17:30'], 2 => ['17:48', '07:00', '17:35'], 3 => ['17:49', '07:00', '17:35'],
        4 => ['17:51', '07:00', '17:35'], 5 => ['17:52', '07:00', '17:33'], 6 => ['17:53', '09:00', '17:05'],
        7 => ['17:54', '08:00', '17:40'], 8 => ['17:55', '07:00', '17:40'], 9 => ['17:56', '06:45', '17:40'],
        10 => ['17:57', '06:45', '17:40'], 11 => ['17:58', '07:00', '17:45'], 12 => ['17:59', '07:00', '17:41'],
        13 => ['18:00', '09:00', '17:15'], 14 => ['19:02', '08:00', '18:45'], 15 => ['19:03', '07:00', '18:45'],
        16 => ['19:04', '07:00', '18:50'], 17 => ['19:05', '07:00', '18:50'], 18 => ['19:06', '07:00', '18:50'],
        19 => ['19:07', '07:00', '18:48'], 20 => ['19:08', '09:00', '18:20'], 21 => ['19:09', '08:00', '18:55'],
        22 => ['19:10', '06:40', '18:40'], 23 => ['19:11', '06:30', '18:55'], 24 => ['19:12', '07:00', '18:55'],
        25 => ['19:13', '07:00', '19:00'], 26 => ['19:14', '07:00', '18:56'], 27 => ['19:15', '09:00', '18:30'],
        28 => ['19:16', '08:00', '19:00'], 29 => ['19:17', '07:00', '19:00'], 30 => ['19:19', '07:00', '19:05'],
        31 => ['19:20', '07:00', '19:05'],
    ];

    public function test_a_month_matches_times_worked_out_by_hand(): void
    {
        $shacharit = $this->service('Shacharit', [
            $this->fixed('07:00'),
            $this->fixed('08:00', weekdays: [0]),
            $this->fixed('06:45', ['rosh_chodesh']),
            $this->fixed('06:40', ['fast']),
            $this->fixed('06:30', ['minor_holiday']),
            $this->fixed('09:00', ['shabbat', 'yom_tov']),
        ]);
        $mincha = $this->service('Mincha', [
            $this->zman('sunset', -15, ['weekday'], 5),
            $this->zman('sunset', -30, ['fast'], 5),
            $this->zman('candle_lighting', 0, ['erev']),
            $this->zman('sunset', -45, ['shabbat'], 5, 'down'),
        ]);
        $sunset = $this->service('Sunset', [$this->zman('sunset', 0, ['weekday', 'shabbat'])]);

        $this->assertSame(0, $this->generate());

        foreach (self::MARCH as $day => [$hebcal, $morning, $afternoon]) {
            $date = sprintf('2027-03-%02d', $day);
            $this->assertSame("$date $morning", $this->timeOn($shacharit, $date));
            $this->assertSame("$date $afternoon", $this->timeOn($mincha, $date));
            $this->assertEqualsWithDelta(strtotime("$date $hebcal"), strtotime($this->timeOn($sunset, $date)), 60, $date);
        }
    }

    public function test_yom_tov_and_shabbat_are_not_weekdays_and_the_eve_covers_both(): void
    {
        // Pesach begins the evening of Wednesday, April 21; Thursday and Friday are Yom Tov and Sunday is Chol HaMoed.
        $weekday = $this->service('Weekday', [$this->fixed('07:00')]);
        $festival = $this->service('Festival', [$this->fixed('09:30', ['yom_tov'])]);
        $evening = $this->service('Evening', [$this->zman('candle_lighting', 5, ['erev', 'yom_tov'])]);
        $special = $this->service('Special', [$this->fixed('08:30', ['chol_hamoed'])]);
        $this->generate();

        $on = fn (WorshipService $service) => $service->events()->whereBetween('service_date', ['2027-04-21', '2027-04-25'])
            ->orderBy('service_date')->pluck('service_date')->all();
        $this->assertSame(['2027-04-21', '2027-04-25'], $on($weekday));
        $this->assertSame(['2027-04-22', '2027-04-23'], $on($festival));
        // Friday night's candles are before sunset, Thursday night's after dark.
        $this->assertSame(['2027-04-21', '2027-04-22', '2027-04-23'], $on($evening));
        $this->assertGreaterThan('2027-04-22 20:20', $this->timeOn($evening, '2027-04-22'));
        $this->assertLessThan('2027-04-23 19:45', $this->timeOn($evening, '2027-04-23'));
        $this->assertSame(['2027-04-25'], $on($special));

        Setting::set('jewish_calendar_location', 'israel');
        $this->generate();
        $this->assertSame(['2027-04-22'], $on($festival));
    }

    public function test_events_go_on_the_chosen_calendar_from_today_and_running_again_adds_none(): void
    {
        $service = $this->service('Mincha', [$this->zman('sunset', -15)], ['location' => 'Chapel', 'duration_minutes' => 20]);
        $this->generate();
        $count = $service->events()->count();
        $event = $this->eventOn($service, '2027-03-01');

        $this->assertSame([$this->calendar->id, 'Mincha', 'Chapel', '2027-03-01 17:32:00', '2027-03-01 17:52:00'],
            [$event->calendar_id, $event->name, $event->location, $event->event_start, $event->event_end]);
        $this->assertTrue($event->isPubliclyVisible());
        $this->assertSame('2027-03-01', $service->events()->min('service_date'));

        $this->generate();
        $this->assertSame($count, $service->events()->count());

        // The next day's run adds a day and keeps the one that passed.
        $this->travelTo('2027-03-02 13:00:00');
        $this->artisan('services:generate')->assertSuccessful();
        $this->assertNotNull($this->timeOn($service, '2027-03-01'));
        $this->assertNotNull($this->timeOn($service, '2027-05-31'));
    }

    public function test_changes_made_by_hand_survive_regeneration(): void
    {
        $service = $this->mincha();

        // Edited on the event page, edited through the API, and deleted.
        $this->actingAs($this->office())->put('/admin/events/'.$this->eventOn($service, '2027-03-02')->id, [
            'calendar_id' => $this->calendar->id, 'title' => 'Mincha and siyum', 'start_date' => '2027-03-02', 'start_time' => '18:10', 'public' => true,
        ])->assertRedirect();
        $this->eventOn($service, '2027-03-03')->update(['event_start' => '2027-03-03 13:30:00']);
        $this->eventOn($service, '2027-03-04')->delete();

        // Nothing about the rules now fits those dates.
        $service->update(['rules' => [$this->fixed('14:00', ['fast'])]]);
        $this->generate();
        $service->update(['name' => 'Early Mincha', 'rules' => [$this->fixed('14:00')]]);
        $this->generate();

        $this->assertSame('2027-03-02 18:10', $this->timeOn($service, '2027-03-02'));
        $this->assertSame('Mincha and siyum', $this->eventOn($service, '2027-03-02')->name);
        $this->assertSame('2027-03-03 13:30', $this->timeOn($service, '2027-03-03'));
        $this->assertNull($this->timeOn($service, '2027-03-04'));
        $this->assertSame('2027-03-08 14:00', $this->timeOn($service, '2027-03-08'));
        $this->assertSame('Early Mincha', $this->eventOn($service, '2027-03-08')->name);
    }

    public function test_saving_a_changed_date_again_keeps_it_changed(): void
    {
        $service = $this->mincha();
        $form = ['calendar_id' => $this->calendar->id, 'title' => 'Mincha', 'start_date' => '2027-03-02', 'start_time' => '18:10', 'public' => true];
        $url = '/admin/events/'.$this->eventOn($service, '2027-03-02')->id;

        $this->actingAs($this->office())->put($url, $form)->assertRedirect();
        $this->put($url, $form)->assertRedirect();
        $this->generate();

        $this->assertSame('2027-03-02 18:10', $this->timeOn($service, '2027-03-02'));
    }

    public function test_a_date_can_be_cancelled_and_put_back_from_the_page(): void
    {
        $service = $this->mincha();
        $this->actingAs($this->office());
        $url = "/admin/service-schedule/services/{$service->id}";

        $this->post("$url/cancel", ['date' => '2027-03-02'])->assertSessionHasNoErrors();
        $this->generate();
        $this->assertNull($this->timeOn($service, '2027-03-02'));
        $this->get('/admin/service-schedule')->assertInertia(fn (Assert $page) => $page
            ->where('week.start', '2027-02-26')
            ->where('week.cancelled', [['service_id' => $service->id, 'name' => 'Mincha', 'date' => '2027-03-02']]));

        $this->post("$url/reset", ['date' => '2027-03-02'])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-02 17:33', $this->timeOn($service, '2027-03-02'));

        $this->eventOn($service, '2027-03-03')->update(['name' => 'Other', 'description' => 'Note', 'public' => false]);
        $this->post("$url/reset", ['date' => '2027-03-03'])->assertSessionHasNoErrors();
        $event = $this->eventOn($service, '2027-03-03');
        $this->assertSame(['Mincha', null, true, false], [$event->name, $event->description, (bool) $event->public, $event->is_exception]);

        $this->post("$url/cancel", ['date' => '2027-02-28'])->assertSessionHasErrors('date');
    }

    public function test_dropped_dates_go_unless_someone_is_registered(): void
    {
        $service = $this->mincha();
        EventRSVP::create(['event_id' => $this->eventOn($service, '2027-03-02')->id, 'name' => 'Sarah', 'email' => 'sarah@example.com', 'guests' => 0, 'quantity' => 1, 'status' => 'confirmed']);

        $service->update(['active' => false]);
        $this->generate();

        $this->assertSame(['2027-03-02'], $service->events()->pluck('service_date')->all());
    }

    public function test_deleting_a_service_clears_its_coming_dates_and_keeps_past_ones(): void
    {
        $service = $this->mincha();
        $this->eventOn($service, '2027-03-08')->update(['name' => 'Changed']);
        $this->travelTo('2027-03-03 13:00:00');

        $this->actingAs($this->office())->delete("/admin/service-schedule/services/{$service->id}")->assertSessionHas('success');

        $this->assertSame(['2027-03-01', '2027-03-02'], Event::orderBy('event_start')->pluck('event_start')->map(fn ($d) => substr($d, 0, 10))->all());
        $this->assertSame(0, WorshipService::count());
    }

    public function test_without_coordinates_only_fixed_times_are_made(): void
    {
        Setting::set('site_latitude', '');
        $fixed = $this->service('Shacharit', [$this->fixed('07:00')]);
        $zman = $this->service('Mincha', [$this->zman('sunset', -15)]);

        $this->assertGreaterThan(0, $this->generate());
        $this->assertSame('2027-03-01 07:00', $this->timeOn($fixed, '2027-03-01'));
        $this->assertSame(0, $zman->events()->count());
    }

    public function test_the_office_adds_and_edits_services_on_the_page(): void
    {
        $this->actingAs($this->office())->post('/admin/service-schedule/services', [
            'name' => 'Mincha', 'location' => null, 'duration_minutes' => 20, 'active' => true, 'rules' => [$this->zman('sunset', -15)],
        ])->assertSessionHasNoErrors();
        $service = WorshipService::sole();
        $this->assertSame('2027-03-01 17:32', $this->timeOn($service, '2027-03-01'));

        $this->put("/admin/service-schedule/services/{$service->id}", [
            'name' => 'Mincha', 'active' => true, 'rules' => [$this->fixed('13:30')],
        ])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-01 13:30', $this->timeOn($service, '2027-03-01'));

        $this->post('/admin/service-schedule/services', ['name' => 'Bad', 'active' => true, 'rules' => [
            $this->fixed(''), ['days' => [], 'anchor' => 'sunset'], ['days' => ['weekday'], 'anchor' => 'moonrise'],
        ]])->assertSessionHasErrors(['rules.0.time', 'rules.1.days', 'rules.2.anchor']);
        $this->get('/admin/service-schedule')->assertInertia(fn (Assert $page) => $page->component('admin/service-schedule')
            ->has('services', 1)->has('week.days', 7)->where('settings.calendar_id', $this->calendar->id));
    }

    public function test_only_staff_with_the_events_permission_get_in(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Teacher]]))->get('/admin/service-schedule')->assertForbidden();
    }

    public function test_the_printed_week_shows_services_one_off_events_and_the_parsha(): void
    {
        $this->mincha();
        Event::factory()->create(['calendar_id' => $this->calendar->id, 'name' => 'Megillah class', 'event_start' => '2027-03-07 10:00:00', 'event_end' => null, 'public' => true]);
        Event::factory()->create(['calendar_id' => $this->calendar->id, 'name' => 'Unlisted', 'event_start' => '2027-03-07 11:00:00', 'event_end' => null, 'public' => false]);

        $this->actingAs($this->office())->get('/admin/service-schedule/print?week=2027-03-09')->assertOk()
            ->assertSeeInOrder(['Friday, March 5', 'Candle lighting', '5:33 PM', 'Saturday, March 6', 'Vayakhel', '6:3', 'Sunday, March 7',
                'Megillah class', '10:00 AM', 'Mincha', '5:38 PM', 'Tuesday, March 9', 'Rosh Chodesh Adar II'])
            ->assertDontSee('Unlisted')->assertDontSee('Friday, March 12');
    }

    public function test_candle_lighting_and_havdalah_are_listed_in_time_order(): void
    {
        $this->service('Mincha', [$this->fixed('13:30', ['weekday', 'shabbat'])]);
        $this->service('Maariv', [$this->fixed('18:00', ['erev']), $this->fixed('19:00', ['shabbat'])]);
        $this->generate();

        $this->actingAs($this->office())->get('/admin/service-schedule/print?week=2027-03-05')->assertSeeInOrder([
            'Friday, March 5', 'Mincha', '1:30 PM', 'Candle lighting', '5:33 PM', 'Maariv', '6:00 PM',
            'Saturday, March 6', 'Mincha', 'Havdalah', 'Maariv', '7:00 PM',
        ]);
    }

    public function test_the_week_is_emailed_once_at_the_chosen_day_and_hour(): void
    {
        $this->mincha();
        $this->member('david@example.com');
        $this->member('David@example.com ', ['first_name' => 'Ruth']);
        $this->member('gone@example.com', ['deceased' => true]);
        $this->member('contact@example.com', ['member_type' => 'contact']);
        $this->member('stop@example.com');
        ScheduleUnsubscribe::unsubscribe('stop@example.com');

        // 8:59 on Thursday in New York
        $this->travelTo('2027-03-04 13:59:00');
        $this->artisan('services:email-schedule')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo('2027-03-04 14:00:00');
        $this->artisan('services:email-schedule')->assertSuccessful();
        $this->artisan('services:email-schedule')->assertSuccessful();
        Mail::assertSentCount(1);
        Mail::assertSent(WeeklyScheduleMail::class, fn (WeeklyScheduleMail $mail) => $mail->hasTo('david@example.com')
            && $mail->days[0]['date'] === '2027-03-05' && str_contains($mail->render(), '5:38 PM') && str_contains($mail->envelope()->subject, 'March 5 to March 11'));

        $this->travelTo('2027-03-11 14:00:00');
        $this->artisan('services:email-schedule')->assertSuccessful();
        Mail::assertSentCount(2);
        $this->assertSame(['2027-03-05', '2027-03-12'], ScheduleEmail::orderBy('week_start')->pluck('week_start')->all());
    }

    public function test_the_email_is_scheduled_hourly_and_waits_for_the_next_time_after_being_turned_on(): void
    {
        $this->mincha();
        $this->member('david@example.com');
        $this->artisan('schedule:list')->expectsOutputToContain('services:email-schedule')->assertSuccessful();

        // Turned on an hour after this week's time
        $this->travelTo('2027-03-04 15:00:00');
        SchedulePolicy::save($this->calendar->id, 5, false, 4, 9);
        SchedulePolicy::save($this->calendar->id, 5, true, 4, 9);
        $this->artisan('services:email-schedule')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo('2027-03-11 14:00:00');
        $this->artisan('services:email-schedule')->assertSuccessful();
        Mail::assertSentCount(1);
    }

    public function test_an_email_missed_by_more_than_a_day_or_turned_off_or_empty_is_not_sent(): void
    {
        $this->member('david@example.com');
        $this->travelTo('2027-03-04 14:00:00');
        $this->artisan('services:email-schedule')->assertSuccessful(); // no services that week
        $this->mincha();

        $this->travelTo('2027-03-05 14:00:00');
        $this->artisan('services:email-schedule')->assertSuccessful();

        SchedulePolicy::save($this->calendar->id, 5, false, 4, 9);
        $this->travelTo('2027-03-11 14:00:00');
        $this->artisan('services:email-schedule')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_a_failed_email_is_tried_again(): void
    {
        $this->mincha();
        $this->member('david@example.com');
        ScheduleEmail::create(['week_start' => '2027-03-05', 'email' => 'david@example.com', 'status' => ScheduleEmail::FAILED, 'error' => 'Timed out']);

        $this->travelTo('2027-03-04 15:00:00');
        $this->artisan('services:email-schedule')->assertSuccessful();

        Mail::assertSentCount(1);
        $this->assertSame([ScheduleEmail::SENT, null], [ScheduleEmail::sole()->status, ScheduleEmail::sole()->error]);
    }

    public function test_members_can_unsubscribe_and_come_back(): void
    {
        $this->member('david@example.com');
        $url = ScheduleUnsubscribe::url('david@example.com');
        $recipients = fn () => app(ScheduleMailer::class)->recipients()->all();

        $this->get($url)->assertOk()->assertSee('david@example.com');
        $this->assertSame(['david@example.com'], $recipients());
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertSame([], $recipients());
        $this->post("$url/resubscribe")->assertOk();
        $this->assertSame(['david@example.com'], $recipients());
        $this->get('/service-schedule/unsubscribe/nonsense')->assertNotFound();
    }
}
