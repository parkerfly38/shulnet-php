<?php

namespace Tests\Feature;

use App\Actions\Yahrzeits\ListYahrzeits;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\PersonalEvent;
use App\Models\User;
use App\Models\Yahrzeit;
use App\Services\PersonalDates\Occurrences;
use App\Services\YahrzeitReminders\ReminderPolicy;
use App\Services\YahrzeitReminders\ReminderSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Dates members add for themselves (issue #104). 10 Shevat 5787 is January 18, 2027. */
class PersonalDatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-01 15:00:00');
    }

    private function member(): Member
    {
        return Member::factory()->create(['user_id' => User::factory()->create()->id, 'deceased' => false]);
    }

    private function admin(): User
    {
        return User::factory()->create(['roles' => ['admin']]);
    }

    private function input(array $more = []): array
    {
        return $more + ['type' => 'yahrzeit', 'name' => 'Sarah Cohen', 'relationship' => 'Mother', 'calendar' => 'hebrew', 'day' => 10, 'month' => 'Shevat', 'year' => null];
    }

    private function add(Member $member, array $more = []): void
    {
        $this->actingAs($member->user)->post('/member/my-dates', $this->input($more))->assertSessionHasNoErrors()->assertRedirect();
    }

    private function submitted(Member $member): Yahrzeit
    {
        $this->add($member);

        return Yahrzeit::unofficial()->latest('id')->firstOrFail();
    }

    private function feed(Member $member): string
    {
        return $this->get('/calendar/feeds/member/'.$member->calendarFeedToken().'.ics')->assertOk()->getContent();
    }

    private function dates(array $attributes, string $from, string $to): array
    {
        $dates = app(Occurrences::class)->ofEvent(new PersonalEvent($attributes + ['type' => 'birthday', 'name' => 'A', 'calendar' => 'hebrew']), CarbonImmutable::parse($from), CarbonImmutable::parse($to));

        return array_map(fn (CarbonImmutable $date) => $date->toDateString(), $dates);
    }

    public function test_a_members_yahrzeit_stays_out_of_everything_official_until_accepted(): void
    {
        $member = $this->member();
        ReminderPolicy::save(true, [10], ['email']);
        $yahrzeit = $this->submitted($member);

        $this->assertSame(Yahrzeit::PENDING, $yahrzeit->review_status);
        $official = fn () => [
            Yahrzeit::count(),
            app(ListYahrzeits::class)->handle()->total(),
            $member->yahrzeits()->count(),
            app(ReminderSchedule::class)->between(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-17'))->count(),
        ];
        $this->assertSame([0, 0, 0, 0], $official());
        $this->actingAs($this->admin())->get("/admin/yahrzeits/{$yahrzeit->id}")->assertNotFound();

        $this->post("/admin/yahrzeits/review/{$yahrzeit->id}/accept")->assertSessionHas('success');
        $this->assertSame([1, 1, 1, 1], $official());
        $this->post("/admin/yahrzeits/review/{$yahrzeit->id}/decline")->assertNotFound();
        $this->assertSame(1, Yahrzeit::count());
    }

    public function test_yahrzeits_added_by_the_office_are_official(): void
    {
        $this->actingAs($this->admin())->post('/admin/yahrzeits', [
            'name' => 'Office', 'hebrew_name' => null, 'date_of_death' => '2020-01-15', 'observance_type' => 'standard', 'notes' => null, 'members' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame(Yahrzeit::OFFICIAL, Yahrzeit::sole()->fresh()->review_status);
    }

    public function test_dates_are_only_in_their_members_feed_and_calendar(): void
    {
        [$member, $other] = [$this->member(), $this->member()];
        $this->add($member);
        $this->add($member, ['type' => 'birthday', 'name' => 'Leah', 'calendar' => 'gregorian', 'month' => '1', 'day' => 20]);

        $ics = $this->feed($member);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270118\r\nDTEND;VALUE=DATE:20270119\r\nSUMMARY:Yahrzeit: Sarah Cohen", $ics);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270120\r\nDTEND;VALUE=DATE:20270121\r\nSUMMARY:Birthday: Leah", $ics);
        preg_match_all('/^UID:(.+)$/m', $ics, $uids);
        $this->assertSame($uids[1], array_unique($uids[1]));
        $this->assertStringNotContainsString('BEGIN:VEVENT', $this->feed($other));

        $calendar = fn () => $this->get('/calendar?month=2027-01')->assertOk()->viewData('page')['props']['personalDates'];
        $this->assertSame(['Yahrzeit: Sarah Cohen', 'Birthday: Leah'], array_column($this->actingAs($member->user) ? $calendar() : [], 'title'));
        $this->actingAs($other->user);
        $this->assertSame([], $calendar());
        auth()->logout();
        $this->assertSame([], $calendar());
    }

    public function test_the_member_keeps_a_yahrzeit_whatever_the_office_decides(): void
    {
        $member = $this->member();
        $yahrzeit = $this->submitted($member);

        $this->actingAs($this->admin())->post("/admin/yahrzeits/review/{$yahrzeit->id}/decline")->assertSessionHas('success');
        $this->assertSame(0, Yahrzeit::count());
        $this->assertStringContainsString('Yahrzeit: Sarah Cohen', $this->feed($member));

        // Changing it asks the office again.
        $this->actingAs($member->user)->put("/member/my-dates/yahrzeits/{$yahrzeit->id}", $this->input(['name' => 'Sara Cohen', 'relationship' => 'Aunt']))->assertSessionHasNoErrors();
        $changed = $member->unofficialYahrzeits()->sole();
        $this->assertSame([Yahrzeit::PENDING, 'Sara Cohen', 'Aunt'], [$changed->review_status, $changed->name, $changed->pivot->relationship]);

        $this->actingAs($this->admin())->post("/admin/yahrzeits/review/{$yahrzeit->id}/accept");
        $this->assertStringContainsString('Yahrzeit: Sara Cohen', $this->feed($member));
    }

    public function test_the_office_can_link_the_member_to_a_yahrzeit_already_in_the_list(): void
    {
        [$member, $sibling] = [$this->member(), $this->member()];
        $existing = Yahrzeit::factory()->create(['name' => 'Sara Kohen', 'hebrew_day_of_death' => 10, 'hebrew_month_of_death' => 'Shevat']);
        $existing->members()->attach($sibling, ['relationship' => 'Mother']);
        $yahrzeit = $this->submitted($member);

        $this->actingAs($this->admin())->get('/admin/yahrzeits/review')->assertInertia(fn (Assert $page) => $page
            ->component('yahrzeits/review')
            ->has('yahrzeits.data', 1)
            ->where('yahrzeits.data.0.members.0.id', $member->id)
            ->where('yahrzeits.data.0.matches.0.id', $existing->id));
        $this->get('/admin/yahrzeits')->assertInertia(fn (Assert $page) => $page->where('awaitingReview', 1));

        $this->post("/admin/yahrzeits/review/{$yahrzeit->id}/accept", ['existing_id' => $existing->id])->assertSessionHas('success');
        $this->assertSame(1, Yahrzeit::withoutGlobalScopes()->count());
        $this->assertSame('Mother', $member->yahrzeits()->sole()->pivot->relationship);
        $this->assertSame(2, $existing->members()->count());
    }

    public function test_only_staff_with_the_permission_can_review(): void
    {
        $member = $this->member();
        $yahrzeit = $this->submitted($member);

        $this->get('/admin/yahrzeits/review')->assertStatus(403);
        $this->post("/admin/yahrzeits/review/{$yahrzeit->id}/accept")->assertStatus(403);
        $this->assertSame(0, Yahrzeit::count());
    }

    public function test_members_cannot_touch_other_peoples_or_official_dates(): void
    {
        [$member, $other] = [$this->member(), $this->member()];
        $yahrzeit = $this->submitted($member);
        $this->add($member, ['type' => 'birthday', 'name' => 'Leah']);
        $event = PersonalEvent::sole();

        $this->actingAs($other->user);
        $this->put("/member/my-dates/yahrzeits/{$yahrzeit->id}", $this->input())->assertNotFound();
        $this->delete("/member/my-dates/yahrzeits/{$yahrzeit->id}")->assertNotFound();
        $this->put("/member/my-dates/events/{$event->id}", $this->input(['type' => 'birthday']))->assertNotFound();
        $this->delete("/member/my-dates/events/{$event->id}")->assertNotFound();
        $this->get('/member/my-dates')->assertInertia(fn (Assert $page) => $page->has('dates', 0));

        $yahrzeit->forceFill(['review_status' => Yahrzeit::OFFICIAL])->save();
        $this->actingAs($member->user);
        $this->put("/member/my-dates/yahrzeits/{$yahrzeit->id}", $this->input())->assertNotFound();
        $this->delete("/member/my-dates/yahrzeits/{$yahrzeit->id}")->assertNotFound();

        $this->put("/member/my-dates/events/{$event->id}", $this->input(['type' => 'yahrzeit']))->assertSessionHasErrors('type');
        $this->delete("/member/my-dates/events/{$event->id}")->assertSessionHas('success');
        $this->assertSame(0, PersonalEvent::count());
    }

    public function test_birthdays_are_not_in_the_audit_log_the_office_reads(): void
    {
        $this->add($this->member(), ['type' => 'birthday', 'name' => 'Secret Person']);

        $this->assertSame(1, PersonalEvent::count());
        $this->assertStringNotContainsString('Secret Person', AuditLog::all()->toJson());
    }

    public function test_deleting_a_member_deletes_only_their_unofficial_yahrzeits(): void
    {
        $member = $this->member();
        Yahrzeit::factory()->create(['name' => 'Official'])->members()->attach($member, ['relationship' => 'Father']);
        $this->submitted($member);

        $member->delete();
        $this->assertSame(['Official'], Yahrzeit::withoutGlobalScopes()->pluck('name')->all());
    }

    public function test_a_civil_yahrzeit_is_converted_and_one_with_only_a_hebrew_date_shows_everywhere(): void
    {
        $member = $this->member();
        $this->add($member, ['calendar' => 'gregorian', 'year' => 2020, 'month' => '1', 'day' => 15]);
        $converted = Yahrzeit::unofficial()->sole();
        $this->assertSame([18, 'Tevet', 5780, '2020-01-15'], [$converted->hebrew_day_of_death, $converted->hebrew_month_of_death, $converted->hebrew_year_of_death, $converted->date_of_death->toDateString()]);

        Yahrzeit::factory()->create(['date_of_death' => null, 'hebrew_day_of_death' => 10, 'hebrew_month_of_death' => 'Shevat', 'hebrew_year_of_death' => null])
            ->members()->attach($member, ['relationship' => 'Father']);

        $this->get('/member/yahrzeits')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('yahrzeits', 1)->where('yahrzeits.0.next_occurrence', '2027-01-18')->where('yahrzeits.0.days_until', 17));
        $this->get('/member/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('yahrzeits.0.occurrence_date', '2027-01-18'));
        $this->get('/member/my-dates')->assertOk()->assertInertia(fn (Assert $page) => $page->has('dates', 2)->where('dates.0.next', '2027-01-18'));
        $this->actingAs($member->user, 'sanctum')->getJson(route('api.member.yahrzeits'))->assertOk()->assertJsonPath('yahrzeits.0.next_occurrence', '2027-01-18');
    }

    #[DataProvider('badDates')]
    public function test_impossible_dates_are_refused(array $date, string $field): void
    {
        $this->actingAs($this->member()->user)->post('/member/my-dates', $this->input($date))->assertSessionHasErrors($field);
        $this->assertSame(0, Yahrzeit::withoutGlobalScopes()->count());
    }

    public static function badDates(): array
    {
        return [
            'no 30 Tevet' => [['day' => 30, 'month' => 'Tevet'], 'day'],
            'short Cheshvan' => [['day' => 30, 'month' => 'Cheshvan', 'year' => 5786], 'day'],
            'Adar in a leap year' => [['month' => 'Adar', 'year' => 5784], 'month'],
            'Adar I in a regular year' => [['month' => 'Adar I', 'year' => 5785], 'month'],
            'future Hebrew date' => [['year' => 5787], 'year'],
            'unknown month' => [['month' => 'Smarch'], 'month'],
            'civil yahrzeit without a year' => [['calendar' => 'gregorian', 'month' => '1'], 'year'],
            'February 30' => [['calendar' => 'gregorian', 'month' => '2', 'day' => 30, 'year' => 2020], 'day'],
            'February 29 in a regular year' => [['calendar' => 'gregorian', 'month' => '2', 'day' => 29, 'year' => 2021], 'day'],
            'future civil date' => [['calendar' => 'gregorian', 'month' => '2', 'day' => 1, 'year' => 2027], 'year'],
            'array month' => [['month' => ['Shevat']], 'month'],
            'no relationship' => [['relationship' => ''], 'relationship'],
        ];
    }

    public function test_yearly_dates_follow_their_calendar(): void
    {
        // 5786 is a regular year; 5787 is a leap year.
        $this->assertSame(['2026-03-03', '2027-03-23'], $this->dates(['day' => 14, 'month' => 'Adar'], '2026-01-01', '2027-12-31'));
        $this->assertSame(['2026-03-03', '2027-02-21'], $this->dates(['day' => 14, 'month' => 'Adar I'], '2026-01-01', '2027-12-31'));
        $this->assertSame(['2027-03-23'], $this->dates(['day' => 14, 'month' => 'Adar', 'year' => 5786], '2026-01-01', '2027-12-31'));
        $this->assertSame(['2027-02-28', '2028-02-29'], $this->dates(['calendar' => 'gregorian', 'day' => 29, 'month' => '2'], '2027-01-01', '2028-12-31'));
    }

    public function test_a_yahrzeit_is_not_observed_on_the_day_of_death(): void
    {
        $yahrzeit = Yahrzeit::factory()->make(['date_of_death' => '2027-01-18', 'hebrew_day_of_death' => 10, 'hebrew_month_of_death' => 'Shevat', 'hebrew_year_of_death' => null]);

        $dates = app(Occurrences::class)->ofYahrzeit($yahrzeit, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2028-12-31'));
        $this->assertSame(['2028-02-07'], array_map(fn ($date) => $date->toDateString(), $dates));
    }
}
