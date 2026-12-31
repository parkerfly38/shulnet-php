<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Banner;
use App\Models\Calendar;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorshipService;
use App\Models\Yahrzeit;
use App\Services\LobbyDisplay\DisplayPolicy;
use App\Services\LobbyDisplay\LobbyDisplay;
use App\Services\WorshipSchedule\ScheduleGenerator;
use App\Services\WorshipSchedule\SchedulePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The lobby screen (issue #105). It is Monday, March 1, 2027 (22 Adar I 5787), 8 in the morning in New York. */
class LobbyDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 13:00:00');
        Setting::set('site_name', 'Beth Test');
        Setting::set('site_timezone', 'America/New_York');
    }

    private function office(): User
    {
        return User::factory()->create(['roles' => [UserRole::Admin]]);
    }

    /** Turns the display on and gives its address. */
    private function turnOn(array $panels = DisplayPolicy::ALL_PANELS, string $layout = 'rotate', string $locale = 'en'): string
    {
        DisplayPolicy::save(true, $layout, $panels, 15, $locale);

        return '/tv/'.DisplayPolicy::token();
    }

    private function locate(): void
    {
        Setting::set('site_latitude', '40.7128');
        Setting::set('site_longitude', '-74.0060');
    }

    private function banner(string $title, array $attributes = []): Banner
    {
        return Banner::create($attributes + [
            'title' => $title, 'message' => 'Message of '.$title, 'type' => 'info', 'target_audience' => 'all',
            'start_date' => now()->subDay(), 'is_active' => true,
        ]);
    }

    private function yahrzeit(string $name, int $day, string $month = 'Adar I', array $attributes = []): Yahrzeit
    {
        return Yahrzeit::create($attributes + ['name' => $name, 'hebrew_day_of_death' => $day, 'hebrew_month_of_death' => $month, 'observance_type' => 'standard']);
    }

    /** @return list<array> the slides of one panel */
    private function slides(string $panel): array
    {
        return array_values(array_filter(app(LobbyDisplay::class)->content()['slides'], fn (array $slide) => $slide['panel'] === $panel));
    }

    public function test_it_opens_only_with_the_right_address_while_turned_on(): void
    {
        $this->get('/tv/')->assertNotFound();
        $this->get('/tv/anything')->assertNotFound();

        $address = $this->turnOn();
        $this->assertMatchesRegularExpression('#^/tv/[a-z2-9]{16}$#', $address);
        $this->get($address)->assertOk()->assertSee('Beth Test')->assertSee('Welcome')
            ->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $this->get($address)->headers->get('Cache-Control'));
        $this->get('/tv/wrong')->assertNotFound();
        $this->get('/tv/wrong/content')->assertNotFound();

        DisplayPolicy::save(false, 'rotate', ['zmanim'], 15, 'en');
        $this->get($address)->assertNotFound();
        $this->get($address.'/content')->assertNotFound();

        // Turning it on again keeps the address, so the screens come back.
        $this->assertSame($address, $this->turnOn());
    }

    public function test_updates_are_only_the_content_and_leave_no_session_or_cookie(): void
    {
        config(['session.driver' => 'database']);
        $address = $this->turnOn();

        $response = $this->get($address.'/content')->assertOk()->assertSee('id="content"', false)->assertDontSee('<html', false)->assertDontSee('<script', false);

        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_the_clock_is_the_synagogues_whatever_the_tv_thinks(): void
    {
        $address = $this->turnOn();

        $this->get($address)->assertSee('data-wall="'.gmmktime(8, 0, 0, 3, 1, 2027).'"', false)->assertSee('>8:00</div>', false)->assertSee('data-hours="12"', false);
        $this->travelTo('2027-03-02 03:30:00');
        $this->get($address)->assertSee('Monday, March 1')->assertSee('>10:30</div>', false);
        $this->turnOn(locale: 'he');
        $this->get($address)->assertSee('>22:30</div>', false)->assertSee('data-hours="24"', false);
    }

    public function test_zmanim_need_a_location_and_can_stay_at_the_side(): void
    {
        $address = $this->turnOn(['zmanim']);
        $this->get($address)->assertDontSee('zmanim')->assertSee('Welcome');
        $this->turnOn(['zmanim'], 'side');
        $this->get($address)->assertDontSee('id="side"', false);

        $this->locate();
        $this->get($address)->assertSee('id="side"', false)->assertSee('Sunrise (HaNetz)')->assertSee('Candle lighting');
        $this->assertSame([], $this->slides('zmanim'));

        $this->turnOn(['zmanim']);
        $this->get($address)->assertDontSee('id="side"', false)->assertSee('Sunrise (HaNetz)');
        $this->assertCount(1, $this->slides('zmanim'));
    }

    public function test_services_for_the_week_skip_days_without_one(): void
    {
        $address = $this->turnOn(['services']);
        $this->assertSame([], $this->slides('services'));

        $this->locate();
        $calendar = Calendar::factory()->create(['public' => true, 'members_only' => false]);
        SchedulePolicy::save($calendar->id, 5, false, 4, 9);
        $this->assertSame([], $this->slides('services'), 'Candle lighting alone is not a service.');

        WorshipService::create(['name' => 'Shacharit', 'location' => 'Chapel', 'active' => true, 'rules' => [
            ['days' => ['weekday'], 'weekdays' => [], 'anchor' => 'fixed', 'time' => '06:45'],
        ]]);
        app(ScheduleGenerator::class)->run();

        $dates = array_map(fn (array $slide) => array_column($slide['days'], 'date'), $this->slides('services'));
        $this->assertSame([['2027-03-01', '2027-03-02', '2027-03-03', '2027-03-04'], ['2027-03-05', '2027-03-07']], $dates);
        $this->get($address)->assertSeeInOrder(['Today', '6:45 AM', 'Shacharit', 'Chapel', 'Tuesday']);
    }

    public function test_yahrzeits_of_the_next_seven_days_fill_as_many_slides_as_they_need(): void
    {
        $address = $this->turnOn(['yahrzeits']);
        $this->yahrzeit('Yesterday', 21);
        $this->yahrzeit('Last Day', 28, attributes: ['hebrew_name' => 'משה בן דוד']);
        $this->yahrzeit('Today', 22);
        $this->yahrzeit('Next Week', 29);
        $this->yahrzeit('Undated', 22)->forceFill(['hebrew_day_of_death' => null])->save();
        $this->yahrzeit('Waiting', 23)->forceFill(['review_status' => Yahrzeit::PENDING])->save();

        $this->assertSame(['Today', 'Last Day'], array_column($this->slides('yahrzeits')[0]['people'], 'name'));
        $this->get($address)->assertSee('Sun, Mar 7')->assertSee('משה בן דוד')->assertSee('begins the evening before')->assertDontSee('Waiting');

        for ($n = 1; $n <= 7; $n++) {
            $this->yahrzeit("Person {$n}", 24);
        }
        $this->assertSame([8, 1], array_map(fn (array $slide) => count($slide['people']), $this->slides('yahrzeits')));
    }

    public function test_announcements_are_current_banners_for_everyone(): void
    {
        $address = $this->turnOn(['announcements']);
        $this->banner('Kiddush <b>sponsors</b>', ['message' => str_repeat('word ', 300)]);
        $this->banner('For members', ['target_audience' => 'members']);
        $this->banner('Finished', ['end_date' => now()->subHour()]);
        $this->banner('Off', ['is_active' => false]);

        $this->assertCount(1, $slides = $this->slides('announcements'));
        $this->assertStringEndsWith('…', $slides[0]['message']);
        $this->get($address)->assertSee('Kiddush <b>sponsors</b>')->assertDontSee('For members');
    }

    public function test_events_are_public_and_list_a_series_once(): void
    {
        $address = $this->turnOn(['events']);
        $public = Calendar::factory()->create(['public' => true, 'members_only' => false]);
        $private = Calendar::factory()->create(['public' => false, 'members_only' => true]);
        $event = fn (string $name, string $start, array $attributes = []) => Event::factory()->create($attributes + [
            'name' => $name, 'event_start' => $start, 'event_end' => null, 'calendar_id' => $public->id, 'public' => true, 'members_only' => false, 'all_day' => false,
        ]);
        $event('Over', '2027-03-01 07:00:00');
        $event('Concert', '2027-03-09 19:30:00');
        $event('Board', '2027-03-02 19:00:00', ['calendar_id' => $private->id]);
        $event('Members', '2027-03-02 19:00:00', ['members_only' => true]);
        $series = EventSeries::create(['starts_at' => '2027-03-03 12:00:00', 'duration_minutes' => 60, 'frequency' => 'daily', 'interval' => 1, 'count' => 2]);
        $event('Class', '2027-03-03 12:00:00', ['series_id' => $series->id]);
        $event('Class', '2027-03-04 12:00:00', ['series_id' => $series->id]);

        $this->assertSame(['Class', 'Concert'], array_column($this->slides('events')[0]['events'], 'name'));
        $this->get($address)->assertSee('Tue, Mar 9')->assertSee('7:30 PM');
    }

    public function test_campaigns_show_what_their_public_page_does(): void
    {
        $address = $this->turnOn(['campaigns']);
        $campaign = FundraisingCampaign::create(['name' => 'New Roof', 'goal_amount' => 1000, 'status' => 'active', 'is_public' => true]);
        FundraisingCampaign::create(['name' => 'Quiet Drive', 'goal_amount' => 1000, 'status' => 'active', 'is_public' => false]);
        FundraisingCampaign::create(['name' => 'Draft', 'goal_amount' => 1000, 'status' => 'draft', 'is_public' => true]);
        FundraisingCampaign::create(['name' => 'Ended', 'goal_amount' => 1000, 'status' => 'active', 'is_public' => true, 'ends_on' => '2027-02-01']);
        FundraisingCampaign::create(['name' => 'No Goal', 'status' => 'active', 'is_public' => true, 'goal_amount' => 0]);
        Gift::create(['campaign_id' => $campaign->id, 'amount' => 1996, 'method' => 'check', 'received_on' => '2027-02-20']);

        $slides = $this->slides('campaigns');
        $this->assertSame([['New Roof', 199], ['No Goal', null]], array_map(fn (array $slide) => [$slide['name'], $slide['percent']], $slides));
        $this->get($address)->assertSee('$1,996')->assertSee('of $1,000')->assertSee('199%')->assertSee('height: 100%', false);
    }

    public function test_panels_follow_the_offices_order_and_language(): void
    {
        $this->banner('Hello');
        $this->yahrzeit('Ploni', 22);
        $address = $this->turnOn(['announcements', 'yahrzeits'], locale: 'he');

        $this->assertSame(['announcements', 'yahrzeits'], array_column(app(LobbyDisplay::class)->content()['slides'], 'panel'));
        // Whatever the TV's browser asks for
        $this->get($address, ['Accept-Language' => 'es'])->assertSee('lang="he" dir="rtl"', false)->assertSee('יארצייטים השבוע');
    }

    public function test_the_page_keeps_to_what_an_old_tv_understands(): void
    {
        $this->locate();
        $this->banner('Hello');
        $this->yahrzeit('Ploni', 22);
        $html = $this->get($this->turnOn())->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/display:\s*(flex|grid)|var\(--|\binset:|\bgap:/', $html);
        preg_match('#<script>(.*)</script>#s', $html, $script);
        $code = preg_replace('#//.*$#m', '', $script[1]);
        $this->assertDoesNotMatchRegularExpression('/=>|`|\b(let|const|class|async|await|fetch|Promise)\b|\.forEach|\.includes|\.padStart|\?\.|\?\?/', $code);
        $this->assertDoesNotMatchRegularExpression('#(src|href)="#', $html);
    }

    public function test_the_office_chooses_the_settings(): void
    {
        $this->actingAs($this->office())->get('/admin/lobby-display')->assertInertia(fn (Assert $page) => $page->component('admin/lobby-display')
            ->where('settings.enabled', false)->where('settings.panels', DisplayPolicy::ALL_PANELS)->where('address', null)
            ->where('ready', ['zmanim' => false, 'services' => false]));

        $choices = ['enabled' => true, 'layout' => 'side', 'panels' => ['events', 'zmanim'], 'seconds' => 20, 'locale' => 'es'];
        $this->put('/admin/lobby-display', $choices)->assertSessionHasNoErrors()->assertSessionHas('success');
        $token = DisplayPolicy::token();
        $this->get('/admin/lobby-display')->assertInertia(fn (Assert $page) => $page
            ->where('settings', $choices)->where('address', route('lobby-display.show', $token)));

        $this->put('/admin/lobby-display', ['layout' => 'grid', 'panels' => ['events', 'events', 'secrets'], 'seconds' => 1, 'locale' => 'fr'] + $choices)
            ->assertSessionHasErrors(['layout', 'panels.0', 'panels.2', 'seconds', 'locale']);
        $this->put('/admin/lobby-display', ['panels' => []] + $choices)->assertSessionHasErrors('panels');
        $this->assertSame(['events', 'zmanim'], DisplayPolicy::panels());

        $this->post('/admin/lobby-display/address')->assertSessionHas('success');
        $this->assertNotSame($token, DisplayPolicy::token());
        $this->get('/tv/'.$token)->assertNotFound();
        $this->get('/tv/'.DisplayPolicy::token())->assertOk();
    }

    public function test_only_staff_with_the_settings_permission_can_change_it(): void
    {
        $this->get('/admin/lobby-display')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Teacher]]));
        $this->get('/admin/lobby-display')->assertForbidden();
        $this->put('/admin/lobby-display')->assertForbidden();
        $this->post('/admin/lobby-display/address')->assertForbidden();
    }

    public function test_the_general_settings_page_leaves_the_address_out(): void
    {
        $this->turnOn();

        $this->actingAs($this->office())->get('/admin/settings')->assertInertia(fn (Assert $page) => $page->missing('settings.'.DisplayPolicy::GROUP));
    }
}
