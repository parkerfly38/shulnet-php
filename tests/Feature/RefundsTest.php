<?php

namespace Tests\Feature;

use App\Exports\GLBatchExport;
use App\Mail\BankPaymentFailedMail;
use App\Models\AuditLog;
use App\Models\AutopayCharge;
use App\Models\ChartOfAccount;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\FinancialReportService;
use App\Services\Fundraising\CampaignReportService;
use App\Services\Fundraising\PledgeService;
use App\Services\PayPalPaymentGateway;
use App\Services\StripePaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Refunding a payment from the invoice page: the books, double submits, unclear answers and the audit log. */
class RefundsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->admin = User::factory()->create(['roles' => ['admin'], 'name' => 'Rivka Office']);
        $this->member = Member::factory()->create(['user_id' => User::factory()->create()->id, 'member_type' => 'member']);
        $this->invoice = $this->invoice([['Dues', 100], ['Kiddush', 50]]);
    }

    /** @param  list<array{0: string, 1: float}>  $lines */
    private function invoice(array $lines, array $attributes = []): Invoice
    {
        $total = array_sum(array_column($lines, 1));
        $invoice = Invoice::create($attributes + [
            'member_id' => $this->member->id, 'invoice_number' => Invoice::generateInvoiceNumber(),
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addMonth()->toDateString(),
            'status' => 'open', 'subtotal' => $total, 'tax_amount' => 0, 'total' => $total, 'amount_paid' => 0,
        ]);
        foreach ($lines as $i => [$description, $amount]) {
            $invoice->items()->create(['description' => $description, 'quantity' => 1, 'unit_price' => $amount, 'total' => $amount, 'amount_paid' => 0, 'sort_order' => $i]);
        }

        return $invoice;
    }

    private function pay(float $amount, string $method = 'stripe', ?string $reference = 'pi_1', ?Invoice $invoice = null): Payment
    {
        $invoice ??= $this->invoice;
        $payment = Payment::create([
            'invoice_id' => $invoice->id, 'member_id' => $this->member->id, 'amount' => $amount,
            'payment_method' => $method, 'transaction_id' => $reference, 'status' => 'completed', 'paid_at' => now(),
        ]);
        $invoice->refresh()->applyPayment($payment);

        return $payment;
    }

    /** @param  array<string, mixed>|\Throwable  $answer */
    private function gateway(array|\Throwable $answer = ['success' => true, 'refund_id' => 're_1', 'status' => 'succeeded'], int $times = 1, string $class = StripePaymentGateway::class): void
    {
        $this->mock($class, function ($mock) use ($answer, $times) {
            $call = $mock->shouldReceive('refundPayment')->times($times);
            $answer instanceof \Throwable ? $call->andThrow($answer) : $call->andReturn($answer);
        });
    }

    private function refund(Payment $payment, float $amount, array $data = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->post("/admin/payments/{$payment->id}/refund", $data + [
            'amount' => $amount, 'reason' => 'Paid twice', 'method' => 'original', 'request_key' => (string) Str::uuid(),
        ]);
    }

    private function linesPaid(?Invoice $invoice = null): array
    {
        return ($invoice ?? $this->invoice)->items()->get()->map(fn ($i) => (float) $i->amount_paid)->all();
    }

    public function test_a_full_refund_reopens_the_invoice_and_records_a_negative_payment(): void
    {
        $payment = $this->pay(150);
        $this->mock(StripePaymentGateway::class, fn ($mock) => $mock->shouldReceive('refundPayment')->once()
            ->withArgs(fn ($id, $amount, $key) => $id === 'pi_1' && $amount === 150.0 && str_starts_with($key, 'refund-'))
            ->andReturn(['success' => true, 'refund_id' => 're_1', 'status' => 'succeeded']));

        $this->refund($payment, 150)->assertSessionHas('success');

        $refund = Payment::where('refund_of_id', $payment->id)->sole();
        $this->assertSame(['-150.00', 'completed', 're_1', 'stripe', 'Paid twice', $this->admin->id], [
            number_format((float) $refund->amount, 2, '.', ''), $refund->status, $refund->transaction_id, $refund->payment_method, $refund->refund_reason, $refund->refunded_by,
        ]);
        $this->invoice->refresh();
        $this->assertSame(['open', 0.0, [0.0, 0.0]], [$this->invoice->status, (float) $this->invoice->amount_paid, $this->linesPaid()]);
        $this->assertSame('completed', $payment->refresh()->status);
        $this->assertSame(0.0, $payment->refundableAmount());
    }

    public function test_partial_refunds_reopen_the_last_lines_first_and_stop_at_the_amount_paid(): void
    {
        $payment = $this->pay(150);
        $this->gateway(times: 2);

        $this->refund($payment, 60.25);
        $this->assertSame([89.75, 0.0], $this->linesPaid());
        $this->assertSame(['partial', 89.75], [$this->invoice->refresh()->status, (float) $this->invoice->amount_paid]);

        $this->refund($payment, 89.76)->assertSessionHas('error');
        $this->refund($payment, 89.75)->assertSessionHas('success');
        $this->assertSame('open', $this->invoice->refresh()->status);
    }

    public function test_refunding_an_overpayment_leaves_the_invoice_paid(): void
    {
        $this->pay(150);
        $extra = $this->pay(150, reference: 'pi_2');
        $this->gateway();

        $this->refund($extra, 150);

        $this->assertSame(['paid', 150.0, [100.0, 50.0]], [$this->invoice->refresh()->status, (float) $this->invoice->amount_paid, $this->linesPaid()]);
    }

    public function test_a_past_due_invoice_becomes_overdue_and_a_cancelled_one_stays_cancelled(): void
    {
        $this->gateway(times: 2);

        $late = $this->invoice([['Dues', 80]], ['due_date' => now()->subWeek()->toDateString()]);
        $this->refund($this->pay(80, reference: 'pi_a', invoice: $late), 80);
        $this->assertSame('overdue', $late->refresh()->status);

        $payment = $this->pay(150);
        $this->invoice->refresh()->update(['status' => 'cancelled']);
        $this->refund($payment, 150);
        $this->assertSame(['cancelled', 0.0], [$this->invoice->refresh()->status, (float) $this->invoice->amount_paid]);
    }

    public function test_a_refund_reduces_the_campaign_gift_the_pledge_and_the_tax_receipt(): void
    {
        $campaign = FundraisingCampaign::create(['name' => 'Roof', 'slug' => 'roof', 'goal_amount' => 1000, 'status' => 'active']);
        $pledge = app(PledgeService::class)->createPledge($campaign, [
            'member_id' => $this->member->id, 'amount' => 360, 'schedule' => 'one_time', 'installments' => 1, 'first_due_on' => now()->addMonth()->toDateString(),
        ]);
        $invoice = $pledge->invoiceItems()->sole()->invoice;
        $payment = $this->pay(360, invoice: $invoice);
        $this->assertSame('fulfilled', $pledge->refresh()->status);
        $this->gateway(times: 2);
        $reports = app(CampaignReportService::class);

        $this->refund($payment, 100);
        $this->assertSame(260.0, $reports->summary($campaign)['raised']);
        $this->assertSame(260.0, (float) $reports->giftsForYear(now()->year)->flatten()->sum('amount'));
        $this->assertSame(['active', 100.0], [$pledge->refresh()->status, $pledge->balance]);
        $this->assertStringContainsString('Paid twice', Gift::sole()->notes);

        $this->refund($payment, 260);
        $this->assertSame(0, Gift::count());
        $this->assertTrue($reports->giftsForYear(now()->year)->isEmpty());
        $this->assertSame('open', $invoice->refresh()->status);
    }

    public function test_a_gift_shrinks_when_its_invoice_was_edited_since(): void
    {
        $campaign = FundraisingCampaign::create(['name' => 'Roof', 'slug' => 'roof', 'goal_amount' => 1000, 'status' => 'active']);
        $pledge = app(PledgeService::class)->createPledge($campaign, [
            'member_id' => $this->member->id, 'amount' => 100, 'schedule' => 'one_time', 'installments' => 1, 'first_due_on' => now()->toDateString(),
        ]);
        $invoice = $pledge->invoiceItems()->sole()->invoice;
        $payment = $this->pay(100, invoice: $invoice);
        // What saving the invoice edit screen does.
        $invoice->items()->delete();
        $invoice->items()->create(['description' => 'Roof pledge', 'quantity' => 1, 'unit_price' => 100, 'total' => 100, 'amount_paid' => 100, 'sort_order' => 0]);
        $this->gateway();

        $this->refund($payment, 40);

        $this->assertSame([60.0, [60.0]], [(float) Gift::sole()->amount, $this->linesPaid($invoice)]);
    }

    public function test_sending_the_same_form_twice_refunds_once(): void
    {
        $payment = $this->pay(150);
        $this->gateway(times: 1);
        $key = ['request_key' => (string) Str::uuid()];

        $this->refund($payment, 50, $key)->assertSessionHas('success');
        $this->refund($payment, 50, $key)->assertSessionHas('success');

        $this->assertSame(1, $payment->refunds()->count());
        $this->assertSame(100.0, (float) $this->invoice->refresh()->amount_paid);
    }

    public function test_an_unclear_answer_blocks_more_refunds_until_staff_answer(): void
    {
        $payment = $this->pay(150);
        $this->gateway(new \RuntimeException('timed out'), times: 1);

        $this->refund($payment, 50)->assertSessionHas('error');
        $refund = $payment->refunds()->sole();
        $this->assertSame('processing', $refund->status);
        $this->assertSame(150.0, (float) $this->invoice->refresh()->amount_paid);
        // Never sent again: the mock allows one call.
        $this->refund($payment, 50)->assertSessionHas('error');

        $this->get("/admin/invoices/{$this->invoice->id}")->assertInertia(fn (Assert $page) => $page
            ->where("refunds.{$refund->id}.needs_answer", true)
            ->where("refunds.{$payment->id}.refundable", 100)
            ->where("refunds.{$payment->id}.processor", 'stripe'));

        $this->post("/admin/payments/{$refund->id}/refund/answer", ['went_through' => true])->assertSessionHas('success');
        $this->assertSame(['completed', 100.0], [$refund->refresh()->status, (float) $this->invoice->refresh()->amount_paid]);
        $this->post("/admin/payments/{$refund->id}/refund/answer", ['went_through' => false])->assertSessionHas('error');
        $this->assertSame('completed', $refund->refresh()->status);
    }

    public function test_answering_no_frees_the_money_and_a_refund_in_flight_cannot_be_answered(): void
    {
        $payment = $this->pay(150);
        $this->gateway(['success' => false, 'error' => 'no answer', 'unknown' => true]);
        $this->refund($payment, 150);
        $refund = $payment->refunds()->sole();

        $refund->update(['failure_reason' => null]);
        $this->post("/admin/payments/{$refund->id}/refund/answer", ['went_through' => false])->assertSessionHas('error');

        $this->travel(11)->minutes();
        $this->post("/admin/payments/{$refund->id}/refund/answer", ['went_through' => false])->assertSessionHas('success');
        $this->assertSame(['failed', 150.0], [$refund->refresh()->status, $payment->fresh()->refundableAmount()]);
    }

    public function test_a_refused_refund_changes_nothing(): void
    {
        $payment = $this->pay(150);
        $this->gateway(['success' => false, 'error' => 'Charge has been disputed.', 'unknown' => false]);

        $this->refund($payment, 150)->assertSessionHas('error', 'The refund did not go through: Charge has been disputed.');

        $this->assertSame('failed', $payment->refunds()->sole()->status);
        $this->assertSame(['paid', 150.0], [$this->invoice->refresh()->status, $payment->fresh()->refundableAmount()]);
        $this->assertFalse(AuditLog::where('event', 'refunded')->exists());
    }

    public function test_manual_refunds_are_only_recorded(): void
    {
        $check = $this->pay(50, 'check', null);
        $card = $this->pay(100);
        $this->gateway(times: 0);

        $this->refund($check, 50)->assertSessionHas('error');
        $this->refund($check, 50, ['method' => 'manual'])->assertSessionHas('success');
        $this->refund($card, 100, ['method' => 'manual'])->assertSessionHas('success');

        $this->assertSame(['check', 'other'], [$check->refunds()->sole()->payment_method, $card->refunds()->sole()->payment_method]);
        $this->assertSame(0.0, (float) $this->invoice->refresh()->amount_paid);
    }

    public function test_the_refund_goes_to_the_processor_that_took_the_payment(): void
    {
        Setting::set('payment_processor', 'stripe');
        $payment = $this->pay(150, 'paypal', null);
        // How PayPal payments were stored before their capture ID was read correctly.
        $payment->update(['payment_details' => ['purchase_units' => [['payments' => ['captures' => [['id' => 'CAP-9']]]]]]]);
        $this->mock(PayPalPaymentGateway::class, fn ($mock) => $mock->shouldReceive('refundPayment')->once()
            ->withArgs(fn ($id) => $id === 'CAP-9')->andReturn(['success' => true, 'refund_id' => 'R-1', 'status' => 'COMPLETED']));

        $this->refund($payment, 150)->assertSessionHas('success');
    }

    public function test_only_finance_staff_can_refund_and_pending_payments_and_refunds_cannot_be_refunded(): void
    {
        $payment = $this->pay(150);
        $this->gateway();

        $this->refund($payment, 10, as: User::find($this->member->user_id));
        $this->refund($payment, 10, as: User::factory()->create(['roles' => ['teacher']]));
        $this->assertSame(0, $payment->refunds()->count());

        $this->refund($payment, 10, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->refund($payment, 10)->assertSessionHas('success');
        $this->refund($payment->refunds()->sole(), 5)->assertSessionHas('error');

        $payment->update(['status' => 'pending']);
        $this->refund($payment, 10)->assertSessionHas('error');
        $this->assertSame(1, $payment->refunds()->count());
    }

    public function test_the_audit_log_says_who_refunded_what_and_why(): void
    {
        $payment = $this->pay(150);
        $this->gateway();
        $this->refund($payment, 25);

        $entry = AuditLog::where('event', 'refunded')->sole();
        $this->assertSame([$this->admin->id, 'Rivka Office', $payment->id], [$entry->user_id, $entry->user_name, $entry->auditable_id]);
        $this->assertSame(['25.00', 'Paid twice', 're_1'], [$entry->changes['refund_amount']['new'], $entry->changes['refund_reason']['new'], $entry->changes['transaction_id']['new']]);
    }

    public function test_autopay_leaves_a_refunded_invoice_alone(): void
    {
        $payment = $this->pay(150);
        $this->gateway();
        $this->refund($payment, 150);

        $this->assertSame(AutopayCharge::STOPPED, AutopayCharge::where('invoice_id', $this->invoice->id)->sole()->status);
    }

    public function test_reports_and_gl_exports_net_out_refunds(): void
    {
        $account = ChartOfAccount::create(['account_code' => '4000', 'account_name' => 'Dues', 'account_type' => 'revenue', 'is_active' => true]);
        $this->invoice->items()->update(['gl_account_id' => $account->id]);
        $payment = $this->pay(150);
        $this->gateway();
        $this->refund($payment, 60);

        $day = now()->toDateString();
        $report = app(FinancialReportService::class)->getPaymentMethodAnalysis($day, $day);
        $this->assertEquals([90, 1], [$report['total_revenue'], $report['total_transactions']]);

        $export = new GLBatchExport(now()->startOfDay(), now()->endOfDay());
        $rows = $export->collection()->map(fn ($row) => $export->map($row));
        $this->assertEquals([60, 150], [$rows->sum(fn ($r) => (float) $r[5]), $rows->sum(fn ($r) => (float) $r[6])]);
    }

    public function test_members_see_finished_refunds_only(): void
    {
        $payment = $this->pay(150);
        $this->gateway(['success' => false, 'error' => 'no', 'unknown' => false]);
        $this->refund($payment, 20);
        $this->refund($payment, 30, ['method' => 'manual']);

        $this->actingAs(User::find($this->member->user_id))->get("/member/invoices/{$this->invoice->id}")
            ->assertInertia(fn (Assert $page) => $page->has('invoice.payments', 2)->where('invoice.payments.1.amount', fn ($amount) => (float) $amount === -30.0));
    }

    public function test_a_refund_stripe_gives_up_on_goes_back_on_the_invoice_once(): void
    {
        Setting::set('stripe_webhook_secret', 'whsec_test');
        $payment = $this->pay(150);
        $this->gateway();
        $this->refund($payment, 60);

        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'refund.failed', 'data' => ['object' => ['id' => 're_1', 'object' => 'refund', 'status' => 'failed', 'failure_reason' => 'lost_or_stolen_card']]]);
        $time = time();
        foreach ([1, 2] as $delivery) {
            $this->call('POST', '/webhooks/stripe', server: [
                'HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$payload}", 'whsec_test'),
                'CONTENT_TYPE' => 'application/json',
            ], content: $payload)->assertOk();
        }

        $this->assertSame(['paid', 150.0, [100.0, 50.0]], [$this->invoice->refresh()->status, (float) $this->invoice->amount_paid, $this->linesPaid()]);
        $this->assertSame('failed', $payment->refunds()->sole()->status);
        Mail::assertSent(BankPaymentFailedMail::class, 1);
    }

    public function test_a_returned_debit_takes_off_only_what_was_not_refunded(): void
    {
        $this->pay(50, 'check', null);
        $debit = $this->pay(100);
        $this->gateway();
        $this->refund($debit, 40);

        $this->invoice->refresh()->reversePayment($debit->fresh(), 'returned');

        $this->assertSame(50.0, (float) $this->invoice->refresh()->amount_paid);
    }
}
