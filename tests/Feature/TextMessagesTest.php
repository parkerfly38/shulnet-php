<?php

namespace Tests\Feature;

use App\Mail\InvoiceReminderMail;
use App\Mail\TorahHonorMail;
use App\Models\AuditLog;
use App\Models\Committee;
use App\Models\Event;
use App\Models\EventRSVP;
use App\Models\GabbaiAssignment;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\Member;
use App\Models\Setting;
use App\Models\SmsBatch;
use App\Models\SmsConsent;
use App\Models\SmsMessage;
use App\Models\SmsStop;
use App\Models\User;
use App\Models\Yahrzeit;
use App\Models\YahrzeitReminder;
use App\Services\HonorEmailService;
use App\Services\InvoiceReminders\ReminderPolicy as InvoicePolicy;
use App\Services\Sms\Consents;
use App\Services\Sms\PhoneNumber;
use App\Services\Sms\SmsSettings;
use App\Services\YahrzeitReminders\ReminderPolicy as YahrzeitPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Text messages through Twilio (issue #95). */
class TextMessagesTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config(['firebase.credentials' => null]);
        // Noon in New York.
        $this->travelTo('2027-01-05 17:00:00');

        foreach ([
            'site_name' => 'Beth Shalom', 'site_timezone' => 'America/New_York',
            SmsSettings::ENABLED => 'true', SmsSettings::ACCOUNT_SID => 'AC123', SmsSettings::AUTH_TOKEN => self::TOKEN, SmsSettings::FROM => '+12125550100',
        ] as $key => $value) {
            Setting::set($key, $value);
        }

        $this->admin = User::factory()->admin()->create();
    }

    private function member(?string $textsTo = null, array $attributes = []): Member
    {
        $member = Member::factory()->create($attributes + [
            'member_type' => 'member', 'deceased' => false, 'first_name' => 'David', 'last_name' => 'Cohen', 'phone1' => null, 'phone2' => null,
        ]);

        if ($textsTo !== null) {
            app(Consents::class)->optIn($member, $textsTo, SmsConsent::MEMBER);
        }

        return $member;
    }

    private function fakeTwilio(): void
    {
        $number = 0;
        Http::fake(['api.twilio.com/*' => function () use (&$number) {
            return Http::response(['sid' => 'SM'.++$number, 'status' => 'queued'], 201);
        }]);
    }

    private function send(array $data = []): TestResponse
    {
        return $this->actingAs($this->admin)->post('/admin/text-messages', $data + ['audience' => 'members', 'body' => 'Minyan needs two more at 6:30.']);
    }

    private function runQueue(): void
    {
        $this->artisan('sms:send')->assertSuccessful();
    }

    /** @return list<string> the numbers Twilio was asked to text, in order */
    private function texted(): array
    {
        return Http::recorded()->map(fn (array $pair) => $pair[0]['To'])->values()->all();
    }

    /** A webhook signed the way Twilio signs it. */
    private function webhook(string $path, array $fields, ?string $token = self::TOKEN, string $calledAs = 'https'): TestResponse
    {
        ksort($fields);
        $signed = 'https://localhost'.$path.collect($fields)->map(fn ($value, $name) => $name.$value)->implode('');

        return $this->call('POST', "{$calledAs}://localhost{$path}", $fields, [], [], [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            'HTTP_X_TWILIO_SIGNATURE' => base64_encode(hash_hmac('sha1', $signed, (string) $token, true)),
        ], http_build_query($fields));
    }

    private function reply(string $from, string $body, array $extra = []): void
    {
        $this->webhook('/webhooks/twilio/incoming', ['From' => $from, 'Body' => $body] + $extra)->assertOk()->assertHeader('Content-Type', 'text/xml; charset=UTF-8');
    }

    private function agrees(Member $member): bool
    {
        return app(Consents::class)->phoneFor($member) !== null;
    }

    // Consent

    public function test_only_members_who_agreed_get_a_text(): void
    {
        $this->fakeTwilio();
        $agreed = $this->member('212-555-0101');
        $this->member(null, ['phone1' => '212-555-0102']);
        $changedTheirMind = $this->member('212-555-0103');
        app(Consents::class)->optOut($changedTheirMind, SmsConsent::MEMBER);
        $this->member('212-555-0104')->update(['deceased' => true]);
        $this->member('212-555-0105', ['member_type' => 'former']);
        app(Consents::class)->stop('+12125550106');

        $this->send()->assertRedirect('/admin/text-messages/'.SmsBatch::sole()->id);
        $this->runQueue();
        $this->runQueue();

        $this->assertSame(['+12125550101'], $this->texted());
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC123/Messages.json'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('AC123:test-token'))
            && $request['From'] === '+12125550100'
            && $request['Body'] === "Beth Shalom: Minyan needs two more at 6:30.\nReply STOP to opt out.");

        $message = SmsMessage::sole();
        $this->assertSame([$agreed->id, 'sent', 'SM1'], [$message->member_id, $message->status, $message->twilio_sid]);
    }

    public function test_consent_is_checked_again_when_the_text_goes_out(): void
    {
        $this->fakeTwilio();
        $optedOut = $this->member('212-555-0101');
        $this->member('212-555-0102');
        $moved = $this->member('212-555-0103');
        $this->member('212-555-0104');
        $this->send();

        app(Consents::class)->optOut($optedOut, SmsConsent::MEMBER);
        $this->reply('+12125550102', 'STOP');
        app(Consents::class)->optIn($moved->fresh(), '212-555-0199', SmsConsent::MEMBER);
        $this->runQueue();

        $this->assertSame(['+12125550104'], $this->texted());
        $this->assertSame(['skipped', 'skipped', 'skipped', 'sent'], SmsMessage::orderBy('id')->pluck('status')->all());
    }

    public function test_nothing_is_sent_when_nobody_agreed(): void
    {
        $this->member(null, ['phone1' => '212-555-0101']);

        $this->send()->assertSessionHas('error');

        $this->assertSame(0, SmsBatch::count());
    }

    public function test_a_household_that_shares_a_phone_gets_one_text(): void
    {
        $this->fakeTwilio();
        $this->member('212-555-0101');
        $this->member('(212) 555 0101');

        $this->send();
        $this->runQueue();

        $this->assertSame(['+12125550101'], $this->texted());
    }

    /** @return array<string, array{string, bool}> the text, and whether it opts out */
    public static function replies(): array
    {
        return [
            'STOP' => ['STOP', true],
            'lower case with a period' => ['stop.', true],
            'spaces around it' => ['  Stop ', true],
            'STOP ALL' => ['Stop all', true],
            'UNSUBSCRIBE' => ['Unsubscribe', true],
            'part of a sentence' => ["I can't stop by tonight", false],
            'an answer' => ['Yes', false],
            'HELP' => ['HELP', false],
            'blank' => ['', false],
        ];
    }

    #[DataProvider('replies')]
    public function test_stop_by_text_ends_consent(string $text, bool $stops): void
    {
        $member = $this->member('212-555-0101');
        $spouse = $this->member('212-555-0101');
        $other = $this->member('212-555-0102');

        $this->reply('+12125550101', $text);

        $this->assertSame(! $stops, $this->agrees($member));
        $this->assertSame(! $stops, $this->agrees($spouse));
        $this->assertTrue($this->agrees($other));
        $this->assertSame($stops ? 'text' : 'member', $member->smsConsent()->sole()->source);
    }

    public function test_start_by_text_gives_consent(): void
    {
        $returning = $this->member('212-555-0101');
        $new = $this->member(null, ['phone2' => '(212) 555-0101']);
        $chose = $this->member('212-555-0109', ['phone1' => '212-555-0101']);
        $stranger = $this->member(null, ['phone1' => '212-555-0102']);
        $deceased = $this->member(null, ['phone1' => '212-555-0101', 'deceased' => true]);

        $this->reply('+12125550101', 'STOP');
        $this->reply('+12125550101', 'Start');

        $this->assertTrue($this->agrees($returning));
        $this->assertSame('+12125550101', app(Consents::class)->phoneFor($new));
        $this->assertSame('+12125550109', app(Consents::class)->phoneFor($chose));
        $this->assertFalse($this->agrees($stranger));
        $this->assertFalse($deceased->smsConsent()->exists());
        $this->assertSame(0, SmsStop::count());
    }

    public function test_yes_undoes_a_stop_but_is_otherwise_just_an_answer(): void
    {
        $member = $this->member(null, ['phone1' => '212-555-0101']);

        $this->reply('+12125550101', 'Yes');
        $this->assertFalse($this->agrees($member));

        $this->reply('+12125550101', 'STOP');
        $this->reply('+12125550101', 'Yes');
        $this->assertTrue($this->agrees($member));
    }

    public function test_twilios_own_reading_of_the_keyword_wins(): void
    {
        $member = $this->member('212-555-0101');

        $this->reply('+12125550101', 'Basta', ['OptOutType' => 'STOP']);

        $this->assertFalse($this->agrees($member));
    }

    public function test_only_start_from_the_phone_lifts_a_stop(): void
    {
        $member = $this->member('212-555-0101');
        $this->reply('+12125550101', 'STOP');

        $this->actingAs($this->admin)->put("/admin/members/{$member->id}/text-consent", ['opted_in' => true, 'phone' => '212-555-0101'])
            ->assertSessionHasErrors('phone');
        // Nor does entering the number on someone else's record.
        $this->actingAs($this->admin)->put('/admin/members/'.$this->member()->id.'/text-consent', ['opted_in' => true, 'phone' => '212-555-0101'])
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, app(Consents::class)->active()->count());
    }

    public function test_a_member_chooses_on_their_own_page(): void
    {
        $user = User::factory()->create();
        $member = $this->member(null, ['user_id' => $user->id, 'phone1' => '(212) 555-0101']);

        $this->actingAs($user)->get('/member/profile')->assertInertia(fn (Assert $page) => $page
            ->where('textConsent.opted_in', false)->where('textConsent.phone', '+12125550101'));

        $this->put('/member/text-consent', ['opted_in' => true, 'phone' => '555-0101'])->assertSessionHasErrors('phone');
        $this->put('/member/text-consent', ['opted_in' => true, 'phone' => '(212) 555-0101'])->assertSessionHasNoErrors();
        $this->assertSame('+12125550101', app(Consents::class)->phoneFor($member));
        $this->assertTrue(AuditLog::where('auditable_type', SmsConsent::class)->where('user_id', $user->id)->exists());

        $this->put('/member/text-consent', ['opted_in' => false, 'phone' => '']);
        $this->assertFalse($this->agrees($member));

        Setting::set(SmsSettings::ENABLED, 'false');
        $this->put('/member/text-consent', ['opted_in' => true, 'phone' => '(212) 555-0101'])->assertForbidden();
    }

    /** @return array<string, array{string, string, ?string}> country code, as written, as texted */
    public static function numbers(): array
    {
        return [
            'dashes' => ['1', '212-555-0101', '+12125550101'],
            'leading 1' => ['1', '1 (212) 555.0101', '+12125550101'],
            'international' => ['1', '+972 52-123-4567', '+972521234567'],
            'dialed abroad' => ['1', '011 972 52 123 4567', '+972521234567'],
            'no area code' => ['1', '555-0101', null],
            'impossible area code' => ['1', '112-555-0101', null],
            'extension' => ['1', '212-555-0101 x5', null],
            'blank' => ['1', '', null],
            'Israeli' => ['972', '052-123-4567', '+972521234567'],
            'Israeli with the code' => ['972', '972521234567', '+972521234567'],
            'Israeli dialing out' => ['972', '00 1 212 555 0101', '+12125550101'],
        ];
    }

    #[DataProvider('numbers')]
    public function test_phone_numbers_are_put_in_one_form(string $code, string $written, ?string $expected): void
    {
        Setting::set(SmsSettings::COUNTRY_CODE, $code);

        $this->assertSame($expected, PhoneNumber::normalize($written));
    }

    // Who gets it

    public function test_a_text_goes_to_the_chosen_group_only(): void
    {
        $committee = Committee::create(['name' => 'Ritual']);
        $event = Event::factory()->create();
        $current = $this->member('212-555-0101');
        $past = $this->member('212-555-0102');
        $registered = $this->member('212-555-0103', ['member_type' => 'contact']);
        $cancelled = $this->member('212-555-0104');
        $committee->members()->attach([$current->id => ['term_start_date' => '2026-01-01', 'term_end_date' => null], $past->id => ['term_start_date' => '2026-01-01', 'term_end_date' => '2026-12-31']]);
        $rsvp = fn (?Member $member, string $status) => EventRSVP::create([
            'event_id' => $event->id, 'member_id' => $member?->id, 'name' => 'x', 'email' => 'x@example.com', 'phone' => '212-555-0188', 'status' => $status,
        ]);
        $rsvp($registered, 'confirmed');
        $rsvp($cancelled, 'cancelled');
        $rsvp(null, 'confirmed');

        foreach ([
            [['audience' => 'committee', 'committee_id' => $committee->id], [$current->id], 0],
            [['audience' => 'event', 'event_id' => $event->id], [$registered->id], 1],
            [['audience' => 'chosen', 'member_ids' => [$past->id, $registered->id]], [$past->id, $registered->id], 0],
            [['audience' => 'members'], [$current->id, $past->id, $cancelled->id], 0],
        ] as [$audience, $expected, $guests]) {
            $this->actingAs($this->admin)->postJson('/admin/text-messages/count', $audience)
                ->assertOk()->assertExactJson(['members' => count($expected), 'texts' => count($expected), 'guests' => $guests]);
            $this->send($audience)->assertSessionHasNoErrors();
            $this->assertSame($expected, SmsBatch::latest('id')->first()->messages()->orderBy('member_id')->pluck('member_id')->all());
        }
    }

    public function test_recent_and_coming_events_with_registrations_are_offered(): void
    {
        foreach (['2026-11-01' => 'Long ago', '2026-12-20' => 'Recent', '2027-02-01' => 'Coming', '2027-02-02' => 'Nobody yet'] as $date => $name) {
            $event = Event::factory()->create(['name' => $name, 'event_start' => "{$date} 19:00:00", 'event_end' => "{$date} 21:00:00"]);
            if ($name !== 'Nobody yet') {
                EventRSVP::create(['event_id' => $event->id, 'name' => 'x', 'email' => 'x@example.com', 'status' => 'confirmed']);
            }
        }

        $this->actingAs($this->admin)->get('/admin/text-messages')->assertInertia(fn (Assert $page) => $page
            ->where('events.0.name', 'Recent')->where('events.0.date', '2026-12-20')->where('events.1.name', 'Coming')->has('events', 2));
    }

    public function test_a_group_must_be_complete(): void
    {
        $this->send(['audience' => 'committee'])->assertSessionHasErrors('committee_id');
        $this->send(['audience' => 'event'])->assertSessionHasErrors('event_id');
        $this->send(['audience' => 'chosen'])->assertSessionHasErrors('member_ids');
        $this->send(['audience' => 'everyone'])->assertSessionHasErrors('audience');
        $this->send(['body' => ' '])->assertSessionHasErrors('body');
    }

    public function test_texting_needs_its_permission(): void
    {
        $gabbai = User::factory()->create(['roles' => ['gabbai']]);

        $this->actingAs($gabbai)->get('/admin/text-messages')->assertForbidden();
        $this->actingAs($gabbai)->post('/admin/text-messages', ['audience' => 'members', 'body' => 'Hi'])->assertForbidden();
    }

    // Quiet hours

    /** @return array<string, array{string, string, string, ?string}> start, end, UTC time, when it ends in New York (UTC-5) */
    public static function quietHours(): array
    {
        return [
            'evening' => ['21:00', '08:00', '2027-01-06 02:00:00', '2027-01-06 08:00'],
            'just before' => ['21:00', '08:00', '2027-01-06 01:59:00', null],
            'early morning' => ['21:00', '08:00', '2027-01-06 12:59:00', '2027-01-06 08:00'],
            'just after' => ['21:00', '08:00', '2027-01-06 13:00:00', null],
            'within a day' => ['13:00', '15:00', '2027-01-06 19:00:00', '2027-01-06 15:00'],
            'none' => ['', '', '2027-01-06 08:00:00', null],
        ];
    }

    #[DataProvider('quietHours')]
    public function test_quiet_hours_are_in_the_synagogues_time(string $start, string $end, string $now, ?string $until): void
    {
        Setting::set(SmsSettings::QUIET_START, $start);
        Setting::set(SmsSettings::QUIET_END, $end);
        $this->travelTo($now);

        $this->assertSame($until, SmsSettings::quietUntil()?->format('Y-m-d H:i'));
    }

    public function test_texts_wait_until_quiet_hours_end(): void
    {
        $this->fakeTwilio();
        $this->member('212-555-0101');
        $this->travelTo('2027-01-06 03:00:00');
        $this->send();

        $this->runQueue();
        Http::assertNothingSent();

        $this->travelTo('2027-01-06 13:00:00');
        $this->runQueue();
        $this->assertSame(['+12125550101'], $this->texted());
    }

    public function test_a_waiting_text_can_be_cancelled(): void
    {
        $this->fakeTwilio();
        $this->member('212-555-0101');
        $this->send();
        $batch = SmsBatch::sole();

        $this->actingAs($this->admin)->post("/admin/text-messages/{$batch->id}/cancel")->assertSessionHas('success');
        $this->runQueue();

        Http::assertNothingSent();
        $this->assertSame('cancelled', SmsMessage::sole()->status);
        $this->post("/admin/text-messages/{$batch->id}/cancel")->assertSessionHas('error');
    }

    public function test_old_news_is_not_sent(): void
    {
        $this->fakeTwilio();
        $this->member('212-555-0101');
        $this->send();
        Setting::set(SmsSettings::ENABLED, 'false');
        $this->runQueue();
        $this->assertSame('queued', SmsMessage::sole()->status);

        $this->travel(25)->hours();
        Setting::set(SmsSettings::ENABLED, 'true');
        $this->runQueue();

        Http::assertNothingSent();
        $this->assertSame('skipped', SmsMessage::sole()->status);
    }

    // What became of it

    public function test_each_recipients_delivery_is_logged(): void
    {
        $this->fakeTwilio();
        $this->member('212-555-0101');
        $this->member('212-555-0102');
        $this->send();
        $this->runQueue();
        [$first, $second] = SmsMessage::orderBy('id')->get()->all();

        $report = fn (SmsMessage $message, string $status, array $extra = []) => $this
            ->webhook("/webhooks/twilio/status/{$message->id}", ['MessageSid' => $message->twilio_sid, 'MessageStatus' => $status] + $extra)->assertNoContent();
        $report($first, 'delivered');
        $report($first, 'sent');
        $report($second, 'undelivered', ['ErrorCode' => '30006']);

        $this->actingAs($this->admin)->get('/admin/text-messages/'.SmsBatch::sole()->id)->assertInertia(fn (Assert $page) => $page
            ->component('admin/text-messages/log')
            ->where('batch.delivered', 1)->where('batch.failed', 1)->where('batch.sent', 0)
            ->where('messages.data.0.status', 'delivered')
            ->where('messages.data.1.status', 'undelivered')
            ->where('messages.data.1.error', 'This is a landline, or its carrier does not take texts.'));
        $this->get('/admin/text-messages/log?status=undelivered')->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 1)->where('messages.data.0.phone', '+12125550102'));
        $this->get("/admin/text-messages/log?member={$first->member_id}")->assertInertia(fn (Assert $page) => $page->has('messages.data', 1));
        $this->get('/admin/text-messages')->assertInertia(fn (Assert $page) => $page
            ->component('admin/text-messages/index')->where('batches.data.0.total', 2));
    }

    public function test_twilio_is_asked_to_report_only_to_an_address_it_can_reach(): void
    {
        $this->fakeTwilio();
        $this->member('212-555-0101');

        foreach (['http://localhost:8000' => null, 'https://shul.example.org' => 'https://shul.example.org/webhooks/twilio/status/'] as $site => $expected) {
            url()->useOrigin($site);
            $this->send();
            $this->runQueue();
            $this->assertSame($expected === null ? null : $expected.SmsMessage::max('id'), Http::recorded()->last()[0]['StatusCallback'] ?? null);
        }
    }

    public function test_webhooks_must_be_signed_by_twilio(): void
    {
        $member = $this->member('212-555-0101');
        $fields = ['From' => '+12125550101', 'Body' => 'STOP'];

        $this->webhook('/webhooks/twilio/incoming', $fields, 'wrong')->assertForbidden();
        $this->post('/webhooks/twilio/incoming', $fields)->assertForbidden();
        Setting::set(SmsSettings::AUTH_TOKEN, '');
        $this->webhook('/webhooks/twilio/incoming', $fields, '')->assertForbidden();
        $this->assertTrue($this->agrees($member));

        // Behind a proxy we see http, while Twilio signed the https address.
        Setting::set(SmsSettings::AUTH_TOKEN, self::TOKEN);
        $this->webhook('/webhooks/twilio/incoming', $fields, self::TOKEN, 'http')->assertOk();
        $this->assertFalse($this->agrees($member));
    }

    public function test_a_refused_text_is_logged_and_the_rest_still_go(): void
    {
        $this->member('212-555-0101');
        $stopped = $this->member('212-555-0102');
        $this->member('212-555-0103');
        $this->member('212-555-0104');
        Http::fake(fn (Request $request) => match ($request['To']) {
            '+12125550101' => Http::response(['code' => 21614, 'message' => 'not mobile'], 400),
            '+12125550102' => Http::response(['code' => 21610, 'message' => 'unsubscribed'], 400),
            '+12125550103' => throw new ConnectionException('timeout'),
            default => Http::response(['sid' => 'SM4'], 201),
        });

        $this->send();
        $this->runQueue();
        $this->runQueue();

        $this->assertSame(['failed', 'skipped', 'failed', 'sent'], SmsMessage::orderBy('id')->pluck('status')->all());
        // Without the one that got no answer.
        $this->assertCount(3, $this->texted());
        $this->assertFalse($this->agrees($stopped));

        // The one that timed out had reached Twilio after all.
        $lost = SmsMessage::where('phone', '+12125550103')->sole();
        $this->webhook("/webhooks/twilio/status/{$lost->id}", ['MessageSid' => 'SM3', 'MessageStatus' => 'delivered']);
        $this->assertSame(['delivered', null], [$lost->fresh()->status, $lost->fresh()->error]);
    }

    public function test_texts_wait_when_twilio_asks_for_a_pause(): void
    {
        $this->member('212-555-0101');
        $this->member('212-555-0102');
        Http::fakeSequence()->push(['code' => 20429], 429)->push(['sid' => 'SM1'], 201)->push(['sid' => 'SM2'], 201);
        $this->send();

        $this->runQueue();
        $this->assertSame(['queued', 'queued'], SmsMessage::pluck('status')->all());

        $this->runQueue();
        $this->assertSame(['sent', 'sent'], SmsMessage::pluck('status')->all());
    }

    // Reminders

    public function test_yahrzeit_reminders_can_go_by_text(): void
    {
        $this->travelTo('2027-01-08 13:00:00');
        YahrzeitPolicy::save(true, [10], ['text']);
        $agreed = $this->member('212-555-0101');
        $yahrzeit = Yahrzeit::factory()->create(['name' => 'Sarah Cohen', 'hebrew_day_of_death' => 10, 'hebrew_month_of_death' => 'Shevat']);
        $yahrzeit->members()->attach([$agreed->id => ['relationship' => 'Mother'], $this->member()->id => ['relationship' => 'Mother']]);

        $this->artisan('yahrzeits:send-reminders')->assertSuccessful();
        $this->artisan('yahrzeits:send-reminders')->assertSuccessful();

        $text = SmsMessage::sole();
        $this->assertSame([$agreed->id, 'yahrzeit'], [$text->member_id, $text->kind]);
        $this->assertStringContainsString('Yahrzeit reminder: Sarah Cohen. 10 Shevat is Monday, January 18, beginning the evening before.', $text->body);
        $this->assertSame('text', YahrzeitReminder::sole()->sent_by);
        Mail::assertNothingSent();
    }

    public function test_invoice_reminders_can_also_go_by_text(): void
    {
        InvoicePolicy::save(true, [0], ['other'], 'Subject', true);
        $both = $this->member('212-555-0101', ['email' => 'both@example.com']);
        $textOnly = $this->member('212-555-0102', ['email' => null, 'user_id' => null]);
        $emailOnly = $this->member(null, ['email' => 'email@example.com']);

        foreach ([$both, $textOnly, $emailOnly] as $member) {
            Invoice::create([
                'member_id' => $member->id, 'invoice_number' => Invoice::generateInvoiceNumber(), 'invoice_date' => '2027-01-05', 'due_date' => '2027-01-10',
                'status' => 'open', 'subtotal' => 100, 'tax_amount' => 0, 'total' => 100, 'amount_paid' => 25,
            ]);
        }

        $this->travelTo('2027-01-10 18:00:00');
        $this->artisan('invoices:send-reminders')->assertSuccessful();
        $this->artisan('invoices:send-reminders')->assertSuccessful();

        Mail::assertSent(InvoiceReminderMail::class, 2);
        $this->assertSame([$both->id, $textOnly->id], SmsMessage::where('kind', 'invoice')->orderBy('member_id')->pluck('member_id')->all());
        $this->assertStringContainsString('for $75.00 is due today.', SmsMessage::first()->body);
        $this->assertSame(['sent', 'sent', 'sent'], InvoiceReminder::pluck('status')->all());
    }

    public function test_honor_reminders_can_also_go_by_text(): void
    {
        $member = $this->member('212-555-0101', ['email' => null]);
        $honor = GabbaiAssignment::create(['date' => '2027-01-09', 'honor' => '3', 'member_id' => $member->id]);

        $this->artisan('honors:send-reminders')->assertSuccessful();
        $this->assertSame(0, SmsMessage::count());

        Setting::set(HonorEmailService::TEXT_REMINDERS, 'true');
        $this->artisan('honors:send-reminders')->assertSuccessful();
        $this->artisan('honors:send-reminders')->assertSuccessful();

        $this->assertStringContainsString('Reminder: your Torah honor is Aliyah 3 (Shlishi) on Saturday, January 9.', SmsMessage::sole()->body);
        $this->assertNotNull($honor->fresh()->reminded_at);
        Mail::assertNotSent(TorahHonorMail::class);
    }

    // Settings

    public function test_the_settings_page_checks_what_is_entered(): void
    {
        $save = fn (array $settings) => $this->actingAs($this->admin)->put('/admin/settings', ['settings' => $settings]);

        $save([SmsSettings::FROM => '212-555-0100'])->assertSessionHasErrors('settings.'.SmsSettings::FROM);
        $save([SmsSettings::ACCOUNT_SID => 'SK1'])->assertSessionHasErrors('settings.'.SmsSettings::ACCOUNT_SID);
        $save([SmsSettings::QUIET_START => '21:00', SmsSettings::QUIET_END => ''])->assertSessionHasErrors('settings.'.SmsSettings::QUIET_END);
        $save([SmsSettings::FROM => 'MG123', SmsSettings::QUIET_START => '', SmsSettings::QUIET_END => ''])->assertSessionHasNoErrors();
        $this->assertTrue(SmsSettings::usesMessagingService());
        $this->assertNull(SmsSettings::quietUntil());
    }
}
