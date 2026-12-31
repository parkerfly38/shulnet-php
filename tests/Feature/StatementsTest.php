<?php

namespace Tests\Feature;

use App\Mail\StatementMail;
use App\Models\ChartOfAccount;
use App\Models\Donor;
use App\Models\EmailRecord;
use App\Models\EmailSetting;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\ParentModel;
use App\Models\Payment;
use App\Models\PdfTemplate;
use App\Models\SeatAssignment;
use App\Models\Setting;
use App\Models\StatementSend;
use App\Models\User;
use App\Services\Fundraising\PledgeService;
use App\Services\Statements\AccountStatements;
use App\Services\Statements\StatementLetters;
use App\Services\Statements\TaxStatements;
use Carbon\CarbonImmutable;
use Database\Seeders\SeatingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Account statements, year-end tax statements, batch email and the member portal (issue #90). */
class StatementsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    private ChartOfAccount $donations;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-01-20 15:00:00');

        $this->admin = User::factory()->create(['roles' => ['admin']]);
        $this->member = $this->member(['first_name' => 'Sarah', 'last_name' => 'Cohen', 'email' => 'sarah@example.com']);
        $this->donations = ChartOfAccount::create(['account_code' => '4200', 'account_name' => 'Donations', 'account_type' => 'revenue', 'tax_deductible' => true]);
    }

    private function member(array $attributes = []): Member
    {
        return Member::factory()->create($attributes + ['user_id' => User::factory()->create()->id, 'member_type' => 'member']);
    }

    /** @param  list<array>  $lines  [description, amount, extra item attributes] */
    private function invoice(string $date, array $lines, array $attributes = []): Invoice
    {
        $total = array_sum(array_column($lines, 1));
        $invoice = Invoice::create($attributes + [
            'member_id' => $this->member->id, 'invoice_number' => Invoice::generateInvoiceNumber(), 'invoice_date' => $date,
            'due_date' => CarbonImmutable::parse($date)->addDays(30)->toDateString(),
            'status' => 'open', 'subtotal' => $total, 'tax_amount' => 0, 'total' => $total, 'amount_paid' => 0,
        ]);
        foreach ($lines as $i => $line) {
            $invoice->items()->create(($line[2] ?? []) + ['description' => $line[0], 'quantity' => 1, 'unit_price' => $line[1], 'total' => $line[1], 'amount_paid' => 0, 'sort_order' => $i]);
        }

        return $invoice;
    }

    private function pay(Invoice $invoice, float $amount, string $paidAt, array $attributes = []): Payment
    {
        $payment = Payment::create($attributes + [
            'invoice_id' => $invoice->id, 'member_id' => $invoice->member_id, 'amount' => $amount,
            'payment_method' => 'check', 'status' => 'completed', 'paid_at' => $paidAt,
        ]);
        $invoice->refresh()->applyPayment($payment);

        return $payment;
    }

    private function refund(Payment $payment, float $amount): void
    {
        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refund", [
            'amount' => $amount, 'reason' => 'Mistake', 'method' => 'manual', 'request_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');
    }

    private function account(string $from, string $to): array
    {
        return app(AccountStatements::class)->forMembers(collect([$this->member]), CarbonImmutable::parse($from), CarbonImmutable::parse($to))->first();
    }

    private function tax(int $year = 2026, ?string $key = null): ?array
    {
        return app(TaxStatements::class)->forYear($year, [$key ?? 'm'.$this->member->id])->first();
    }

    private function campaign(): FundraisingCampaign
    {
        return FundraisingCampaign::create(['name' => 'Building Fund', 'slug' => 'building', 'goal_amount' => 1000, 'status' => 'active']);
    }

    private function emailIsSetUp(): void
    {
        EmailSetting::set('provider', 'log');
        EmailSetting::set('from_address', 'office@example.com');
    }

    public function test_an_account_statement_reconciles_with_invoices_and_payments(): void
    {
        $old = $this->invoice('2025-11-01', [['Dues', 500]]);
        $this->pay($old, 200, '2025-12-15');
        $this->pay($old, 100, '2026-02-01');
        $new = $this->invoice('2026-03-10', [['Kiddush', 80], ['Yahrzeit plaque', 20]]);
        $this->pay($new, 100, '2026-03-20');
        $this->pay($this->invoice('2027-01-05', [['Next year', 40]]), 40, '2027-01-06');
        $this->invoice('2026-04-01', [['Not sent yet', 999]], ['status' => 'draft']);
        $this->invoice('2026-04-02', [['Called off', 888]], ['status' => 'cancelled']);

        $s = $this->account('2026-01-01', '2026-12-31');

        $this->assertSame([300.0, 100.0, 200.0, 200.0], [$s['opening'], $s['charges'], $s['payments'], $s['closing']]);
        $this->assertSame([200.0, 300.0, 200.0], array_column($s['lines'], 'balance'));
        $this->assertStringContainsString('Kiddush, Yahrzeit plaque', $s['lines'][1]['description']);
        $this->assertSame(['current' => 0.0, 'days_30' => 0.0, 'days_60' => 0.0, 'days_90' => 0.0, 'over_90' => 200.0], $s['aging']);

        // The period's totals are the invoices issued and money received in it, and today's balance is what the invoices say.
        $this->assertEquals(Payment::whereYear('paid_at', 2026)->sum('amount'), $s['payments']);
        $today = $this->account('2027-01-01', '2027-01-20');
        $this->assertSame($s['closing'], $today['opening']);
        $this->assertEquals(Invoice::whereNotIn('status', ['draft', 'cancelled'])->get()->sum->balance, $today['closing']);
    }

    public function test_aging_follows_due_dates_and_credits_are_shown_apart(): void
    {
        foreach (['2026-12-20' => 1, '2026-11-20' => 2, '2026-10-20' => 4, '2026-09-20' => 8, '2026-01-01' => 16] as $date => $amount) {
            $this->invoice($date, [['Fee', $amount]]);
        }
        $this->pay($this->invoice('2026-06-01', [['Fee', 10]]), 15, '2026-06-02');

        $s = $this->account('2026-01-01', '2026-12-31');

        $this->assertSame(['current' => 1.0, 'days_30' => 2.0, 'days_60' => 4.0, 'days_90' => 8.0, 'over_90' => 16.0], $s['aging']);
        $this->assertSame([5.0, 30.0], [$s['credit'], $s['overdue']]);
        $this->assertSame($s['closing'], array_sum($s['aging']) - $s['credit']);
    }

    public function test_refunds_returned_payments_and_typed_amounts_keep_the_balance_right(): void
    {
        $invoice = $this->invoice('2027-01-02', [['Fee', 100]]);
        $this->refund($this->pay($invoice, 100, '2027-01-03'), 30);

        $returned = $this->invoice('2027-01-04', [['Fee', 50]]);
        $payment = $this->pay($returned, 50, '2027-01-05', ['payment_method' => 'ach']);
        $returned->refresh()->reversePayment($payment, 'Insufficient funds');

        // Someone typed an amount paid on the invoice form, with no payment record.
        $this->invoice('2027-01-06', [['Fee', 60]], ['amount_paid' => 25, 'status' => 'partial']);
        Payment::create(['invoice_id' => $returned->id, 'member_id' => $this->member->id, 'amount' => 50, 'payment_method' => 'ach', 'status' => 'pending', 'paid_at' => now()]);

        $s = $this->account('2027-01-01', '2027-01-20');

        $this->assertSame([210.0, 95.0, 115.0, 50.0], [$s['charges'], $s['payments'], $s['closing'], $s['pending']]);
        $this->assertEquals(Invoice::all()->sum->balance, $s['closing']);
        $this->assertContains(-30.0, array_column($s['lines'], 'payment'));
    }

    public function test_the_tax_statement_leaves_out_what_is_not_deductible_and_takes_off_benefits(): void
    {
        $account = ['gl_account_id' => $this->donations->id];
        $this->pay($this->invoice('2026-05-01', [
            ['Aliyah pledge', 180, $account],
            ['Gala seat', 250, $account + ['benefit_value' => 90]],
            ['Kiddush cups', 40],
        ]), 470, '2026-05-10');

        // Tuition doesn't count, even on a donations account.
        $this->pay($this->invoice('2026-06-01', [['Tuition', 1000, $account]], ['invoiceable_type' => ParentModel::class, 'invoiceable_id' => 1]), 1000, '2026-06-02');

        app(PledgeService::class)->recordOfficeGift($this->campaign(), ['amount' => 100, 'method' => 'check', 'received_on' => '2026-07-01', 'benefit_value' => 25], null, ['member_id' => $this->member->id]);

        $s = $this->tax();

        $this->assertSame([530.0, 115.0, 415.0, 1040.0], [$s['given'], $s['benefit'], $s['deductible'], $s['other_total']]);
        $this->assertSame([180.0, 160.0, 75.0], array_column($s['contributions'], 'deductible'));
        $this->assertStringContainsString('Kiddush cups', $s['other'][0]['description']);

        $html = app(StatementLetters::class)->taxHtml($s);
        $this->assertStringContainsString('$115.00', $html);
        $this->assertStringContainsString('Tuition', $html);
        $this->assertStringNotContainsString('No goods or services', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_seats_never_count_as_deductible(): void
    {
        $this->seed(SeatingSeeder::class);
        $invoice = $this->invoice('2026-08-01', [['Seat A1', 300, ['gl_account_id' => $this->donations->id]], ['Donation', 18, ['gl_account_id' => $this->donations->id]]]);
        SeatAssignment::firstOrFail()->update(['invoice_id' => $invoice->id, 'invoice_item_id' => $invoice->items()->first()->id]);
        $this->pay($invoice, 318, '2026-08-02');

        $this->assertSame(18.0, $this->tax()['deductible']);
        $this->assertContains("Seat A1 (invoice {$invoice->invoice_number})", array_column($this->tax()['other'], 'description'));
    }

    public function test_part_payments_across_years_pay_the_benefit_first(): void
    {
        $invoice = $this->invoice('2025-12-01', [['Gala seat', 100, ['gl_account_id' => $this->donations->id, 'benefit_value' => 40]]]);
        $this->pay($invoice, 60, '2025-12-10');
        $this->pay($invoice, 40, '2026-01-10');

        $this->assertSame([60.0, 40.0, 20.0], [$this->tax(2025)['given'], $this->tax(2025)['benefit'], $this->tax(2025)['deductible']]);
        $this->assertSame([40.0, 0.0, 40.0], [$this->tax()['given'], $this->tax()['benefit'], $this->tax()['deductible']]);
    }

    public function test_pledge_payments_count_once_even_after_the_invoice_is_edited(): void
    {
        $campaign = $this->campaign();
        $campaign->update(['gl_account_id' => $this->donations->id]);
        app(PledgeService::class)->createPledge($campaign, ['member_id' => $this->member->id, 'amount' => 360, 'schedule' => 'one_time', 'installments' => 1, 'first_due_on' => '2026-08-01', 'pledged_on' => '2026-08-01', 'dedication_type' => 'none']);
        $invoice = Invoice::sole();
        $this->pay($invoice, 360, '2026-08-05');

        $this->assertSame([360.0, 0.0], [$this->tax()['given'], $this->tax()['other_total']]);

        // The invoice form replaces the lines, so the new one no longer points at the pledge.
        $invoice->items()->update(['pledge_id' => null]);
        $this->assertSame([360.0, 0.0], [$this->tax()['given'], $this->tax()['other_total']]);
    }

    public function test_a_refund_reduces_the_year_of_the_payment(): void
    {
        $payment = $this->pay($this->invoice('2026-05-01', [['Donation', 100, ['gl_account_id' => $this->donations->id]]]), 100, '2026-05-02');
        $this->refund($payment, 40);

        $this->assertSame(60.0, $this->tax()['deductible']);
        $this->assertNull($this->tax(2027));
    }

    public function test_dues_count_only_when_the_office_says_so(): void
    {
        $this->pay($this->invoice('2026-05-01', [['Family Membership Dues', 500]], ['invoiceable_type' => Member::class, 'invoiceable_id' => $this->member->id]), 500, '2026-05-02');
        $this->assertNull($this->tax());

        $this->actingAs($this->admin)->put('/admin/settings/membership-billing', [
            'billing_method' => 'anniversary', 'fixed_month' => 1, 'fixed_day' => 1, 'grace_period_days' => 30, 'auto_generate' => true, 'invoice_due_days' => 30, 'dues_tax_deductible' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->tax()['deductible']);
    }

    public function test_a_payment_belongs_to_the_day_it_was_in_the_synagogues_time_zone(): void
    {
        Setting::set('site_timezone', 'America/New_York');
        $line = fn (string $d) => [[$d, 100, ['gl_account_id' => $this->donations->id]]];
        // 9:00 PM in New York on December 31.
        $this->pay($this->invoice('2026-12-01', $line('Evening')), 100, '2027-01-01 02:00:00', ['payment_method' => 'stripe']);
        // The office typed January 1, stored as midnight.
        $this->pay($this->invoice('2026-12-01', $line('Typed')), 100, '2027-01-01');

        $this->travelTo('2027-01-01 03:00:00');
        Gift::create(['campaign_id' => $this->campaign()->id, 'member_id' => $this->member->id, 'amount' => 18, 'method' => 'online', 'received_on' => '2027-01-01', 'dedication_type' => 'none']);

        $this->assertSame(118.0, $this->tax()['given']);
        $this->assertSame(100.0, $this->tax(2027)['given']);
    }

    public function test_the_office_prints_statements_for_everyone_or_the_people_ticked(): void
    {
        $this->invoice('2026-05-01', [['Fee', 100]]);
        $paid = $this->member(['first_name' => 'Avi', 'last_name' => 'Levi']);
        $this->pay($this->invoice('2026-05-01', [['Donation', 50, ['gl_account_id' => $this->donations->id]]], ['member_id' => $paid->id]), 50, '2026-05-02');
        $period = 'from=2026-01-01&to=2026-12-31';

        $this->actingAs($this->admin)->get("/admin/statements?{$period}")->assertInertia(fn (Assert $page) => $page
            ->component('admin/statements/accounts')->has('rows', 2)->where('rows.0.name', 'Cohen, Sarah')->where('rows.0.closing', 100));
        $this->get("/admin/statements?{$period}&show=balance")->assertInertia(fn (Assert $page) => $page->has('rows', 1));
        $this->get("/admin/statements/print?{$period}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/admin/statements/print?{$period}&keys={$paid->id}&show=balance")->assertSessionHas('error');

        $this->get('/admin/statements/taxes?year=2026')->assertInertia(fn (Assert $page) => $page
            ->component('admin/statements/taxes')->has('rows', 1)->where('rows.0.deductible', 50)->where('rules.accounts', ['4200 - Donations']));
        $this->get("/admin/statements/taxes/print?year=2026&keys=m{$paid->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_batch_email_is_logged_and_the_scheduler_finishes_a_big_one(): void
    {
        $this->emailIsSetUp();
        foreach (range(1, 12) as $i) {
            $this->invoice('2026-05-01', [['Fee', 100]], ['member_id' => $this->member(['last_name' => "Member{$i}", 'email' => "m{$i}@example.com"])->id]);
        }
        $this->invoice('2026-05-01', [['Fee', 100]], ['member_id' => $this->member(['last_name' => 'NoEmail', 'email' => null])->id]);
        $form = ['from' => '2026-01-01', 'to' => '2026-12-31'];

        $this->actingAs($this->admin)->post('/admin/statements/email', $form)
            ->assertSessionHas('success', 'Emailed 10. 2 more will go out over the next few minutes. 1 have no email address; print those instead.');
        Mail::assertSent(StatementMail::class, 10);

        $this->artisan('statements:send')->assertSuccessful();
        $this->artisan('statements:send')->assertSuccessful();
        Mail::assertSent(StatementMail::class, 12);

        $this->assertSame(12, StatementSend::where('status', 'sent')->where('sent_by', $this->admin->id)->whereNotNull('sent_at')->count());
        $record = EmailRecord::firstOrFail();
        $this->assertSame(['office@example.com', 'm1@example.com'], [$record->from, EmailRecord::where('member_id', Member::where('last_name', 'Member1')->value('id'))->sole()->to]);
        $this->get('/admin/statements?from=2026-01-01&to=2026-12-31')->assertInertia(fn (Assert $page) => $page->where('rows.0.send.status', 'sent'));
    }

    public function test_nothing_is_sent_or_queued_until_email_is_set_up(): void
    {
        $this->invoice('2026-05-01', [['Fee', 100]]);

        $this->actingAs($this->admin)->post('/admin/statements/email', ['from' => '2026-01-01', 'to' => '2026-12-31'])
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'Email is not set up'));

        Mail::assertNothingSent();
        $this->assertSame(0, StatementSend::count());
    }

    public function test_a_failed_email_is_logged_with_the_reason_and_is_not_an_email_record(): void
    {
        $this->emailIsSetUp();
        $this->invoice('2026-05-01', [['Fee', 100]]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Mailbox unavailable'));

        $this->actingAs($this->admin)->post('/admin/statements/email', ['from' => '2026-01-01', 'to' => '2026-12-31'])->assertSessionHas('error');

        $this->assertSame(['failed', 'Mailbox unavailable'], [StatementSend::sole()->status, StatementSend::sole()->error]);
        $this->assertSame(0, EmailRecord::count());
    }

    public function test_a_non_member_donor_gets_a_tax_statement(): void
    {
        $this->emailIsSetUp();
        $donor = Donor::create(['first_name' => 'Dan', 'last_name' => 'Gold', 'email' => 'dan@example.com']);
        app(PledgeService::class)->recordOfficeGift($this->campaign(), ['amount' => 100, 'method' => 'check', 'received_on' => '2026-07-01'], null, ['donor_id' => $donor->id]);

        $this->actingAs($this->admin)->post('/admin/statements/taxes/email', ['year' => 2026, 'keys' => 'd'.$donor->id])->assertSessionHas('success');

        Mail::assertSent(StatementMail::class, fn (StatementMail $m) => $m->hasTo('dan@example.com') && str_contains($m->subjectLine, '2026 tax statement')
            && str_starts_with($m->pdfContent, '%PDF') && ! str_contains($m->render(), '/member/statements'));
        $this->assertSame($donor->id, StatementSend::sole()->donor_id);
    }

    public function test_the_templates_are_editable(): void
    {
        $this->pay($this->invoice('2026-05-01', [['<b>Fee</b>', 100, ['gl_account_id' => $this->donations->id]]]), 100, '2026-05-02');
        $letters = app(StatementLetters::class);

        foreach (['account-statement' => fn () => $letters->accountHtml($this->account('2026-01-01', '2026-12-31')), 'tax-statement' => fn () => $letters->taxHtml($this->tax())] as $slug => $html) {
            $this->assertStringContainsString('&lt;b&gt;Fee', $html());
            PdfTemplate::where('slug', $slug)->sole()->update(['html_content' => 'Shalom {{first_name}}']);
            $this->assertSame('Shalom Sarah', $html());
        }
    }

    public function test_members_download_only_their_own_statements(): void
    {
        $other = $this->member();
        $this->pay($this->invoice('2026-05-01', [['Donation', 100, ['gl_account_id' => $this->donations->id]]], ['member_id' => $other->id]), 100, '2026-05-02');
        $this->pay($this->invoice('2026-05-01', [['Donation', 40, ['gl_account_id' => $this->donations->id]]]), 40, '2026-05-02');

        $this->actingAs($this->member->user)->get('/member/statements')->assertInertia(fn (Assert $page) => $page
            ->component('member/statements')->has('taxYears', 1)->where('taxYears.0.given', 40)->where('balance', 0));
        $this->get('/member/statements/account?from=2026-01-01&to=2026-12-31')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/member/statements/tax/2026')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/member/statements/tax/2025')->assertNotFound();
        $this->get('/member/statements/tax/2027')->assertNotFound();

        $this->get('/admin/statements')->assertForbidden();
        $this->get('/admin/statements/taxes/print?year=2026')->assertForbidden();
    }

    public function test_the_invoice_form_saves_the_account_and_benefit_value(): void
    {
        $form = ['member_id' => $this->member->id, 'invoice_date' => '2026-05-01', 'due_date' => '2026-06-01', 'status' => 'open',
            'items' => [['description' => 'Gala', 'quantity' => 1, 'unit_price' => 250, 'gl_account_id' => $this->donations->id, 'benefit_value' => 90]]];

        $this->actingAs($this->admin)->post('/admin/invoices', $form)->assertSessionHasNoErrors();
        $item = Invoice::sole()->items()->sole();
        $this->assertSame([$this->donations->id, '90.00'], [$item->gl_account_id, $item->benefit_value]);

        $form['items'][0]['benefit_value'] = 75;
        $this->put('/admin/invoices/'.$item->invoice_id, $form)->assertSessionHasNoErrors();
        $this->assertSame('75.00', Invoice::sole()->items()->sole()->benefit_value);
    }
}
