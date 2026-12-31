<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CampaignEmail;
use App\Models\Committee;
use App\Models\EmailBounce;
use App\Models\EmailCampaign;
use App\Models\EmailDelivery;
use App\Models\EmailSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\User;
use App\Services\EmailDelivery\BouncedAddressException;
use App\Services\EmailDelivery\Bounces;
use App\Services\EmailDelivery\DeliverySettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Bridge\Mailgun\Transport\MailgunHttpTransport;
use Symfony\Component\Mailer\Bridge\Sendgrid\Transport\SendgridApiTransport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Campaign statistics and bounced addresses (issue #96). */
class EmailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const MAILGUN_KEY = 'mailgun-signing-key';

    private User $admin;

    private EmailCampaign $campaign;

    private CampaignEmail $email;

    private \OpenSSLAsymmetricKey $sendGridKey;

    protected function setUp(): void
    {
        parent::setUp();

        // "array" isn't a choice on the settings page, so the log provider stands in and writes nowhere.
        config(['logging.default' => 'null', 'mail.mailers.log' => ['transport' => 'array']]);
        $this->sendGridKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $publicKey = preg_replace('/-----.*?-----|\s/', '', openssl_pkey_get_details($this->sendGridKey)['key']);

        foreach ([
            'provider' => 'log', 'from_address' => 'office@shul.example', 'from_name' => 'Beth Shalom',
            'mailgun_webhook_signing_key' => self::MAILGUN_KEY, 'sendgrid_webhook_public_key' => $publicKey,
            DeliverySettings::TRACKING => '1',
        ] as $key => $value) {
            EmailSetting::set($key, $value);
        }

        $this->admin = User::factory()->admin()->create();
        $this->campaign = EmailCampaign::create(['name' => 'Weekly Bulletin', 'opt_in_type' => 'single', 'is_active' => true]);
        $this->email = $this->campaign->campaignEmails()->create(['subject' => 'Shabbat times', 'content' => '<a href="https://shul.example">Read</a>', 'status' => 'pending']);
    }

    private function subscriber(string $email): Member
    {
        $member = Member::factory()->create(['email' => $email, 'deceased' => false]);
        $this->campaign->subscribers()->attach($member->id, ['status' => 'confirmed', 'confirmed_at' => now()]);

        return $member;
    }

    private function send(): TestResponse
    {
        return $this->actingAs($this->admin)->post("/admin/campaigns/{$this->campaign->id}/send");
    }

    /** A delivery as it is just after sending. */
    private function delivery(string $email = 'reader@example.com'): EmailDelivery
    {
        $this->subscriber($email);
        $this->send();

        return EmailDelivery::where('email', $email)->sole();
    }

    /** @return list<Email> what went out */
    private function sentMail(): array
    {
        return Mail::mailer('log')->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage())->values()->all();
    }

    private function mailgun(array $event, string $key = self::MAILGUN_KEY): TestResponse
    {
        return $this->postJson('/webhooks/email/mailgun', [
            'signature' => ['timestamp' => '1800000000', 'token' => 'abc', 'signature' => hash_hmac('sha256', '1800000000abc', $key)],
            'event-data' => $event,
        ]);
    }

    private function sendGrid(array $events, string $changedAfterSigning = ''): TestResponse
    {
        $body = json_encode($events);
        openssl_sign('1800000000'.$body, $signature, $this->sendGridKey, OPENSSL_ALGO_SHA256);

        return $this->call('POST', '/webhooks/email/sendgrid', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => '1800000000',
        ], $body.$changedAfterSigning);
    }

    public function test_sending_records_each_subscriber_and_marks_the_email_sent(): void
    {
        $this->subscriber('a@example.com');
        $this->subscriber('b@example.com');

        $this->send()->assertSessionHas('success', 'Sent 1 campaign email(s) to 2 total recipients.');

        $this->assertSame([EmailDelivery::SENT, EmailDelivery::SENT], EmailDelivery::pluck('status')->all());
        $this->assertSame(2, EmailDelivery::whereNotNull('sent_at')->count());
        $this->assertSame('sent', $this->email->refresh()->status);

        $sent = $this->sentMail()[0];
        $this->assertSame(EmailDelivery::first()->token, $sent->getHeaders()->get('X-Metadata-delivery')->getBodyAsString());
    }

    public function test_an_interrupted_send_can_be_finished_without_emailing_anyone_twice(): void
    {
        $this->delivery('a@example.com');
        $this->email->refresh()->update(['status' => 'pending']);
        $this->subscriber('b@example.com');

        $this->send();

        $this->assertCount(2, $this->sentMail());
        $this->assertSame(2, EmailDelivery::count());
    }

    public function test_an_email_nobody_got_stays_pending_and_can_be_sent_again(): void
    {
        $this->subscriber('a@example.com');
        $broken = true;
        Event::listen(function (MessageSending $event) use (&$broken) {
            throw_if($broken, new \RuntimeException('Provider is down'));
        });

        $this->send()->assertSessionHas('error');
        $this->assertSame('pending', $this->email->refresh()->status);
        $this->assertSame('Provider is down', EmailDelivery::sole()->error);

        $broken = false;
        $this->send()->assertSessionHas('success');
        $this->assertSame('sent', $this->email->refresh()->status);
        $this->assertSame([EmailDelivery::SENT, null], [EmailDelivery::sole()->status, EmailDelivery::sole()->error]);
    }

    public function test_mailgun_reports_are_counted(): void
    {
        $delivery = $this->delivery();
        $event = ['recipient' => 'reader@example.com', 'user-variables' => ['delivery' => $delivery->token]];

        foreach (['delivered', 'opened', 'clicked', 'accepted'] as $type) {
            $this->mailgun($event + ['event' => $type])->assertNoContent();
        }

        $delivery->refresh();
        $this->assertSame(EmailDelivery::DELIVERED, $delivery->status);
        $this->assertNotNull($delivery->opened_at);
        $this->assertNotNull($delivery->clicked_at);
        $this->assertDatabaseCount('email_bounces', 0);
    }

    public static function mailgunFailures(): array
    {
        return [
            'hard bounce' => [['severity' => 'permanent', 'reason' => 'bounce'], EmailDelivery::BOUNCED],
            'on their bounce list' => [['severity' => 'permanent', 'reason' => 'suppress-bounce', 'delivery-status' => ['code' => 605]], EmailDelivery::BOUNCED],
            'bad address by code' => [['severity' => 'permanent', 'reason' => 'generic', 'delivery-status' => ['code' => 550, 'message' => '5.1.1 The email account does not exist']], EmailDelivery::BOUNCED],
            'still trying' => [['severity' => 'temporary', 'reason' => 'generic', 'delivery-status' => ['code' => 450, 'message' => '4.1.1 later']], EmailDelivery::SENT],
            'full mailbox, given up' => [['severity' => 'permanent', 'reason' => 'old', 'delivery-status' => ['code' => 452, 'message' => '4.2.2 over quota']], EmailDelivery::FAILED],
            'spam block naming an IP address' => [['severity' => 'permanent', 'reason' => 'espblock', 'delivery-status' => ['code' => 550, 'message' => '5.7.1 blocked 10.5.1.9']], EmailDelivery::FAILED],
            'unsubscribed there' => [['severity' => 'permanent', 'reason' => 'suppress-unsubscribe', 'delivery-status' => ['code' => 606]], EmailDelivery::FAILED],
        ];
    }

    #[DataProvider('mailgunFailures')]
    public function test_only_a_bad_address_counts_as_a_bounce_at_mailgun(array $failure, string $status): void
    {
        $delivery = $this->delivery();

        $this->mailgun($failure + ['event' => 'failed', 'recipient' => 'reader@example.com', 'user-variables' => ['delivery' => $delivery->token]])->assertNoContent();

        $this->assertSame($status, $delivery->refresh()->status);
        $this->assertDatabaseCount('email_bounces', $status === EmailDelivery::BOUNCED ? 1 : 0);
    }

    public function test_sendgrid_reports_are_counted(): void
    {
        $token = $this->delivery()->token;
        $blocked = $this->delivery2('blocked@example.com');
        $gone = $this->delivery2('gone@example.com');
        $listed = $this->delivery2('listed@example.com');

        $this->sendGrid([
            ['event' => 'delivered', 'email' => 'reader@example.com', 'delivery' => $token],
            ['event' => 'open', 'email' => 'reader@example.com', 'delivery' => $token, 'sg_machine_open' => true],
            ['event' => 'bounce', 'type' => 'blocked', 'email' => 'blocked@example.com', 'delivery' => $blocked->token, 'reason' => 'Mailbox full'],
            ['event' => 'bounce', 'type' => 'bounce', 'email' => 'Gone@Example.com', 'delivery' => $gone->token, 'reason' => 'No such user'],
            ['event' => 'dropped', 'reason' => 'Bounced Address', 'email' => 'listed@example.com', 'delivery' => $listed->token],
            ['event' => 'processed', 'email' => 'reader@example.com'],
            'nonsense',
        ])->assertNoContent();

        $statuses = EmailDelivery::pluck('status', 'email')->all();
        $this->assertSame([EmailDelivery::DELIVERED, EmailDelivery::FAILED, EmailDelivery::BOUNCED, EmailDelivery::BOUNCED],
            [$statuses['reader@example.com'], $statuses['blocked@example.com'], $statuses['gone@example.com'], $statuses['listed@example.com']]);
        $this->assertNull(EmailDelivery::where('token', $token)->value('opened_at'));
        $this->assertEqualsCanonicalizing(['gone@example.com', 'listed@example.com'], EmailBounce::pluck('email')->all());
    }

    private function delivery2(string $email): EmailDelivery
    {
        return EmailDelivery::create([
            'campaign_email_id' => $this->email->id, 'member_id' => $this->subscriber($email)->id,
            'email' => $email, 'token' => "token-{$email}", 'status' => EmailDelivery::SENT, 'sent_at' => now(),
        ]);
    }

    public function test_reports_that_the_provider_did_not_sign_are_refused(): void
    {
        $bounce = ['event' => 'failed', 'severity' => 'permanent', 'reason' => 'bounce', 'recipient' => 'reader@example.com'];

        $this->mailgun($bounce, 'wrong-key')->assertForbidden();
        $this->postJson('/webhooks/email/mailgun', ['event-data' => $bounce])->assertForbidden();
        $this->postJson('/webhooks/email/mailgun', ['signature' => ['timestamp' => [], 'token' => [], 'signature' => []]])->assertForbidden();
        $this->sendGrid([['event' => 'bounce', 'email' => 'reader@example.com']], ' ')->assertForbidden();
        $this->postJson('/webhooks/email/sendgrid', [])->assertForbidden();
        $this->post('/webhooks/email/postmark')->assertMethodNotAllowed();

        EmailSetting::set('mailgun_webhook_signing_key', '');
        $this->mailgun($bounce, '')->assertForbidden();
        EmailSetting::set('sendgrid_webhook_public_key', 'not a key');
        $this->sendGrid([['event' => 'bounce', 'email' => 'reader@example.com']])->assertForbidden();

        $this->assertDatabaseCount('email_bounces', 0);
    }

    public function test_reports_out_of_order_never_undo_a_bounce(): void
    {
        $delivery = $this->delivery();
        $event = ['recipient' => 'reader@example.com', 'user-variables' => ['delivery' => $delivery->token]];

        $this->mailgun($event + ['event' => 'failed', 'severity' => 'permanent', 'reason' => 'bounce', 'delivery-status' => ['message' => 'No such user']]);
        $this->mailgun($event + ['event' => 'failed', 'severity' => 'permanent', 'reason' => 'suppress-bounce', 'delivery-status' => ['message' => 'Previously bounced']]);
        $this->mailgun($event + ['event' => 'delivered']);

        $this->assertSame(EmailDelivery::BOUNCED, $delivery->refresh()->status);
        $this->assertSame('No such user', EmailBounce::sole()->reason);
    }

    public function test_opens_and_clicks_are_ignored_unless_tracking_is_on(): void
    {
        EmailSetting::set(DeliverySettings::TRACKING, '0');
        $delivery = $this->delivery();

        $this->mailgun(['event' => 'clicked', 'recipient' => 'reader@example.com', 'user-variables' => ['delivery' => $delivery->token]]);

        $this->assertNull($delivery->refresh()->clicked_at);
        $this->assertSame('opens=false; clicks=false', $this->sentMail()[0]->getHeaders()->get('X-Track')->getBodyAsString());
    }

    public function test_a_spam_complaint_unsubscribes_from_that_campaign_once(): void
    {
        $delivery = $this->delivery();
        $event = ['event' => 'complained', 'recipient' => 'reader@example.com', 'user-variables' => ['delivery' => $delivery->token]];
        $status = fn () => DB::table('campaign_subscriptions')->value('status');

        $this->mailgun($event);
        $this->assertSame('unsubscribed', $status());
        $this->assertDatabaseCount('email_bounces', 0);

        DB::table('campaign_subscriptions')->update(['status' => 'confirmed']);
        $this->mailgun($event);
        $this->assertSame('confirmed', $status());
    }

    public function test_a_bounced_address_is_skipped_by_the_next_campaign_email(): void
    {
        $this->subscriber('Gone@example.com');
        $this->subscriber('ok@example.com');
        app(Bounces::class)->add('gone@example.com', 'No such user');

        $this->send()->assertSessionHas('success', 'Sent 1 campaign email(s) to 1 total recipients. 1 skipped because their address bounced before.');

        $this->assertCount(1, $this->sentMail());
        $this->assertSame(EmailDelivery::SKIPPED, EmailDelivery::where('email', 'Gone@example.com')->value('status'));
        $this->assertSame('sent', $this->email->refresh()->status);
    }

    public function test_every_other_email_skips_bounced_addresses_too(): void
    {
        EmailSetting::configureMailer();
        app(Bounces::class)->add('gone@example.com', null);

        Mail::raw('Hello', fn ($m) => $m->to(['gone@example.com', 'ok@example.com'])->cc('GONE@example.com')->subject('Hi'));
        $sent = $this->sentMail()[0];
        $this->assertSame(['ok@example.com'], array_map(fn ($a) => $a->getAddress(), $sent->getTo()));
        $this->assertFalse($sent->getHeaders()->has('Cc'));

        $this->expectException(BouncedAddressException::class);
        Mail::raw('Hello', fn ($m) => $m->to('gone@example.com')->subject('Hi'));
    }

    public function test_password_resets_still_go_to_a_bounced_address(): void
    {
        $user = User::factory()->create(['email' => 'gone@example.com']);
        app(Bounces::class)->add('gone@example.com', null);

        $user->notify(new ResetPassword('token'));

        $this->assertCount(1, $this->sentMail());
    }

    public function test_one_bounced_member_does_not_stop_meeting_invitations_to_the_rest(): void
    {
        $committee = Committee::create(['name' => 'Ritual']);
        foreach (['gone@example.com', 'ok@example.com'] as $email) {
            $committee->members()->attach(Member::factory()->create(['email' => $email])->id, ['title' => 'Member', 'term_start_date' => now()->subYear()]);
        }
        $meeting = $committee->meetings()->create(['title' => 'Monthly', 'meeting_date' => now()->addWeek(), 'start_time' => '19:00', 'end_time' => '20:00']);
        app(Bounces::class)->add('gone@example.com', null);
        EmailSetting::configureMailer();

        $this->actingAs($this->admin)->post(route('meetings.send-invitations', ['type' => 'committee', 'id' => $committee->id, 'meeting' => $meeting->id]))
            ->assertRedirect()->assertSessionHas('success', 'Invitations sent to 1 members.');
    }

    public function test_an_invoice_is_saved_and_says_so_when_its_email_is_skipped(): void
    {
        $invoice = Invoice::factory()->create(['member_id' => $this->subscriber('gone@example.com')->id]);
        app(Bounces::class)->add('gone@example.com', null);
        EmailSetting::configureMailer();

        $response = $this->actingAs($this->admin)->put("/admin/invoices/{$invoice->id}", [
            'member_id' => $invoice->member_id, 'invoice_date' => '2027-01-05', 'due_date' => '2027-02-05', 'status' => 'open', 'tax_amount' => 0,
            'items' => [['description' => 'Dues', 'quantity' => 1, 'unit_price' => 50]], 'send_email' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertStringContainsString('could not be emailed: Not sent: an earlier email to this address bounced.', $response->getSession()->get('success'));
    }

    public function test_the_member_page_shows_a_bounce_and_the_office_can_clear_it(): void
    {
        $member = $this->subscriber('Gone@example.com');
        app(Bounces::class)->add('gone@example.com', 'No such user');
        $page = fn () => $this->actingAs($this->admin)->get("/admin/members/{$member->id}")->assertOk();

        $page()->assertInertia(fn (Assert $p) => $p->where('emailBounce.reason', 'No such user'));

        $this->delete("/admin/members/{$member->id}/email-bounce")->assertSessionHas('success');
        $page()->assertInertia(fn (Assert $p) => $p->where('emailBounce', null));
        $this->assertTrue(AuditLog::where('auditable_type', EmailBounce::class)->where('event', 'deleted')->exists());

        $this->delete("/admin/members/{$member->id}/email-bounce")->assertNotFound();
    }

    public function test_a_new_address_is_enough_to_email_the_member_again(): void
    {
        $member = $this->subscriber('gone@example.com');
        app(Bounces::class)->add('gone@example.com', null);
        $member->update(['email' => 'new@example.com']);

        $this->actingAs($this->admin)->get("/admin/members/{$member->id}")->assertInertia(fn (Assert $p) => $p->where('emailBounce', null));
        $this->send();
        $this->assertSame(EmailDelivery::SENT, EmailDelivery::sole()->status);
    }

    public function test_the_campaign_page_and_report_show_the_numbers(): void
    {
        $this->delivery2('a@example.com')->update(['status' => EmailDelivery::DELIVERED, 'opened_at' => now(), 'clicked_at' => now()]);
        $this->delivery2('b@example.com')->update(['status' => EmailDelivery::DELIVERED]);
        $this->delivery2('c@example.com')->update(['status' => EmailDelivery::BOUNCED]);
        $this->delivery2('d@example.com')->update(['status' => EmailDelivery::SKIPPED, 'sent_at' => null]);
        app(Bounces::class)->add('c@example.com', null);
        $numbers = ['sent' => 3, 'delivered' => 2, 'bounced' => 1, 'failed' => 0, 'skipped' => 1, 'opened' => 1, 'clicked' => 1, 'complained' => 0];

        $this->actingAs($this->admin)->get("/admin/campaigns/{$this->campaign->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where("stats.{$this->email->id}", $numbers)->where('bouncedEmails', ['c@example.com']));

        $report = "/admin/campaigns/{$this->campaign->id}/emails/{$this->email->id}/report";
        $this->get($report)->assertOk()->assertInertia(fn (Assert $p) => $p->component('campaigns/emails/report')
            ->where('stats', $numbers)->has('deliveries.data', 4)->missing('deliveries.data.0.token'));
        $this->get("{$report}?status=bounced")->assertInertia(fn (Assert $p) => $p->has('deliveries.data', 1));

        $other = EmailCampaign::create(['name' => 'Other', 'opt_in_type' => 'single']);
        $this->get("/admin/campaigns/{$other->id}/emails/{$this->email->id}/report")->assertNotFound();
        $this->actingAs(User::factory()->create())->get($report)->assertForbidden();
    }

    public function test_settings_save_the_keys_and_tracking_and_hide_the_secret(): void
    {
        $save = fn (array $data) => $this->actingAs($this->admin)->post('/admin/email-settings', $data + [
            'provider' => 'sendgrid', 'from_address' => 'office@shul.example', 'from_name' => 'Beth Shalom', 'sendgrid_api_key' => 'SG.x',
        ])->assertSessionHasNoErrors();

        $save(['mailgun_webhook_signing_key' => 'new-secret', 'track_opens_clicks' => false]);
        $this->assertFalse(DeliverySettings::tracking());
        $this->assertTrue(DeliverySettings::reporting());

        $save(['mailgun_webhook_signing_key' => '••••••••', 'track_opens_clicks' => true]);
        $this->assertTrue(DeliverySettings::tracking());
        $this->assertSame('new-secret', DeliverySettings::webhookKey('mailgun'));

        $this->get('/admin/email-settings')->assertDontSee('new-secret')->assertInertia(fn (Assert $p) => $p
            ->where('settings.mailgun_webhook_signing_key', '••••••••')->where('settings.track_opens_clicks', true)
            ->where('webhookUrls.sendgrid', url('webhooks/email/sendgrid')));
    }

    // SendGrid could be chosen on the settings page, but Laravel has no driver for it, so nothing was sent.
    public function test_sendgrid_can_be_used_to_send(): void
    {
        EmailSetting::set('provider', 'sendgrid');
        EmailSetting::set('sendgrid_api_key', 'SG.test');
        EmailSetting::configureMailer();

        $this->assertInstanceOf(SendgridApiTransport::class, Mail::mailer('sendgrid')->getSymfonyTransport());
    }

    /** What the providers are really sent: our token, and their own tracking switched off. */
    public function test_the_token_and_tracking_choice_reach_each_provider(): void
    {
        EmailSetting::set(DeliverySettings::TRACKING, '0');
        $delivery = $this->delivery();
        $message = $this->sentMail()[0];
        $requests = [];
        $record = function (string $method, string $url, array $options) use (&$requests) {
            $body = $options['body'];
            if ($body instanceof \Closure) {
                for ($text = ''; ($part = $body(16384)) !== ''; $text .= $part);
                $body = $text;
            }
            $requests[] = $body;

            return str_contains($url, 'sendgrid')
                ? new MockResponse('', ['http_code' => 202, 'response_headers' => ['x-message-id' => 'id']])
                : new MockResponse('{"id":"id"}');
        };

        (new SendgridApiTransport('key', new MockHttpClient($record)))->send($message);
        (new MailgunHttpTransport('key', 'mg.example.com', null, new MockHttpClient($record)))->send($message);

        $payload = json_decode($requests[0], true);
        $this->assertSame($delivery->token, $payload['personalizations'][0]['custom_args']['delivery']);
        $this->assertFalse($payload['tracking_settings']['open_tracking']['enable']);
        $this->assertFalse($payload['tracking_settings']['click_tracking']['enable']);
        $this->assertStringContainsString('X-Mailgun-Track-Clicks: no', $requests[1]);
        $this->assertStringContainsString($delivery->token, $requests[1]);
    }
}
