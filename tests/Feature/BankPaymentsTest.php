<?php

namespace Tests\Feature;

use App\Mail\BankPaymentFailedMail;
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
use App\Services\Payments\AuthorizeNetEcheck;
use App\Services\Payments\BankPaymentException;
use App\Services\Payments\BankSettlement;
use App\Services\Payments\Contracts\ReportsSettlement;
use App\Services\Payments\StripeAch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BankPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Member $member;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->user = User::factory()->create();
        $this->member = Member::factory()->create(['user_id' => $this->user->id, 'member_type' => 'member', 'email' => 'payer@example.com']);
        $this->user->refresh();
        User::factory()->create(['roles' => ['admin'], 'email' => 'office@example.com']);

        $this->invoice = Invoice::create([
            'member_id' => $this->member->id,
            'invoice_number' => 'INV-000100',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
            'status' => 'open',
            'subtotal' => 1800,
            'tax_amount' => 0,
            'total' => 1800,
            'amount_paid' => 0,
        ]);
        $this->invoice->items()->create(['description' => 'Dues', 'quantity' => 1, 'unit_price' => 1800, 'total' => 1800, 'amount_paid' => 0, 'sort_order' => 0]);
    }

    private function useStripe(bool $ach = true): void
    {
        Setting::set('payment_processor', 'stripe');
        Setting::set('stripe_public_key', 'pk_test_x');
        Setting::set('stripe_secret_key', 'sk_test_x');
        Setting::set('stripe_webhook_secret', 'whsec_test');
        Setting::set('ach_enabled', $ach ? 'true' : 'false');
    }

    private function useAuthorizeNet(): void
    {
        Setting::set('payment_processor', 'authorize_net');
        Setting::set('ach_enabled', 'true');
        config(['services.authorize_net.api_login_id' => 'login', 'services.authorize_net.transaction_key' => 'key']);
    }

    private function stripeResult(string $id, bool $settled = false, array $extra = []): array
    {
        return ['transaction_id' => $id, 'settled' => $settled, 'details' => ['processor' => 'stripe', 'bank_name' => 'Test Bank', 'last4' => '6789'] + $extra];
    }

    /** Send a webhook signed the way Stripe signs it. */
    private function webhook(string $type, array $object): \Illuminate\Testing\TestResponse
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $time = time();
        $signature = hash_hmac('sha256', "{$time}.{$payload}", 'whsec_test');

        return $this->call('POST', '/webhooks/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function payByStripeBank(string $intent = 'pi_bank_1', float $amount = 1800): void
    {
        // Partial: the webhook's signature check stays real.
        $this->partialMock(StripeAch::class, function ($mock) use ($intent, $amount) {
            $mock->shouldReceive('confirmedIntent')
                ->withArgs(fn ($id, $amt, $meta) => $id === $intent && $amt == $amount && $meta['invoice_id'] === $this->invoice->id)
                ->andReturn($this->stripeResult($intent));
        });

        $this->actingAs($this->user)
            ->post("/member/invoices/{$this->invoice->id}/pay", ['method' => 'bank', 'amount' => $amount, 'payment_intent_id' => $intent])
            ->assertRedirect("/member/invoices/{$this->invoice->id}")
            ->assertSessionHas('success');
    }

    public function test_stripe_bank_intent_is_created_for_the_members_invoice(): void
    {
        $this->useStripe();
        $this->mock(StripeAch::class, fn ($mock) => $mock->shouldReceive('createIntent')
            ->withArgs(fn ($amount, $meta) => $amount == 500 && $meta === ['kind' => 'invoice', 'invoice_id' => $this->invoice->id, 'member_id' => $this->member->id])
            ->andReturn(['id' => 'pi_1', 'client_secret' => 'pi_1_secret']));

        $this->actingAs($this->user)
            ->postJson("/member/invoices/{$this->invoice->id}/pay/bank-intent", ['amount' => 500])
            ->assertOk()
            ->assertJson(['client_secret' => 'pi_1_secret']);

        $this->actingAs($this->user)
            ->postJson("/member/invoices/{$this->invoice->id}/pay/bank-intent", ['amount' => 5000])
            ->assertUnprocessable();
    }

    public function test_bank_payments_are_refused_when_ach_is_off(): void
    {
        $this->useStripe(ach: false);

        $this->actingAs($this->user)
            ->postJson("/member/invoices/{$this->invoice->id}/pay/bank-intent", ['amount' => 500])
            ->assertForbidden();

        $this->actingAs($this->user)
            ->post("/member/invoices/{$this->invoice->id}/pay", ['method' => 'bank', 'amount' => 500, 'payment_intent_id' => 'pi_x'])
            ->assertSessionHas('error');

        $this->assertSame(0, Payment::count());
    }

    public function test_invoice_shows_pending_until_the_stripe_webhook_settles_it(): void
    {
        $this->useStripe();
        $this->payByStripeBank();

        $payment = Payment::sole();
        $this->assertSame([Payment::STATUS_PENDING, 'ach'], [$payment->status, $payment->payment_method]);
        $this->assertSame('6789', $payment->payment_details['last4']);

        $invoice = $this->invoice->fresh();
        $this->assertSame('open', $invoice->status);
        $this->assertEquals(0, $invoice->amount_paid);
        $this->assertSame('pending', $invoice->displayStatus());
        $this->assertEquals(0, $invoice->payableBalance());

        $this->actingAs($this->user)
            ->get("/member/invoices/{$this->invoice->id}")
            ->assertInertia(fn (Assert $page) => $page->where('invoice.status', 'pending')->where('invoice.payable_balance', 0));

        // Nothing left to pay while the bank payment clears.
        $this->actingAs($this->user)->get("/member/invoices/{$this->invoice->id}/pay")->assertSessionHas('error');

        // Pending money is not in the payment-methods report yet.
        $this->assertSame([], app(FinancialReportService::class)->getPaymentMethodAnalysis(now()->subDay()->toDateString(), now()->addDay()->toDateString())['breakdown']);

        $this->webhook('payment_intent.succeeded', ['id' => 'pi_bank_1', 'object' => 'payment_intent', 'status' => 'succeeded'])->assertOk();
        $this->webhook('payment_intent.succeeded', ['id' => 'pi_bank_1', 'object' => 'payment_intent', 'status' => 'succeeded'])->assertOk();

        $payment->refresh();
        $this->assertSame(Payment::STATUS_COMPLETED, $payment->status);
        $this->assertNotNull($payment->settled_at);
        $invoice = $this->invoice->fresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(1800, $invoice->amount_paid); // applied once, though Stripe reported twice
        $this->assertSame('paid', $invoice->displayStatus());

        $report = app(FinancialReportService::class)->getPaymentMethodAnalysis(now()->subDay()->toDateString(), now()->addDay()->toDateString());
        $this->assertSame('Bank Account (ACH)', $report['breakdown'][0]['method']);
        $this->assertEquals(1800, $report['breakdown'][0]['total']);
        Mail::assertNothingSent();
    }

    public function test_a_failed_debit_leaves_the_invoice_open_and_tells_the_office_once(): void
    {
        $this->useStripe();
        $this->payByStripeBank();

        $failed = ['id' => 'pi_bank_1', 'object' => 'payment_intent', 'status' => 'requires_payment_method', 'last_payment_error' => ['message' => 'Insufficient funds.']];
        $this->webhook('payment_intent.payment_failed', $failed)->assertOk();
        $this->webhook('payment_intent.payment_failed', $failed)->assertOk();

        $payment = Payment::sole();
        $this->assertSame(Payment::STATUS_FAILED, $payment->status);
        $this->assertSame('Insufficient funds.', $payment->failure_reason);
        $this->assertSame('open', $this->invoice->fresh()->displayStatus());
        $this->assertEquals(1800, $this->invoice->fresh()->payableBalance());

        Mail::assertSent(BankPaymentFailedMail::class, 1);
        Mail::assertSent(BankPaymentFailedMail::class, fn ($mail) => $mail->hasTo('office@example.com')
            && ! $mail->hasTo('payer@example.com')
            && in_array('Reason: Insufficient funds.', $mail->lines, true));
    }

    public function test_a_return_after_settling_reopens_the_invoice(): void
    {
        $this->useStripe();
        $this->payByStripeBank();
        $this->webhook('payment_intent.succeeded', ['id' => 'pi_bank_1', 'object' => 'payment_intent', 'status' => 'succeeded'])->assertOk();
        $this->assertSame('paid', $this->invoice->fresh()->status);

        $this->webhook('charge.dispute.created', ['id' => 'dp_1', 'object' => 'dispute', 'payment_intent' => 'pi_bank_1', 'reason' => 'debit_not_authorized'])->assertOk();

        $invoice = $this->invoice->fresh();
        $this->assertSame('open', $invoice->status);
        $this->assertEquals(0, $invoice->amount_paid);
        $this->assertEquals(0, $invoice->items()->sum('amount_paid'));
        $this->assertSame(Payment::STATUS_REVERSED, Payment::sole()->status);
        Mail::assertSent(BankPaymentFailedMail::class, fn ($mail) => str_contains(implode(' ', $mail->lines), 'taken off the invoice'));
    }

    public function test_webhooks_with_a_bad_signature_are_rejected(): void
    {
        $this->useStripe();
        $this->payByStripeBank();

        $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=bad', 'CONTENT_TYPE' => 'application/json'],
            json_encode(['type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_bank_1']]]))
            ->assertStatus(400);

        $this->assertSame(Payment::STATUS_PENDING, Payment::sole()->status);
    }

    public function test_authorize_net_echeck_settles_through_the_reconcile_command(): void
    {
        $this->useAuthorizeNet();
        $echeck = $this->mock(AuthorizeNetEcheck::class);
        $echeck->shouldReceive('charge')
            ->withArgs(fn ($amount, $account) => $amount == 300 && $account['routing_number'] === '011000015' && $account['account_type'] === 'checking')
            ->andReturn(['transaction_id' => '6001', 'settled' => false, 'details' => ['processor' => 'authorize_net', 'last4' => '4321', 'account_type' => 'checking']]);

        $account = ['method' => 'bank', 'amount' => 300, 'account_name' => 'Pat Payer', 'routing_number' => '011000015', 'account_number' => '000123454321', 'account_type' => 'checking'];

        // The member must authorize the debit, and the routing number must be nine digits.
        $this->actingAs($this->user)->post("/member/invoices/{$this->invoice->id}/pay", $account)->assertSessionHasErrors('authorized');
        $this->actingAs($this->user)->post("/member/invoices/{$this->invoice->id}/pay", ['routing_number' => '1234', 'authorized' => '1'] + $account)->assertSessionHasErrors('routing_number');

        $this->actingAs($this->user)->post("/member/invoices/{$this->invoice->id}/pay", $account + ['authorized' => '1'])->assertSessionHas('success');

        $payment = Payment::sole();
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertStringNotContainsString('000123454321', json_encode($payment->payment_details));
        $this->assertSame('pending', $this->invoice->fresh()->displayStatus());

        $echeck->shouldReceive('settlementStatus')->with('6001')->andReturn(['status' => ReportsSettlement::PENDING, 'reason' => null])->once();
        $this->artisan('payments:reconcile-bank')->assertSuccessful();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $echeck->shouldReceive('settlementStatus')->with('6001')->andReturn(['status' => ReportsSettlement::SETTLED, 'reason' => null])->once();
        $this->artisan('payments:reconcile-bank')->assertSuccessful();
        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame('partial', $this->invoice->fresh()->status);
        $this->assertEquals(300, $this->invoice->fresh()->amount_paid);

        // Settled eChecks are still checked for a while, because banks can return them.
        $echeck->shouldReceive('settlementStatus')->with('6001')->andReturn(AuthorizeNetEcheck::statusFor('returnedItem'))->once();
        $this->artisan('payments:reconcile-bank')->assertSuccessful();
        $this->assertSame(Payment::STATUS_REVERSED, $payment->fresh()->status);
        $this->assertSame('open', $this->invoice->fresh()->status);
        Mail::assertSent(BankPaymentFailedMail::class, 1);
    }

    public function test_a_declined_echeck_records_nothing(): void
    {
        $this->useAuthorizeNet();
        $this->mock(AuthorizeNetEcheck::class)->shouldReceive('charge')->andThrow(new BankPaymentException('Invalid routing number.'));

        $this->actingAs($this->user)
            ->post("/member/invoices/{$this->invoice->id}/pay", ['method' => 'bank', 'amount' => 300, 'account_name' => 'Pat', 'routing_number' => '011000015', 'account_number' => '1234567', 'account_type' => 'checking', 'authorized' => '1'])
            ->assertSessionHas('error', 'Bank payment failed: Invalid routing number.');

        $this->assertSame(0, Payment::count());
    }

    public function test_returned_pledge_payment_removes_the_gift_and_reopens_the_pledge(): void
    {
        $campaign = FundraisingCampaign::create(['name' => 'Kol Nidre Appeal', 'slug' => 'kol-nidre', 'status' => 'active']);
        $pledge = app(PledgeService::class)->createPledge($campaign, ['member_id' => $this->member->id, 'amount' => 500, 'schedule' => 'one_time', 'installments' => 1, 'first_due_on' => now()->addMonth()->toDateString()]);
        $pledgeInvoice = $pledge->invoiceItems()->first()->invoice;

        $payment = Payment::create(['invoice_id' => $pledgeInvoice->id, 'member_id' => $this->member->id, 'amount' => 500, 'payment_method' => 'ach', 'transaction_id' => 'pi_p', 'status' => 'pending', 'payment_details' => ['processor' => 'stripe'], 'paid_at' => now()]);
        $settlement = app(BankSettlement::class);

        $settlement->apply('stripe', 'pi_p', ['status' => ReportsSettlement::SETTLED, 'reason' => null]);
        $this->assertSame('fulfilled', $pledge->fresh()->status);
        $this->assertSame(1, Gift::count());

        $settlement->apply('stripe', 'pi_p', ['status' => ReportsSettlement::RETURNED, 'reason' => 'Account closed.']);
        $this->assertSame('active', $pledge->fresh()->status);
        $this->assertSame(0, Gift::withoutGlobalScope('settled')->count());
        $this->assertSame('open', $pledgeInvoice->fresh()->status);
        $this->assertSame('Account closed.', $payment->fresh()->failure_reason);

        // Another processor's transaction with the same ID is left alone.
        $this->assertSame(0, $settlement->apply('authorize_net', 'pi_p', ['status' => ReportsSettlement::SETTLED, 'reason' => null]));
    }

    public function test_a_bank_gift_counts_toward_the_campaign_only_once_it_clears(): void
    {
        $this->useStripe();
        $campaign = FundraisingCampaign::create(['name' => 'Building Fund', 'slug' => 'building', 'status' => 'active', 'is_public' => true, 'goal_amount' => 10000]);
        $this->mock(StripeAch::class, function ($mock) use ($campaign) {
            $mock->shouldReceive('createIntent')->andReturn(['id' => 'pi_gift', 'client_secret' => 'pi_gift_secret']);
            $mock->shouldReceive('confirmedIntent')
                ->withArgs(fn ($id, $amount, $meta) => $id === 'pi_gift' && $amount == 250 && $meta === ['kind' => 'gift', 'campaign_id' => $campaign->id])
                ->andReturn($this->stripeResult('pi_gift'));
        });

        $this->postJson('/give/building/bank-intent', ['amount' => 250])->assertOk()->assertJson(['client_secret' => 'pi_gift_secret']);

        $this->post('/give/building', [
            'method' => 'bank', 'amount' => 250, 'payment_intent_id' => 'pi_gift', 'authorized' => '1',
            'first_name' => 'Dana', 'last_name' => 'Donor', 'email' => 'dana@example.com',
        ])->assertRedirect('/give/building')->assertSessionHas('gift_thanks.pending', true);

        $reports = app(CampaignReportService::class);
        $this->assertEquals(0, $reports->summary($campaign)['raised']);
        $this->assertSame(0, Gift::count());
        $this->assertSame(Gift::SETTLEMENT_PENDING, Gift::withoutGlobalScope('settled')->sole()->settlement_status);

        app(BankSettlement::class)->apply('stripe', 'pi_gift', ['status' => ReportsSettlement::SETTLED, 'reason' => null]);

        $this->assertEquals(250, $reports->summary($campaign)['raised']);
        $this->assertNull(Gift::sole()->settlement_status);
    }

    public function test_a_failed_bank_gift_never_counts_and_tells_the_office(): void
    {
        $campaign = FundraisingCampaign::create(['name' => 'Building Fund', 'slug' => 'building', 'status' => 'active']);
        Gift::create(['campaign_id' => $campaign->id, 'amount' => 100, 'received_on' => now()->toDateString(), 'method' => 'online', 'reference' => '7001', 'settlement_status' => 'pending', 'settlement_processor' => 'authorize_net']);

        $this->useAuthorizeNet();
        $this->mock(AuthorizeNetEcheck::class)->shouldReceive('settlementStatus')->with('7001')->andReturn(AuthorizeNetEcheck::statusFor('declined'));
        $this->artisan('payments:reconcile-bank')->assertSuccessful();

        $this->assertSame(0, Gift::count());
        $this->assertSame(Gift::SETTLEMENT_FAILED, Gift::withoutGlobalScope('settled')->sole()->settlement_status);
        Mail::assertSent(BankPaymentFailedMail::class, fn ($mail) => str_contains($mail->subjectLine, 'Building Fund'));
    }

    public function test_pay_and_give_pages_offer_the_bank_option_only_when_it_is_on(): void
    {
        $this->useAuthorizeNet();
        FundraisingCampaign::create(['name' => 'Building Fund', 'slug' => 'building', 'status' => 'active', 'is_public' => true]);

        $this->actingAs($this->user)->get("/member/invoices/{$this->invoice->id}/pay")
            ->assertInertia(fn (Assert $page) => $page->component('member/payment')->where('achEnabled', true)->where('invoice.balance', 1800));
        $this->get('/give/building')->assertInertia(fn (Assert $page) => $page->where('payment.achEnabled', true));

        Setting::set('ach_enabled', 'false');
        $this->actingAs($this->user)->get("/member/invoices/{$this->invoice->id}/pay")->assertInertia(fn (Assert $page) => $page->where('achEnabled', false));

        // PayPal has no bank option.
        Setting::set('ach_enabled', 'true');
        Setting::set('payment_processor', 'paypal');
        $this->get('/give/building')->assertInertia(fn (Assert $page) => $page->where('payment.achEnabled', false));
    }

    public function test_stripe_and_echeck_statuses_map_to_settlement_states(): void
    {
        $this->assertSame(ReportsSettlement::SETTLED, AuthorizeNetEcheck::statusFor('settledSuccessfully')['status']);
        $this->assertSame(ReportsSettlement::PENDING, AuthorizeNetEcheck::statusFor('capturedPendingSettlement')['status']);
        $this->assertSame(ReportsSettlement::RETURNED, AuthorizeNetEcheck::statusFor('returnedItem')['status']);
        $this->assertSame(ReportsSettlement::FAILED, AuthorizeNetEcheck::statusFor('voided')['status']);

        $intent = fn (string $status) => \Stripe\PaymentIntent::constructFrom(['id' => 'pi', 'status' => $status]);
        $this->assertSame(ReportsSettlement::SETTLED, StripeAch::statusOf($intent('succeeded'))['status']);
        $this->assertSame(ReportsSettlement::PENDING, StripeAch::statusOf($intent('processing'))['status']);
        $this->assertSame(ReportsSettlement::FAILED, StripeAch::statusOf($intent('canceled'))['status']);
    }
}
