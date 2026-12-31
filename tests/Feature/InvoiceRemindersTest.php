<?php

namespace Tests\Feature;

use App\Mail\InvoiceReminderMail;
use App\Models\AutopayCharge;
use App\Models\AutopayEnrollment;
use App\Models\EmailRecord;
use App\Models\Event;
use App\Models\EventRSVP;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\Member;
use App\Models\ParentModel;
use App\Models\Payment;
use App\Models\PdfTemplate;
use App\Models\Pledge;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoiceReminders\InvoiceKind;
use App\Services\InvoiceReminders\ReminderLetter;
use App\Services\InvoiceReminders\ReminderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Automated invoice reminders (issue #91). */
class InvoiceRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-01-01 13:00:00');
        Setting::set(ReminderPolicy::ENABLED, 'true');

        $this->member = $this->member(['first_name' => 'Sarah', 'last_name' => "O'Cohen", 'email' => 'sarah@example.com']);
    }

    private function member(array $attributes = []): Member
    {
        return Member::factory()->create($attributes + ['user_id' => User::factory()->create()->id, 'member_type' => 'member', 'deceased' => false]);
    }

    private function invoice(array $attributes = []): Invoice
    {
        $invoice = Invoice::create($attributes + [
            'member_id' => $this->member->id, 'invoice_number' => Invoice::generateInvoiceNumber(), 'invoice_date' => '2027-01-01',
            'due_date' => '2027-02-01', 'status' => 'open', 'subtotal' => 100, 'tax_amount' => 0, 'total' => 100, 'amount_paid' => 0,
        ]);
        $invoice->items()->create(['description' => 'Kiddush sponsorship', 'quantity' => 1, 'unit_price' => 100, 'total' => 100, 'amount_paid' => 0, 'sort_order' => 0]);

        return $invoice;
    }

    private function runOn(string $date): void
    {
        $this->travelTo($date.' 13:00:00');
        $this->artisan('invoices:send-reminders')->assertSuccessful();
    }

    /** @return list<int> */
    private function steps(Invoice $invoice): array
    {
        return $invoice->reminders()->reorder('id')->pluck('days_from_due')->all();
    }

    public function test_sends_each_step_on_its_day_and_never_twice(): void
    {
        $invoice = $this->invoice();

        $this->runOn('2027-01-24');
        Mail::assertNothingSent();

        for ($day = now()->addDay(); $day->lte('2027-06-01'); $day = $day->addDay()) {
            $this->runOn($day->toDateString());
            $this->runOn($day->toDateString());
        }

        $this->assertSame(
            ['2027-01-25' => -7, '2027-02-01' => 0, '2027-03-03' => 30, '2027-04-02' => 60, '2027-05-02' => 90],
            $invoice->reminders()->reorder('id')->get()->mapWithKeys(fn ($r) => [$r->sent_at->toDateString() => $r->days_from_due])->all(),
        );
        Mail::assertSentCount(5);
        $this->assertSame(5, EmailRecord::where('member_id', $this->member->id)->count());

        // A new due date starts no step over.
        $invoice->update(['due_date' => '2027-06-02']);
        $this->runOn('2027-06-02');
        Mail::assertSentCount(5);
    }

    public function test_the_email_has_the_balance_and_a_pay_link(): void
    {
        Setting::set('site_name', 'Beth & Shalom');
        $invoice = $this->invoice(['amount_paid' => 25, 'status' => 'partial']);
        $this->runOn('2027-03-03');

        Mail::assertSent(InvoiceReminderMail::class, function (InvoiceReminderMail $mail) use ($invoice) {
            $this->assertTrue($mail->hasTo('sarah@example.com'));
            $this->assertSame("Invoice {$invoice->invoice_number} from Beth & Shalom: 30 days overdue", $mail->subjectLine);
            $mail->assertSeeInHtml('$75.00');
            $mail->assertSeeInHtml('Kiddush sponsorship');
            $mail->assertSeeInHtml(url("/member/invoices/{$invoice->id}/pay"));
            $mail->assertSeeInHtml('Beth &amp; Shalom', false);
            $mail->assertDontSeeInHtml('{{', false);

            return true;
        });
    }

    public function test_uses_the_edited_template_and_leaves_out_the_pay_link_without_a_login(): void
    {
        PdfTemplate::where('slug', ReminderLetter::SLUG)->sole()->update(['html_content' => 'Shalom {{first_name}}, {{due_status}}.{{#if pay_url}} Pay: {{pay_url}}{{/if}}']);
        $this->member->update(['user_id' => null]);
        $this->invoice();
        $this->runOn('2027-02-01');

        Mail::assertSent(InvoiceReminderMail::class, fn ($mail) => $mail->body === 'Shalom Sarah, due today.');
    }

    public function test_skips_invoices_with_nothing_to_collect(): void
    {
        $this->invoice(['status' => 'draft']);
        $this->invoice(['status' => 'cancelled']);
        $this->invoice(['status' => 'paid', 'amount_paid' => 100]);
        $clearing = $this->invoice();
        Payment::create(['invoice_id' => $clearing->id, 'member_id' => $this->member->id, 'amount' => 100, 'payment_method' => 'ach', 'status' => Payment::STATUS_PENDING]);

        $this->runOn('2027-02-01');
        Mail::assertNothingSent();
        $this->assertSame(0, InvoiceReminder::count());
    }

    public function test_skips_members_who_opted_out_are_deceased_or_have_no_email(): void
    {
        $this->invoice(['member_id' => $this->member(['no_invoice_reminders' => true])->id]);
        $this->invoice(['member_id' => $this->member(['deceased' => true])->id]);
        $noEmail = $this->invoice(['member_id' => $this->member(['email' => null, 'user_id' => null])->id]);

        $this->travelTo('2027-02-01 13:00:00');
        $this->artisan('invoices:send-reminders')->expectsOutputToContain($noEmail->invoice_number)->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertSame(0, InvoiceReminder::count());
    }

    public function test_off_switch_and_invoice_types(): void
    {
        $pledge = $this->invoice(['invoiceable_type' => Pledge::class, 'invoiceable_id' => 1]);
        $other = $this->invoice();
        ReminderPolicy::save(false, [0], ['other'], 'Subject');
        $this->runOn('2027-02-01');
        Mail::assertNothingSent();

        ReminderPolicy::save(true, [0], ['other'], 'Subject');
        $this->runOn('2027-02-01');
        $this->assertSame([], $this->steps($pledge));
        $this->assertSame([0], $this->steps($other));
    }

    public function test_invoice_kinds(): void
    {
        $event = $this->invoice();
        EventRSVP::create(['event_id' => Event::factory()->create()->id, 'member_id' => $this->member->id, 'invoice_id' => $event->id, 'name' => 'Sarah', 'email' => 'sarah@example.com', 'status' => 'pending']);

        $this->assertSame(InvoiceKind::Event, InvoiceKind::of($event));
        $this->assertSame(InvoiceKind::Dues, InvoiceKind::of($this->invoice(['invoiceable_type' => Member::class, 'invoiceable_id' => $this->member->id])));
        $this->assertSame(InvoiceKind::Tuition, InvoiceKind::of($this->invoice(['invoiceable_type' => ParentModel::class, 'invoiceable_id' => 1])));
        $this->assertSame(InvoiceKind::Other, InvoiceKind::of($this->invoice()));
    }

    public function test_catches_up_a_missed_day_but_not_old_balances(): void
    {
        $missed = $this->invoice(['due_date' => '2027-02-01']);
        $old = $this->invoice(['due_date' => '2027-01-27']);
        $soon = $this->invoice(['due_date' => '2027-02-10']);

        // 3 days late for the due date, 8 days late, and 1 day late for "7 days before".
        $this->runOn('2027-02-04');
        $this->assertSame([0], $this->steps($missed));
        $this->assertSame([], $this->steps($old));
        $this->assertSame([-7], $this->steps($soon));
    }

    public function test_no_before_step_after_the_due_date_or_on_the_day_of_issue(): void
    {
        ReminderPolicy::save(true, [-1], ['other'], 'Subject');
        $late = $this->invoice(['due_date' => '2027-02-01']);
        $this->runOn('2027-02-02');
        $this->assertSame([], $this->steps($late));

        ReminderPolicy::save(true, [-7, 0], ['other'], 'Subject');
        $new = $this->invoice(['due_date' => '2027-02-08']);
        $this->runOn('2027-02-02');
        $this->runOn('2027-02-03');
        $this->assertSame([], $this->steps($new));
        $this->runOn('2027-02-08');
        $this->assertSame([0], $this->steps($new));
    }

    public function test_a_failed_send_is_tried_again_but_an_interrupted_one_is_not(): void
    {
        $failed = $this->invoice();
        $failed->reminders()->create(['days_from_due' => 0, 'email' => 'old@example.com', 'status' => InvoiceReminder::FAILED, 'error' => 'Connection refused']);
        $interrupted = $this->invoice();
        $interrupted->reminders()->create(['days_from_due' => 0, 'email' => 'sarah@example.com', 'status' => InvoiceReminder::SENDING]);

        $this->runOn('2027-02-02');

        Mail::assertSentCount(1);
        $this->assertSame([InvoiceReminder::SENT, null, 'sarah@example.com'], array_values($failed->reminders()->sole()->only(['status', 'error', 'email'])));
        $this->assertSame(InvoiceReminder::SENDING, $interrupted->reminders()->sole()->status);
    }

    public function test_a_mail_error_is_logged_on_the_invoice(): void
    {
        $invoice = $this->invoice();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection refused'));

        $this->travelTo('2027-02-01 13:00:00');
        $this->artisan('invoices:send-reminders')->assertFailed();
        $this->assertSame([InvoiceReminder::FAILED, 'Connection refused'], array_values($invoice->reminders()->sole()->only(['status', 'error'])));
    }

    public function test_autopay_invoices_are_left_alone_until_autopay_gives_up(): void
    {
        foreach (['payment_processor' => 'stripe', 'stripe_public_key' => 'pk_test_x', 'stripe_secret_key' => 'sk_test_x'] as $key => $value) {
            Setting::set($key, $value);
        }
        AutopayEnrollment::create(['member_id' => $this->member->id, 'starts_on' => '2027-01-01', 'authorization_text' => 'ok']);
        $invoice = $this->invoice();

        $this->runOn('2027-01-25');
        $charge = AutopayCharge::create(['invoice_id' => $invoice->id, 'status' => AutopayCharge::RETRYING, 'attempts' => 1, 'next_attempt_on' => '2027-02-04']);
        $this->runOn('2027-02-01');
        $charge->update(['status' => AutopayCharge::PROCESSING]);
        $this->runOn('2027-02-02');
        $this->assertSame([], $this->steps($invoice));

        $charge->update(['status' => AutopayCharge::FAILED]);
        $this->runOn('2027-03-03');
        $this->assertSame([30], $this->steps($invoice));
    }

    public function test_uses_the_synagogues_time_zone(): void
    {
        Setting::set('site_timezone', 'America/New_York');
        $invoice = $this->invoice();

        $this->travelTo('2027-01-25 03:00:00'); // still January 24 in New York
        $this->artisan('invoices:send-reminders')->assertSuccessful();
        $this->assertSame([], $this->steps($invoice));
    }

    public function test_dry_run_lists_without_sending(): void
    {
        Setting::set(ReminderPolicy::ENABLED, 'false');
        $invoice = $this->invoice();

        $this->artisan('invoices:send-reminders', ['--dry-run' => true, '--date' => '2027-03-03'])
            ->expectsOutputToContain($invoice->invoice_number)
            ->expectsOutputToContain('1 reminder(s) would be sent.')
            ->expectsOutputToContain('turned off')
            ->assertSuccessful();
        $this->artisan('invoices:send-reminders', ['--date' => '2027-03-03'])->assertFailed();

        Mail::assertNothingSent();
        $this->assertSame(0, InvoiceReminder::count());
    }

    public function test_settings_screen(): void
    {
        $this->actingAs(User::factory()->create(['roles' => ['member']]))->get('/admin/invoice-reminders')->assertForbidden();
        $this->actingAs(User::factory()->create(['roles' => ['admin']]));

        $this->get('/admin/invoice-reminders')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/invoice-reminders')->where('settings.days', [-7, 0, 30, 60, 90])->has('settings.kinds', count(InvoiceKind::cases())));

        $data = ['enabled' => true, 'days' => [45, -3, 0], 'kinds' => ['dues', 'other'], 'subject' => 'Please pay {{invoice_number}}'];
        $this->put('/admin/invoice-reminders', ['days' => [5, 5]] + $data)->assertSessionHasErrors('days.0');
        $this->put('/admin/invoice-reminders', ['days' => []] + $data)->assertSessionHasErrors('days');
        $this->put('/admin/invoice-reminders', $data)->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame([-3, 0, 45], ReminderPolicy::days());
        $this->assertTrue(ReminderPolicy::covers(InvoiceKind::Dues));
        $this->assertFalse(ReminderPolicy::covers(InvoiceKind::Pledge));

        $this->get('/admin/settings')->assertInertia(fn (Assert $page) => $page->missing('settings.'.ReminderPolicy::GROUP));
    }

    public function test_invoice_page_shows_history_and_the_member_form_saves_the_flag(): void
    {
        $invoice = $this->invoice();
        $this->runOn('2027-02-01');
        $this->actingAs(User::factory()->create(['roles' => ['admin']]));

        $this->put("/admin/members/{$this->member->id}", ['member_type' => 'member', 'first_name' => 'Sarah', 'last_name' => 'Cohen', 'no_invoice_reminders' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->member->fresh()->no_invoice_reminders);

        $this->get("/admin/invoices/{$invoice->id}")->assertInertia(fn (Assert $page) => $page
            ->has('invoice.reminders', 1)->where('invoice.reminders.0.days_from_due', 0)->where('invoice.reminders.0.status', 'sent')
            ->where('invoice.member.no_invoice_reminders', true));
    }
}
