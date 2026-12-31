<?php

namespace Tests\Feature;

use App\Mail\YahrzeitReminderMail;
use App\Models\DeviceToken;
use App\Models\EmailRecord;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use App\Models\Yahrzeit;
use App\Models\YahrzeitReminder;
use App\Services\FirebaseService;
use App\Services\HebrewCalendarService;
use App\Services\YahrzeitReminders\ReminderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Automatic yahrzeit reminders (issue #92). 10 Shevat 5787 is January 18, 2027. */
class YahrzeitRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['firebase.credentials' => null]);
        $this->travelTo('2027-01-01 13:00:00');
        ReminderPolicy::save(true, [10, 3], ['email', 'push']);
    }

    private function mourner(array $attributes = []): Member
    {
        return Member::factory()->create($attributes + [
            'user_id' => User::factory()->create()->id, 'first_name' => 'David', 'last_name' => 'Cohen', 'email' => 'david@example.com', 'deceased' => false,
        ]);
    }

    private function yahrzeit(array $mourners, int $day = 10, ?string $month = 'Shevat'): Yahrzeit
    {
        $yahrzeit = Yahrzeit::factory()->create(['name' => 'Sarah Cohen', 'hebrew_day_of_death' => $day, 'hebrew_month_of_death' => $month]);
        foreach ($mourners as $mourner) {
            $yahrzeit->members()->attach($mourner, ['relationship' => 'Mother']);
        }

        return $yahrzeit;
    }

    private function runOn(string $date, bool $succeeds = true): void
    {
        $this->travelTo("{$date} 13:00:00");
        $command = $this->artisan('yahrzeits:send-reminders');
        $succeeds ? $command->assertSuccessful() : $command->assertFailed();
    }

    private function device(Member $member, string $token): void
    {
        DeviceToken::create(['user_id' => $member->user_id, 'token' => $token, 'is_active' => true]);
    }

    /** Turns push on, with a stand-in for Firebase that answers every send the same way. */
    private function fakePush(array $answer): MockInterface
    {
        config(['firebase.credentials' => ['project_id' => 'test']]);

        $firebase = $this->mock(FirebaseService::class);
        $firebase->shouldReceive('sendToTokens')->andReturn($answer)->byDefault();

        return $firebase;
    }

    public function test_each_mourner_gets_each_step_once_a_year(): void
    {
        $david = $this->mourner();
        $rachel = $this->mourner(['first_name' => 'Rachel', 'email' => 'rachel@example.com']);
        $this->yahrzeit([$david, $rachel]);

        for ($day = now(); $day->lte('2028-02-10'); $day = $day->copy()->addDay()) {
            $this->runOn($day->toDateString());
            $this->runOn($day->toDateString());
        }

        // 10 Shevat 5788 is February 7, 2028.
        $expected = ['2027-01-08', '2027-01-15', '2028-01-28', '2028-02-04'];
        foreach ([$david, $rachel] as $mourner) {
            $this->assertSame($expected, YahrzeitReminder::where('member_id', $mourner->id)->orderBy('id')->get()->map(fn ($r) => $r->sent_at->toDateString())->all());
            $this->assertSame(4, EmailRecord::where('member_id', $mourner->id)->count());
        }
        Mail::assertSentCount(8);
    }

    public function test_the_email_is_the_yahrzeit_letter_with_this_years_date(): void
    {
        $this->yahrzeit([$this->mourner()]);
        $this->runOn('2027-01-08');

        Mail::assertSent(YahrzeitReminderMail::class, function (YahrzeitReminderMail $mail) {
            $mail->assertSeeInHtml('January 18, 2027');
            $mail->assertSeeInHtml('In memory of your mother');

            return $mail->hasTo('david@example.com');
        });
    }

    public function test_nothing_goes_out_while_reminders_are_off(): void
    {
        $this->yahrzeit([$this->mourner()]);
        ReminderPolicy::save(false, [10], ['email']);

        $this->runOn('2027-01-08');

        Mail::assertNothingSent();
        $this->assertSame(0, YahrzeitReminder::count());
    }

    /** @return array<string, array{string, string, string}> month, a day to look from, the yahrzeit's date */
    public static function months(): array
    {
        // 5787 is a leap year; 5788 is not.
        return [
            'Adar, leap year' => ['Adar', '2027-01-01', '2027-02-17'],
            'Adar I, leap year' => ['Adar I', '2027-01-01', '2027-02-17'],
            'Adar II, leap year' => ['Adar II', '2027-01-01', '2027-03-19'],
            'Adar Sheni, leap year' => ['Adar Sheni', '2027-01-01', '2027-03-19'],
            'Adar, regular year' => ['Adar', '2028-01-01', '2028-03-08'],
            'Adar I, regular year' => ['Adar I', '2028-01-01', '2028-03-08'],
            'Adar II, regular year' => ['Adar II', '2028-01-01', '2028-03-08'],
            'Nisan, leap year' => ['Nisan', '2027-01-01', '2027-04-17'],
            'Nissan, leap year' => ['Nissan', '2027-01-01', '2027-04-17'],
            'month number from an import' => ['8', '2027-01-01', '2027-04-17'],
        ];
    }

    #[DataProvider('months')]
    public function test_the_month_is_observed_on_the_calendar_services_date(string $month, string $from, string $observed): void
    {
        $this->assertSame($observed, app(HebrewCalendarService::class)->getNextYahrzeitDate(10, $month, $from));

        $this->yahrzeit([$this->mourner()], 10, $month);
        $sendOn = now()->parse($observed)->subDays(10);

        $this->runOn($sendOn->copy()->subDay()->toDateString());
        Mail::assertNothingSent();
        $this->runOn($sendOn->toDateString());
        Mail::assertSentCount(1);
    }

    public function test_a_missed_reminder_goes_out_up_to_three_days_late(): void
    {
        $this->yahrzeit([$this->mourner()]);

        // The first was due on the 8th and the second on the 15th. By the 18th the yahrzeit has begun.
        foreach (['2027-01-11' => [10], '2027-01-12' => [], '2027-01-15' => [3], '2027-01-17' => [3], '2027-01-18' => []] as $day => $steps) {
            YahrzeitReminder::query()->delete();
            $this->runOn($day);
            $this->assertSame($steps, YahrzeitReminder::pluck('days_before')->all(), $day);
        }
    }

    public function test_a_failed_send_is_tried_again(): void
    {
        $this->yahrzeit([$this->mourner()]);
        $fake = Mail::getFacadeRoot();
        Mail::shouldReceive('to->send')->once()->andThrow(new \RuntimeException('Server is down'));
        $this->runOn('2027-01-08', succeeds: false);

        $reminder = YahrzeitReminder::sole();
        $this->assertSame([YahrzeitReminder::FAILED, 'email: Server is down', null], [$reminder->status, $reminder->error, $reminder->sent_at]);

        Mail::swap($fake);
        $this->runOn('2027-01-09');
        Mail::assertSentCount(1);
        $this->assertSame([YahrzeitReminder::SENT, null], [$reminder->refresh()->status, $reminder->error]);
    }

    public function test_deceased_and_unreachable_mourners_are_skipped(): void
    {
        $this->yahrzeit([
            $this->mourner(['deceased' => true]),
            $this->mourner(['first_name' => 'Noam', 'email' => null, 'user_id' => null]),
        ]);

        $this->travelTo('2027-01-08 13:00:00');
        $this->artisan('yahrzeits:send-reminders')->expectsOutputToContain('Noam Cohen (Sarah Cohen)')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, YahrzeitReminder::count());
    }

    public function test_push_and_email_are_one_reminder(): void
    {
        $member = $this->mourner();
        $this->device($member, 'phone');
        $this->device($member, 'tablet');
        $yahrzeit = $this->yahrzeit([$member]);

        $this->fakePush(['success' => 2, 'failed' => 0])->shouldReceive('sendToTokens')->once()->with(
            ['phone', 'tablet'],
            'Yahrzeit reminder: Sarah Cohen',
            '10 Shevat is Monday, January 18, beginning the evening before.',
            ['type' => 'yahrzeit', 'yahrzeit_id' => (string) $yahrzeit->id, 'date' => '2027-01-18'],
        )->andReturn(['success' => 2, 'failed' => 0]);

        $this->runOn('2027-01-08');
        $this->runOn('2027-01-09');

        Mail::assertSentCount(1);
        $this->assertSame('email,push', YahrzeitReminder::sole()->sent_by);
    }

    public function test_a_failed_push_does_not_repeat_the_email(): void
    {
        $member = $this->mourner();
        $this->device($member, 'phone');
        $this->yahrzeit([$member]);
        $this->fakePush(['success' => 0, 'failed' => 1]);

        $this->runOn('2027-01-08');
        $this->runOn('2027-01-09');

        Mail::assertSentCount(1);
        $reminder = YahrzeitReminder::sole();
        $this->assertSame([YahrzeitReminder::SENT, 'email', 'push: No device accepted the notification.'], [$reminder->status, $reminder->sent_by, $reminder->error]);
    }

    public function test_devices_firebase_no_longer_knows_are_turned_off(): void
    {
        $member = $this->mourner();
        $this->device($member, 'phone');
        $this->device($member, 'gone');

        $messaging = \Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')->once()->andReturn(MulticastSendReport::withItems([
            SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'phone'), []),
            SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, 'gone'), new NotFound('Requested entity was not found.')),
        ]));
        $firebase = (new \ReflectionClass(FirebaseService::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(FirebaseService::class, 'messaging'))->setValue($firebase, $messaging);

        $this->assertSame(['success' => 1, 'failed' => 1], $firebase->sendToTokens(['phone', 'gone'], 'Title', 'Body'));
        $this->assertSame(['phone'], $member->user->activeDeviceTokens()->pluck('token')->all());
    }

    public function test_push_only(): void
    {
        ReminderPolicy::save(true, [10], ['push']);
        $member = $this->mourner();
        $this->device($member, 'phone');
        $this->yahrzeit([$member]);
        $this->fakePush(['success' => 1, 'failed' => 0]);

        $this->runOn('2027-01-08');

        Mail::assertNothingSent();
        $this->assertSame('push', YahrzeitReminder::sole()->sent_by);
        $this->assertSame(0, EmailRecord::count());
    }

    public function test_today_is_the_synagogues_date(): void
    {
        Setting::set('site_timezone', 'America/Los_Angeles');
        $this->yahrzeit([$this->mourner()]);

        $this->travelTo('2027-01-08 05:00:00');
        $this->artisan('yahrzeits:send-reminders')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo('2027-01-08 13:00:00');
        $this->artisan('yahrzeits:send-reminders')->assertSuccessful();
        Mail::assertSentCount(1);
    }

    public function test_the_office_previews_upcoming_reminders(): void
    {
        $yahrzeit = $this->yahrzeit([$this->mourner()]);
        $this->yahrzeit([$this->mourner()], 10, 'Not a month');
        ReminderPolicy::save(false, [10, 3], ['email', 'push']);
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get('/admin/yahrzeit-reminders')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/yahrzeit-reminders')
            ->where('settings', ['enabled' => false, 'first' => 10, 'second' => 3, 'channels' => ['email', 'push']])
            ->where('pushReady', false)
            ->where('undated', 1)
            ->has('upcoming', 2)
            ->where('upcoming.0.send_on', '2027-01-08')
            ->where('upcoming.1.send_on', '2027-01-15')
            ->where('upcoming.0.observed_on', '2027-01-18')
            ->where('upcoming.0.yahrzeit_id', $yahrzeit->id)
            ->where('upcoming.0.email', 'david@example.com'));

        // One that went out leaves the preview and shows as sent.
        ReminderPolicy::save(true, [10, 3], ['email']);
        $this->runOn('2027-01-08');
        $this->actingAs($user)->get('/admin/yahrzeit-reminders')->assertInertia(fn (Assert $page) => $page
            ->has('upcoming', 1)->where('upcoming.0.send_on', '2027-01-15')
            ->has('recent', 1)->where('recent.0.status', 'sent'));
        Mail::assertSentCount(1);
    }

    public function test_dry_run_sends_nothing(): void
    {
        $this->yahrzeit([$this->mourner()]);

        $this->artisan('yahrzeits:send-reminders --dry-run --date=2027-01-08')->expectsOutputToContain('1 reminder(s) would be sent.')->assertSuccessful();
        $this->artisan('yahrzeits:send-reminders --date=2027-01-08')->assertFailed();

        Mail::assertNothingSent();
        $this->assertSame(0, YahrzeitReminder::count());
    }

    public function test_saving_settings(): void
    {
        $admin = User::factory()->admin()->create();
        $valid = ['enabled' => true, 'first' => 14, 'second' => '', 'channels' => ['email']];

        $this->actingAs($admin)->put('/admin/yahrzeit-reminders', $valid)->assertSessionHasNoErrors();
        $this->assertSame([[14], ['email']], [ReminderPolicy::days(), ReminderPolicy::channels()]);

        $this->put('/admin/yahrzeit-reminders', ['second' => 2] + $valid)->assertSessionHasNoErrors();
        $this->assertSame([14, 2], ReminderPolicy::days());

        $this->put('/admin/yahrzeit-reminders', ['second' => 14] + $valid)
            ->assertSessionHasErrors(['second' => 'The second reminder must be closer to the yahrzeit than the first.']);
        $this->put('/admin/yahrzeit-reminders', ['first' => 61] + $valid)->assertSessionHasErrors(['first' => 'Enter a number of days from 1 to 60.']);
        $this->put('/admin/yahrzeit-reminders', ['channels' => []] + $valid)->assertSessionHasErrors('channels');

        $this->actingAs(User::factory()->create())->get('/admin/yahrzeit-reminders')->assertForbidden();
    }
}
