<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use App\Services\JewishCalendar\HebrewDay;
use App\Services\JewishCalendar\JewishCalendar;
use App\Services\JewishCalendar\Location;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Zmanim, holidays and parsha on the API, dashboards, website widget and settings page (issue #93). */
class JewishCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 9 pm on Tuesday in New York
        $this->travelTo('2026-12-23 02:00:00');
        Setting::set('site_timezone', 'America/New_York');
    }

    private function inNewYork(): void
    {
        Setting::set('site_latitude', '40.7128');
        Setting::set('site_longitude', '-74.0060');
    }

    private function admin(): User
    {
        return User::factory()->create(['roles' => [UserRole::Admin]]);
    }

    public static function cities(): array
    {
        $cities = json_decode(file_get_contents(__DIR__.'/../Fixtures/hebcal/zmanim.json'), true);

        return array_map(fn (array $city) => [$city], $cities);
    }

    #[DataProvider('cities')]
    public function test_candle_lighting_and_havdalah_match_hebcal_all_year(array $city): void
    {
        $calendar = app(JewishCalendar::class);
        $location = new Location($city['latitude'], $city['longitude'], new DateTimeZone($city['timezone']), $city['candle_offset'], 42);
        $actual = [];

        for ($jd = HebrewDay::jdOf(5787, 1, 1) - 1; $jd < HebrewDay::jdOf(5788, 1, 1) - 1; $jd++) {
            $day = HebrewDay::fromJd($jd);
            foreach (['candles' => 'candleLighting', 'havdalah' => 'havdalah'] as $kind => $method) {
                if ($time = $calendar->$method($day, $location, $city['israel'])) {
                    $actual[] = [$kind, substr($time, 0, 16)];
                }
            }
        }

        $expected = array_values(array_filter($city['candles'], fn (array $c) => $c[1] >= '2026-09-11' && $c[1] < '2027-10-01'));
        $this->assertSame(array_column($expected, 0), array_column($actual, 0));
        foreach ($expected as $i => [$kind, $time]) {
            $this->assertLessThanOrEqual(60, abs(strtotime($time) - strtotime($actual[$i][1])), "$kind $time, got {$actual[$i][1]}");
        }
    }

    public function test_the_api_gives_todays_calendar_at_the_synagogue_without_a_login(): void
    {
        $this->inNewYork();

        $this->getJson('/api/public/jewish-calendar')->assertOk()
            ->assertJsonPath('date', '2026-12-22')
            ->assertJsonPath('hebrew_date', '12 Tevet 5787')
            ->assertJsonPath('zmanim.2.key', 'sunrise')
            ->assertJsonPath('shabbat.date', '2026-12-26')
            ->assertJsonPath('shabbat.parsha.name', 'Vayechi')
            ->assertJsonPath('shabbat.candle_lighting', '2026-12-25T16:16:00-05:00')
            ->assertJsonPath('upcoming_holidays.0.name', 'Rosh Chodesh Shevat');
    }

    public function test_the_api_takes_a_date_and_follows_the_israel_setting(): void
    {
        $url = '/api/public/jewish-calendar?date=2027-04-29'; // 22 Nisan

        $this->getJson($url)->assertJsonPath('holidays.0.name', 'Pesach VIII')->assertJsonPath('israel', false);
        Setting::set('jewish_calendar_location', 'israel');
        $this->getJson($url)->assertJsonPath('holidays', [])->assertJsonPath('israel', true);

        $this->getJson('/api/public/jewish-calendar?date=tomorrow')->assertUnprocessable();
        $this->getJson('/api/public/jewish-calendar?date=2027-02-30')->assertUnprocessable();
    }

    public function test_without_a_location_there_are_holidays_and_parsha_but_no_times(): void
    {
        Setting::set('site_latitude', '40.7128'); // longitude still missing

        $this->getJson('/api/public/jewish-calendar')->assertOk()
            ->assertJsonPath('has_location', false)
            ->assertJsonPath('zmanim', null)
            ->assertJsonPath('shabbat.candle_lighting', null)
            ->assertJsonPath('shabbat.parsha.name', 'Vayechi');
        $this->get('/calendar/zmanim')->assertOk()->assertSee('Vayechi')->assertDontSee('Sunrise');
    }

    public function test_a_holiday_under_way_is_not_listed_as_upcoming(): void
    {
        $this->travelTo('2027-04-23 16:00:00'); // second day of Pesach

        $calendar = app(JewishCalendar::class)->summary();

        $this->assertSame(['Pesach II'], array_column($calendar['holidays'], 'name'));
        $this->assertSame('Yom HaShoah', $calendar['upcoming_holidays'][0]['name']);
    }

    public function test_the_website_widget_shows_times_and_hebrew_names(): void
    {
        $this->inNewYork();

        $this->get('/calendar/zmanim')->assertOk()->assertSee('Vayechi')->assertSee('4:16 PM')->assertSee('Sunrise (HaNetz)');
        $this->get('/calendar/zmanim', ['Accept-Language' => 'he'])->assertOk()->assertSee('ויחי')->assertSee('dir="rtl"', false);
    }

    public function test_both_dashboards_show_the_calendar(): void
    {
        $this->inNewYork();
        $has = fn (Assert $page) => $page->where('jewishCalendar.shabbat.parsha.name', 'Vayechi')->has('jewishCalendar.zmanim', 13);

        $this->actingAs($this->admin())->get('/dashboard')->assertOk()->assertInertia($has);

        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user)->get('/member/dashboard')->assertOk()->assertInertia($has);
    }

    public function test_settings_accept_only_a_real_location(): void
    {
        $save = fn (array $settings) => $this->actingAs($this->admin())->put('/admin/settings', ['settings' => $settings]);

        $save(['site_latitude' => '91', 'site_longitude' => '-74'])->assertSessionHasErrors('settings.site_latitude');
        $save(['site_latitude' => '40.7', 'site_longitude' => '74° W'])->assertSessionHasErrors('settings.site_longitude');
        $save(['site_latitude' => '40.7', 'site_longitude' => ''])->assertSessionHasErrors('settings.site_longitude');
        $save(['shabbat_candle_lighting_offset' => 'eighteen'])->assertSessionHasErrors('settings.shabbat_candle_lighting_offset');
        $this->assertNull(app(JewishCalendar::class)->location());

        $save(['site_latitude' => '', 'site_longitude' => ''])->assertSessionHasNoErrors();
        $save(['site_latitude' => '40.7128', 'site_longitude' => '-74.0060', 'havdalah_offset' => ''])->assertSessionHasNoErrors();
        $location = app(JewishCalendar::class)->location();
        $this->assertSame([40.7128, -74.006, 42], [$location->latitude, $location->longitude, $location->havdalah]);
    }
}
