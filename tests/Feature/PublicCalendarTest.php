<?php

namespace Tests\Feature;

use App\Exports\EventRSVPExport;
use App\Models\Calendar;
use App\Models\Donor;
use App\Models\Event;
use App\Models\EventRSVP;
use App\Models\EventSeries;
use App\Models\EventTicketType;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use App\Services\Events\ICalendar;
use App\Services\Events\Recurrence;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00:00');
        Setting::set('site_timezone', 'America/New_York');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function calendar(array $attributes = []): Calendar
    {
        return Calendar::create($attributes + ['name' => 'Community', 'public' => true, 'members_only' => false]);
    }

    private function event(Calendar $calendar, array $attributes = []): Event
    {
        return Event::create($attributes + [
            'calendar_id' => $calendar->id,
            'name' => 'Purim Carnival',
            'event_start' => '2027-03-10 18:00:00',
            'event_end' => '2027-03-10 20:00:00',
            'public' => true,
            'members_only' => false,
            'online' => false,
            'all_day' => false,
        ]);
    }

    private function memberUser(): User
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        return $user->refresh();
    }

    // --- Visibility -----------------------------------------------------------------------

    public function test_anonymous_visitors_see_only_public_calendars_and_events(): void
    {
        $public = $this->calendar();
        $membersCal = $this->calendar(['name' => 'Members', 'members_only' => true]);
        $private = $this->calendar(['name' => 'Staff', 'public' => false]);

        $shown = $this->event($public);
        $membersOnlyEvent = $this->event($public, ['name' => 'Board dinner', 'members_only' => true]);
        $unlisted = $this->event($public, ['name' => 'Unlisted', 'public' => false]);
        $onMembersCal = $this->event($membersCal, ['name' => 'Member shiur']);
        $onPrivate = $this->event($private, ['name' => 'Staff meeting']);

        $this->get('/calendar?month=2027-03')->assertOk()->assertInertia(fn ($page) => $page
            ->component('calendar/index')
            ->has('calendars', 1)
            ->where('calendars.0.slug', 'community')
            ->has('monthEvents', 1)
            ->where('monthEvents.0.name', 'Purim Carnival')
            ->has('upcoming', 1));

        $this->get("/calendar/events/{$shown->id}")->assertOk();
        foreach ([$membersOnlyEvent, $unlisted, $onMembersCal, $onPrivate] as $hidden) {
            $this->get("/calendar/events/{$hidden->id}")->assertNotFound();
        }

        $this->get('/calendar?calendar=members')->assertNotFound();
        $this->get('/calendar/widget')->assertOk()->assertSee('Purim Carnival')->assertDontSee('Board dinner')->assertDontSee('Member shiur');
    }

    public function test_members_also_see_members_only_calendars_and_events(): void
    {
        $public = $this->calendar();
        $membersCal = $this->calendar(['name' => 'Members', 'members_only' => true]);
        $this->event($public, ['name' => 'Board dinner', 'members_only' => true]);
        $shiur = $this->event($membersCal, ['name' => 'Member shiur']);
        $this->event($this->calendar(['name' => 'Staff', 'public' => false]), ['name' => 'Staff meeting']);

        $this->actingAs($this->memberUser())
            ->get('/calendar?month=2027-03')
            ->assertInertia(fn ($page) => $page->has('calendars', 2)->has('monthEvents', 2));

        $this->get("/calendar/events/{$shiur->id}")->assertOk()->assertInertia(fn ($page) => $page->where('registration.guests_allowed', false));
    }

    // --- iCal feeds -----------------------------------------------------------------------

    public function test_public_feed_is_valid_ical_and_follows_edits(): void
    {
        $calendar = $this->calendar(['description' => 'Everything, open to all']);
        $event = $this->event($calendar, [
            'description' => str_repeat('Costumes, hamantaschen; and a long line for folding. ', 4),
            'location' => 'Social Hall, 1 Main St',
        ]);
        $this->event($calendar, ['name' => 'Secret', 'members_only' => true]);
        $this->event($calendar, ['name' => 'Seder', 'all_day' => true, 'event_start' => '2027-04-21 00:00:00', 'event_end' => '2027-04-22 23:59:00']);

        $response = $this->get('/calendar/feeds/community.ics')->assertOk();
        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $ics = $response->getContent();

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        $this->assertSame(2, substr_count($ics, 'BEGIN:VEVENT'));
        $this->assertStringNotContainsString('Secret', $ics);
        // 6pm in New York on 10 March (EST, UTC-5) is 23:00 UTC.
        $this->assertStringContainsString("DTSTART:20270310T230000Z\r\n", $ics);
        $this->assertStringContainsString("DTEND:20270311T010000Z\r\n", $ics);
        // All-day events use DATE values; DTEND is the day after the last day.
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270421\r\n", $ics);
        $this->assertStringContainsString("DTEND;VALUE=DATE:20270423\r\n", $ics);
        $this->assertStringContainsString('LOCATION:Social Hall\, 1 Main St', $ics);
        $this->assertStringContainsString('UID:event-'.$event->id.'@', $ics);

        foreach (explode("\r\n", rtrim($ics, "\r\n")) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), "Line not folded: {$line}");
            $this->assertMatchesRegularExpression('/^( |[A-Z-]+[;:])/', $line, 'Every line is a property or a continuation');
        }
        $this->assertStringNotContainsString("\n\n", str_replace("\r\n", "\n", $ics));

        Carbon::setTestNow('2027-03-02 10:00:00');
        $event->update(['name' => 'Purim Carnival (moved)', 'event_start' => '2027-03-11 18:00:00', 'event_end' => '2027-03-11 20:00:00']);

        $updated = $this->get('/calendar/feeds/community.ics')->getContent();
        $this->assertStringContainsString('SUMMARY:Purim Carnival (moved)', $updated);
        $this->assertStringContainsString('DTSTART:20270311T230000Z', $updated);
        $this->assertStringContainsString('LAST-MODIFIED:20270302T100000Z', $updated);
    }

    public function test_only_public_calendars_have_a_public_feed(): void
    {
        $this->calendar(['name' => 'Members', 'members_only' => true]);
        $this->calendar(['name' => 'Staff', 'public' => false]);

        $this->get('/calendar/feeds/members.ics')->assertNotFound();
        $this->get('/calendar/feeds/staff.ics')->assertNotFound();
    }

    public function test_member_feed_uses_a_private_token_that_can_be_reset(): void
    {
        $user = $this->memberUser();
        $membersCal = $this->calendar(['name' => 'Members', 'members_only' => true]);
        $this->event($membersCal, ['name' => 'Member shiur']);
        $private = $this->event($this->calendar(['name' => 'Staff', 'public' => false]), ['name' => 'Volunteer shift']);
        EventRSVP::create(['event_id' => $private->id, 'member_id' => $user->member->id, 'name' => 'A', 'email' => 'a@example.org', 'status' => 'confirmed']);

        $feed = $this->actingAs($user)->get('/member/events')->assertOk()->viewData('page')['props']['calendarFeed'];
        $this->assertMatchesRegularExpression('#/calendar/feeds/member/[A-Za-z0-9]{40}\.ics$#', $feed);
        $path = parse_url($feed, PHP_URL_PATH);

        auth()->logout();
        $ics = $this->get($path)->assertOk()->getContent();
        $this->assertStringContainsString('Member shiur', $ics);
        $this->assertStringContainsString('Volunteer shift', $ics, 'events the member registered for are included');

        $this->actingAs($user)->post('/member/calendar-feed/reset')->assertRedirect();
        auth()->logout();
        $this->get($path)->assertNotFound();
        $this->get('/calendar/feeds/member/nope.ics')->assertNotFound();
    }

    // --- Recurrence -----------------------------------------------------------------------

    public function test_recurrence_rules(): void
    {
        $dates = fn (array $list) => array_map(fn (Carbon $d) => $d->format('Y-m-d H:i'), $list);

        // Weekly on Monday and Wednesday, 5 times, starting on a Monday.
        $this->assertSame(
            ['2027-03-01 19:00', '2027-03-03 19:00', '2027-03-08 19:00', '2027-03-10 19:00', '2027-03-15 19:00'],
            $dates(Recurrence::occurrences(Carbon::parse('2027-03-01 19:00'), ['frequency' => 'weekly', 'by_day' => ['MO', 'WE'], 'count' => 5])),
        );

        // Every other day until a date.
        $this->assertSame(
            ['2027-03-01 08:00', '2027-03-03 08:00', '2027-03-05 08:00'],
            $dates(Recurrence::occurrences(Carbon::parse('2027-03-01 08:00'), ['frequency' => 'daily', 'interval' => 2, 'until' => '2027-03-06'])),
        );

        // Monthly on the 2nd Tuesday (9 March 2027 is the 2nd Tuesday).
        $this->assertSame(
            ['2027-03-09 19:30', '2027-04-13 19:30', '2027-05-11 19:30'],
            $dates(Recurrence::occurrences(Carbon::parse('2027-03-09 19:30'), ['frequency' => 'monthly', 'monthly_mode' => 'weekday', 'count' => 3])),
        );

        // Monthly on the 31st skips shorter months (and they don't count toward COUNT).
        $this->assertSame(
            ['2027-01-31 10:00', '2027-03-31 10:00', '2027-05-31 10:00', '2027-07-31 10:00', '2027-08-31 10:00'],
            $dates(Recurrence::occurrences(Carbon::parse('2027-01-31 10:00'), ['frequency' => 'monthly', 'count' => 5])),
        );

        // A 5th weekday repeats as the last one.
        $this->assertSame(
            ['2027-03-29 12:00', '2027-04-26 12:00'],
            $dates(Recurrence::occurrences(Carbon::parse('2027-03-29 12:00'), ['frequency' => 'monthly', 'monthly_mode' => 'weekday', 'count' => 2])),
        );

        // Exception dates are skipped but still count.
        $this->assertSame(
            ['2027-03-01 09:00', '2027-03-03 09:00'],
            $dates(Recurrence::occurrences(Carbon::parse('2027-03-01 09:00'), ['frequency' => 'daily', 'count' => 3], ['2027-03-02'])),
        );

        $this->assertSame('FREQ=WEEKLY;INTERVAL=2;BYDAY=MO,WE;COUNT=6', Recurrence::toRRule(Carbon::parse('2027-03-01'), ['frequency' => 'weekly', 'interval' => 2, 'by_day' => ['WE', 'MO'], 'count' => 6]));
        $this->assertSame('FREQ=MONTHLY;BYDAY=2TU;UNTIL=20271231', Recurrence::toRRule(Carbon::parse('2027-03-09'), ['frequency' => 'monthly', 'monthly_mode' => 'weekday', 'until' => '2027-12-31']));

        $this->expectException(\InvalidArgumentException::class);
        Recurrence::occurrences(Carbon::parse('2027-03-01'), ['frequency' => 'daily']);
    }

    private function repeatingForm(Calendar $calendar, array $overrides = []): array
    {
        return $overrides + [
            'calendar_id' => $calendar->id,
            'title' => 'Torah study',
            'start_date' => '2027-03-02',
            'start_time' => '19:00',
            'end_date' => '2027-03-02',
            'end_time' => '20:00',
            'all_day' => false,
            'members_only' => false,
            'public' => true,
            'registration_required' => false,
            'allow_guests' => false,
            'repeat' => true,
            'frequency' => 'weekly',
            'interval' => 1,
            'by_day' => [],
            'monthly_mode' => 'day_of_month',
            'ends' => 'count',
            'count' => 4,
            'until' => '',
        ];
    }

    public function test_admin_creates_and_edits_a_repeating_event(): void
    {
        $admin = User::factory()->admin()->create();
        $calendar = $this->calendar();

        $this->actingAs($admin)->post('/admin/events', $this->repeatingForm($calendar))->assertRedirect('/admin/events')->assertSessionHasNoErrors();

        $series = EventSeries::sole();
        $events = Event::orderBy('event_start')->get();
        $this->assertSame(['2027-03-02 19:00:00', '2027-03-09 19:00:00', '2027-03-16 19:00:00', '2027-03-23 19:00:00'], $events->pluck('event_start')->all());
        $this->assertSame('2027-03-09 20:00:00', $events[1]->event_end);
        $this->assertTrue($events->every(fn ($e) => $e->series_id === $series->id));

        // The edit form shows the rule.
        $this->get("/admin/events/{$events[1]->id}/edit")->assertInertia(fn ($page) => $page
            ->where('event.series.frequency', 'weekly')->where('event.series.count', 4)->where('event.series.occurrences', 4));

        // Edit one occurrence only.
        $this->put("/admin/events/{$events[1]->id}", $this->repeatingForm($calendar, [
            'scope' => 'this', 'title' => 'Torah study (guest teacher)', 'start_date' => '2027-03-09', 'end_date' => '2027-03-09', 'start_time' => '19:30', 'end_time' => '21:00',
        ]))->assertSessionHasNoErrors();
        $this->assertTrue($events[1]->fresh()->is_exception);
        $this->assertSame('Torah study', $events[2]->fresh()->name);

        // Edit the whole series from the third occurrence: new name and time, moved a day later, 5 events.
        $third = $events[2];
        EventRSVP::create(['event_id' => $third->id, 'name' => 'Ruth', 'email' => 'ruth@example.org', 'status' => 'confirmed']);
        $this->put("/admin/events/{$third->id}", $this->repeatingForm($calendar, [
            'scope' => 'all', 'title' => 'Parsha class', 'start_date' => '2027-03-17', 'end_date' => '2027-03-17', 'start_time' => '18:30', 'end_time' => '20:00', 'count' => 5,
        ]))->assertSessionHasNoErrors();

        $all = Event::where('series_id', $series->id)->orderBy('original_start')->get();
        $this->assertCount(5, $all);
        $this->assertSame(['2027-03-03', '2027-03-10', '2027-03-17', '2027-03-24', '2027-03-31'], $all->map(fn ($e) => substr($e->original_start, 0, 10))->all());
        // The exception kept its own details but moved with its slot; the rest follow the series.
        $exception = $events[1]->fresh();
        $this->assertSame('Torah study (guest teacher)', $exception->name);
        $this->assertSame('2027-03-09 19:30:00', $exception->event_start);
        $this->assertSame('Parsha class', $third->fresh()->name);
        $this->assertSame('2027-03-17 18:30:00', $third->fresh()->event_start);
        $this->assertSame(1, $third->fresh()->rsvps()->count(), 'RSVPs stay with their occurrence');
        $this->assertSame('2027-03-31 20:00:00', $all->last()->event_end);
    }

    public function test_deleting_occurrences_and_series(): void
    {
        $admin = User::factory()->admin()->create();
        $calendar = $this->calendar();
        $this->actingAs($admin)->post('/admin/events', $this->repeatingForm($calendar));
        $events = Event::orderBy('event_start')->get();

        $this->delete("/admin/events/{$events[1]->id}", ['scope' => 'this'])->assertRedirect('/admin/events');
        $this->assertSame(['2027-03-09'], EventSeries::sole()->exdates);
        $this->assertSame(3, Event::count());

        // A later series edit doesn't bring the deleted date back.
        $this->put("/admin/events/{$events[0]->id}", $this->repeatingForm($calendar, ['scope' => 'all', 'title' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame(3, Event::count());
        $this->assertSame(3, Event::where('name', 'Renamed')->count());

        $this->delete("/admin/events/{$events[0]->id}", ['scope' => 'all'])->assertRedirect('/admin/events');
        $this->assertSame(0, Event::count());
        $this->assertSame(0, EventSeries::count());
    }

    public function test_a_single_event_can_become_a_series(): void
    {
        $admin = User::factory()->admin()->create();
        $calendar = $this->calendar();
        $event = $this->event($calendar);
        EventTicketType::create(['event_id' => $event->id, 'name' => 'Adult', 'category' => 'adult', 'price' => 10]);

        $this->actingAs($admin)->put("/admin/events/{$event->id}", $this->repeatingForm($calendar, [
            'title' => 'Purim Carnival', 'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'start_time' => '18:00', 'end_time' => '20:00', 'frequency' => 'daily', 'count' => 3,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(3, Event::count());
        $this->assertNotNull($event->fresh()->series_id);
        $this->assertSame(3, EventTicketType::where('name', 'Adult')->count(), 'new occurrences get the same ticket types');
    }

    public function test_non_repeating_edits_ignore_the_repeat_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $calendar = $this->calendar();

        $this->actingAs($admin)->post('/admin/events', $this->repeatingForm($calendar, ['repeat' => false, 'count' => '', 'ends' => 'until']))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Event::count());
        $this->assertNull(Event::sole()->series_id);
    }

    // --- Guest registration ---------------------------------------------------------------

    public function test_guest_registers_for_a_free_event(): void
    {
        $event = $this->event($this->calendar(), ['registration_required' => true, 'maxrsvp' => 3]);

        $this->get("/calendar/events/{$event->id}")->assertInertia(fn ($page) => $page
            ->where('registration.open', true)->where('registration.guests_allowed', true)->where('registration.spots_remaining', 3));

        $this->post("/calendar/events/{$event->id}/register", [
            'first_name' => 'Noa', 'last_name' => 'Katz', 'email' => 'noa@example.org', 'quantity' => 2,
        ])->assertRedirect("/calendar/events/{$event->id}")->assertSessionHas('registration_thanks');

        $rsvp = EventRSVP::with('donor')->sole();
        $this->assertSame('Noa Katz', $rsvp->name);
        $this->assertSame(2, $rsvp->quantity);
        $this->assertNull($rsvp->member_id);
        $this->assertSame('noa@example.org', $rsvp->donor->email);

        // One place left: a second request for two is refused.
        $this->post("/calendar/events/{$event->id}/register", [
            'first_name' => 'Avi', 'last_name' => 'Levi', 'email' => 'avi@example.org', 'quantity' => 2,
        ])->assertSessionHas('error');
        $this->assertSame(1, EventRSVP::count());

        // The same guest registering again reuses their contact record.
        $this->post("/calendar/events/{$event->id}/register", ['first_name' => 'Noa', 'last_name' => 'Katz', 'email' => 'NOA@example.org', 'quantity' => 1]);
        $this->assertSame(1, Donor::count());
        $this->assertNotNull(Event::find($event->id)->registrationClosedReason(), 'the event is now full');
    }

    public function test_guest_pays_for_tickets_and_appears_in_the_export(): void
    {
        Setting::set('payment_processor', 'stripe');
        Setting::set('stripe_public_key', 'pk_test_x');
        Setting::set('stripe_secret_key', 'sk_test_x');
        $event = $this->event($this->calendar(), ['registration_required' => true]);
        $ticket = EventTicketType::create(['event_id' => $event->id, 'name' => 'Adult', 'category' => 'adult', 'price' => 18, 'quantity_available' => 10]);

        $this->mock(PaymentService::class, function ($mock) {
            $mock->shouldReceive('getActiveProcessor')->andReturn('stripe');
            $mock->shouldReceive('processPayment')->once()->withArgs(fn ($amount) => $amount === 54.0)
                ->andReturn(['success' => true, 'transaction_id' => 'pi_456']);
        });

        $this->get("/calendar/events/{$event->id}")->assertInertia(fn ($page) => $page->where('payment.enabled', true)->has('registration.tickets', 1));

        // A paid ticket needs card details.
        $this->post("/calendar/events/{$event->id}/register", [
            'first_name' => 'Dana', 'last_name' => 'Cohen', 'email' => 'dana@example.org', 'quantity' => 3, 'ticket_type_id' => $ticket->id,
        ])->assertSessionHasErrors('payment_method_id');

        $this->post("/calendar/events/{$event->id}/register", [
            'first_name' => 'Dana', 'last_name' => 'Cohen', 'email' => 'dana@example.org', 'quantity' => 3, 'ticket_type_id' => $ticket->id, 'payment_method_id' => 'pm_x',
        ])->assertSessionHas('registration_thanks');

        $rsvp = EventRSVP::sole();
        $this->assertSame('pi_456', $rsvp->payment_reference);
        $this->assertEquals(54, $rsvp->total_amount);
        $this->assertSame(3, $ticket->fresh()->quantity_sold);

        $export = new EventRSVPExport($event->id);
        $row = array_combine($export->headings(), $export->map($export->collection()->first()));
        $this->assertSame('Guest', $row['Registered As']);
        $this->assertSame($rsvp->donor_id, $row['Contact ID']);
        $this->assertSame('pi_456', $row['Payment Reference']);
        $this->assertSame('$54.00', $row['Total Amount']);
        $this->assertSame('2027-03-10 18:00', $row['Event Date']);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get("/admin/events/{$event->id}/export-rsvps")->assertSuccessful()->assertDownload();
    }

    public function test_paid_registration_is_refused_without_online_payments(): void
    {
        $event = $this->event($this->calendar(), ['registration_required' => true]);
        $ticket = EventTicketType::create(['event_id' => $event->id, 'name' => 'Adult', 'category' => 'adult', 'price' => 18]);

        $this->post("/calendar/events/{$event->id}/register", [
            'first_name' => 'Dana', 'last_name' => 'Cohen', 'email' => 'dana@example.org', 'quantity' => 1, 'ticket_type_id' => $ticket->id,
        ])->assertSessionHas('error');
        $this->assertSame(0, EventRSVP::count());
    }

    public function test_guests_cannot_register_for_hidden_or_closed_events(): void
    {
        $calendar = $this->calendar();
        $membersOnly = $this->event($calendar, ['registration_required' => true, 'members_only' => true]);
        $closed = $this->event($calendar, ['registration_required' => true, 'registration_ends' => '2027-02-01 00:00:00']);
        $noRegistration = $this->event($calendar);
        $form = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'quantity' => 1];

        $this->post("/calendar/events/{$membersOnly->id}/register", $form)->assertNotFound();
        $this->post("/calendar/events/{$closed->id}/register", $form)->assertSessionHas('error', 'Registration for this event has closed.');
        $this->post("/calendar/events/{$noRegistration->id}/register", $form)->assertSessionHas('error');
        $this->assertSame(0, EventRSVP::count());
    }

    // --- Calendars ------------------------------------------------------------------------

    public function test_calendars_get_unique_slugs_and_share_links(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/calendars', ['name' => 'Youth Events', 'public' => true, 'members_only' => false])->assertRedirect();
        $this->post('/admin/calendars', ['name' => 'Youth Events', 'public' => false, 'members_only' => false]);
        $this->post('/admin/calendars', ['name' => 'Bad', 'slug' => 'not ok/slug'])->assertSessionHasErrors('slug');

        $this->assertSame(['youth-events', 'youth-events-2'], Calendar::orderBy('id')->pluck('slug')->all());

        $public = Calendar::where('slug', 'youth-events')->first();
        $this->get("/admin/calendars/{$public->id}")->assertInertia(fn ($page) => $page
            ->where('links.feed', url('/calendar/feeds/youth-events.ics')));
        $private = Calendar::where('slug', 'youth-events-2')->first();
        $this->get("/admin/calendars/{$private->id}")->assertInertia(fn ($page) => $page->where('links', null));
    }

    public function test_feed_time_zone_falls_back_when_setting_is_invalid(): void
    {
        Setting::set('site_timezone', 'Not/AZone');
        $this->assertSame(config('app.timezone'), ICalendar::timezone());
        $this->assertSame("ab\\,c\\;d\\\\e\\nf", ICalendar::escape("ab,c;d\\e\nf"));
    }
}
