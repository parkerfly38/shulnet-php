<?php

namespace Tests\Feature;

use App\Mail\AutopayFailedMail;
use App\Mail\AutopayReceiptMail;
use App\Mail\BankPaymentFailedMail;
use App\Models\AutopayCharge;
use App\Models\AutopayEnrollment;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipPeriod;
use App\Models\MembershipTier;
use App\Models\Payment;
use App\Models\SavedPaymentMethod;
use App\Models\Setting;
use App\Models\User;
use App\Services\Fundraising\PledgeService;
use App\Services\MembershipBillingService;
use App\Services\Payments\BankSettlement;
use App\Services\Payments\Contracts\ReportsSettlement;
use App\Services\Payments\Vault\GatewayUnavailableException;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\Payments\Vault\StripeVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AutopayTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Member $member;

    private SavedPaymentMethod $card;

    /** @var list<array{invoice: int, amount: float, key: string}> what the processor was asked to charge */
    private array $charges = [];

    /** The processor's next answers: an exception to throw, or null to accept. Empty means accept. */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-03-01 12:00:00');

        Setting::set('payment_processor', 'stripe');
        Setting::set('stripe_public_key', 'pk_test_x');
        Setting::set('stripe_secret_key', 'sk_test_x');
        Setting::set('ach_enabled', 'true');

        $this->user = User::factory()->create();
        $this->member = Member::factory()->create(['user_id' => $this->user->id, 'member_type' => 'member', 'email' => 'payer@example.com']);
        $this->user->refresh();
        User::factory()->create(['roles' => ['admin'], 'email' => 'office@example.com']);
        $this->card = $this->save('card');

        $this->mock(StripeVault::class, function ($mock) {
            $mock->shouldReceive('charge')->andReturnUsing(function ($method, $amount, $description, $key, $metadata) {
                $this->charges[] = ['invoice' => $metadata['invoice_id'], 'amount' => $amount, 'key' => $key];

                if ($answer = array_shift($this->answers)) {
                    throw $answer;
                }

                return ['transaction_id' => 'pi_'.count($this->charges), 'settled' => ! $method->isBank(), 'details' => ['processor' => 'stripe']];
            });
            $mock->shouldReceive('forget');
        });
    }

    private function save(string $type, bool $default = true): SavedPaymentMethod
    {
        return SavedPaymentMethod::create([
            'member_id' => $this->member->id, 'processor' => 'stripe', 'type' => $type, 'gateway_customer_id' => 'cus_1',
            'gateway_method_id' => 'pm_'.$type, 'label' => $type === 'card' ? 'Visa' : 'Test Bank', 'last4' => '4242', 'is_default' => $default,
        ]);
    }

    private function useBank(): void
    {
        $this->card->update(['is_default' => false]);
        $this->save('bank');
    }

    private function enroll(): AutopayEnrollment
    {
        $this->actingAs($this->user)->post('/member/autopay', ['authorized' => true])->assertSessionHas('success');

        return AutopayEnrollment::active()->sole();
    }

    private function invoice(string $due, array $attributes = []): Invoice
    {
        $invoice = Invoice::factory()->create($attributes + [
            'member_id' => $this->member->id, 'status' => 'open', 'invoice_date' => '2027-02-01', 'due_date' => $due,
            'subtotal' => 100, 'tax_amount' => 0, 'total' => 100, 'amount_paid' => 0,
        ]);
        $invoice->items()->create(['description' => 'Dues', 'quantity' => 1, 'unit_price' => 100, 'total' => 100, 'amount_paid' => 0, 'sort_order' => 0]);

        return $invoice;
    }

    private function runOn(string $date): void
    {
        $this->travelTo($date.' 12:00:00');
        $this->artisan('autopay:charge')->assertSuccessful();
    }

    public function test_autopay_needs_a_saved_method_and_the_members_authorization(): void
    {
        $this->actingAs($this->user)->post('/member/autopay')->assertSessionHasErrors('authorized');

        $this->card->delete();
        $this->actingAs($this->user)->post('/member/autopay', ['authorized' => true])->assertSessionHas('error');
        $this->assertSame(0, AutopayEnrollment::count());
    }

    public function test_charges_invoices_on_their_due_date_and_emails_a_receipt(): void
    {
        $this->enroll();
        $invoice = $this->invoice('2027-03-05', ['amount_paid' => 25, 'status' => 'partial']);

        $this->runOn('2027-03-04');
        $this->assertSame([], $this->charges);

        $this->runOn('2027-03-05');
        $this->runOn('2027-03-06');

        // Only the balance, and only once.
        $this->assertEquals([['invoice' => $invoice->id, 'amount' => 75, 'key' => "autopay-{$invoice->id}-1"]], $this->charges);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(AutopayCharge::PAID, $invoice->autopayCharge->status);
        Mail::assertSent(AutopayReceiptMail::class, 1);
        Mail::assertSent(AutopayReceiptMail::class, function ($mail) use ($invoice) {
            $html = $mail->render();

            return $mail->hasTo('payer@example.com') && str_contains($html, '$75.00') && str_contains($html, $invoice->invoice_number) && str_contains($html, 'Visa ending in 4242');
        });
    }

    public function test_leaves_alone_old_draft_cancelled_and_other_members_invoices(): void
    {
        $this->enroll();
        $this->invoice('2027-02-15');
        $this->invoice('2027-03-05', ['status' => 'draft']);
        $this->invoice('2027-03-05', ['status' => 'cancelled']);
        $this->invoice('2027-03-05', ['member_id' => Member::factory()->create()->id]);

        $this->runOn('2027-03-10');

        $this->assertSame([], $this->charges);
    }

    public function test_due_dates_follow_the_synagogues_time_zone(): void
    {
        Setting::updateOrCreate(['key' => 'site_timezone'], ['value' => 'Asia/Jerusalem']);
        $this->enroll();
        $this->invoice('2027-03-05');

        // 23:00 UTC on the 4th is already the 5th in Jerusalem.
        $this->travelTo('2027-03-04 23:00:00');
        $this->artisan('autopay:charge');

        $this->assertCount(1, $this->charges);
    }

    public function test_a_failed_charge_retries_per_policy_then_emails_the_member_and_flags_the_invoice(): void
    {
        $this->enroll();
        $invoice = $this->invoice('2027-03-05');
        $this->answers = array_fill(0, 3, new PaymentDeclinedException('Insufficient funds.'));

        $this->runOn('2027-03-05');
        $this->assertSame([AutopayCharge::RETRYING, '2027-03-08'], [$invoice->autopayCharge->status, $invoice->autopayCharge->next_attempt_on->toDateString()]);
        $this->actingAs($this->user)->get("/member/invoices/{$invoice->id}")
            ->assertInertia(fn (Assert $page) => $page->where('invoice.autopay', ['status' => 'retrying', 'date' => '2027-03-08']));

        $this->actingAs($this->user)->get('/member/payment-methods')
            ->assertInertia(fn (Assert $page) => $page->where('autopay.upcoming.0.date', '2027-03-08')->where('autopay.upcoming.0.retrying', true));

        $this->runOn('2027-03-07');
        $this->assertCount(1, $this->charges);
        $this->runOn('2027-03-08');
        Mail::assertNotSent(AutopayFailedMail::class);

        $this->runOn('2027-03-15');
        $this->runOn('2027-03-30');

        $this->assertCount(3, $this->charges);
        $this->assertCount(3, array_unique(array_column($this->charges, 'key')));
        $this->assertSame([AutopayCharge::FAILED, 3, 'Insufficient funds.'], array_values($invoice->autopayCharge()->first()->only(['status', 'attempts', 'last_error'])));
        $this->assertSame('open', $invoice->fresh()->status);
        $this->assertSame(3, Payment::where('status', 'failed')->count());
        Mail::assertSent(AutopayFailedMail::class, 1);
        Mail::assertSent(AutopayFailedMail::class, fn ($mail) => $mail->hasTo('payer@example.com') && str_contains($mail->render(), 'Insufficient funds.'));
        Mail::assertSent(BankPaymentFailedMail::class, fn ($mail) => $mail->hasTo('office@example.com') && str_contains($mail->subjectLine, 'Autopay failed'));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get("/admin/invoices/{$invoice->id}")->assertInertia(fn (Assert $page) => $page->where('invoice.autopay_charge.status', 'failed'));
        $this->actingAs($admin)->get('/admin/invoices')->assertInertia(fn (Assert $page) => $page->where('invoices.data.0.autopay_charge.status', 'failed'));
    }

    public function test_a_retry_can_succeed_with_a_new_default_card(): void
    {
        $this->enroll();
        $invoice = $this->invoice('2027-03-05');
        $this->answers = [new PaymentDeclinedException('Expired card.')];

        $this->runOn('2027-03-05');
        $this->runOn('2027-03-08');

        $this->assertSame('paid', $invoice->fresh()->status);
        Mail::assertSent(AutopayReceiptMail::class, 1);
        Mail::assertNotSent(AutopayFailedMail::class);
    }

    public function test_an_unclear_answer_is_never_charged_again_and_goes_to_the_office(): void
    {
        $this->enroll();
        $invoice = $this->invoice('2027-03-05');
        $this->answers = [new \RuntimeException('Connection timed out.')];

        $this->runOn('2027-03-05');
        $this->runOn('2027-03-08');
        $this->runOn('2027-03-20');

        $this->assertCount(1, $this->charges);
        $this->assertSame(AutopayCharge::FAILED, $invoice->autopayCharge->status);
        Mail::assertNotSent(AutopayFailedMail::class);
        Mail::assertSent(BankPaymentFailedMail::class, fn ($mail) => str_contains($mail->subjectLine, 'needs checking'));
    }

    public function test_a_charge_left_behind_by_a_crash_is_never_charged_again(): void
    {
        $this->enroll();
        $invoice = $this->invoice('2027-03-05');
        $charge = AutopayCharge::create(['invoice_id' => $invoice->id, 'status' => AutopayCharge::PROCESSING, 'attempts' => 1, 'last_attempt_at' => '2027-03-05 12:00:00']);

        // While it may still be in flight, the member can't pay it a second time.
        $this->actingAs($this->user)->post("/member/invoices/{$invoice->id}/pay", ['amount' => 100, 'saved_payment_method_id' => $this->card->id])->assertSessionHas('error');

        $this->runOn('2027-03-06');

        $this->assertSame([], $this->charges);
        $this->assertSame(AutopayCharge::FAILED, $charge->fresh()->status);
        Mail::assertSent(BankPaymentFailedMail::class, fn ($mail) => str_contains($mail->subjectLine, 'needs checking'));
    }

    public function test_a_processor_outage_stops_the_run_without_using_up_attempts(): void
    {
        $this->enroll();
        $first = $this->invoice('2027-03-05');
        $second = $this->invoice('2027-03-05');
        $this->answers = [new GatewayUnavailableException('Invalid API key.')];

        $this->runOn('2027-03-05');
        $this->assertCount(1, $this->charges);
        $this->assertSame(0, $first->autopayCharge->attempts);
        $this->assertNull($second->autopayCharge);
        Mail::assertNotSent(AutopayFailedMail::class);

        $this->runOn('2027-03-06');
        $this->assertSame(['paid', 'paid'], [$first->fresh()->status, $second->fresh()->status]);
    }

    public function test_a_bank_debit_sends_its_receipt_when_it_clears(): void
    {
        $this->useBank();
        $this->enroll();
        $invoice = $this->invoice('2027-03-05');

        $this->runOn('2027-03-05');
        $this->runOn('2027-03-06');
        $this->assertCount(1, $this->charges);
        $this->assertSame(['pending', AutopayCharge::CLEARING], [$invoice->fresh()->displayStatus(), $invoice->autopayCharge->status]);
        Mail::assertNotSent(AutopayReceiptMail::class);

        app(BankSettlement::class)->apply('stripe', 'pi_1', ['status' => ReportsSettlement::SETTLED, 'reason' => null]);
        $this->runOn('2027-03-09');
        $this->runOn('2027-03-10');

        $this->assertSame('paid', $invoice->fresh()->status);
        Mail::assertSent(AutopayReceiptMail::class, 1);
    }

    public function test_a_failed_bank_debit_is_sent_again_at_most_twice(): void
    {
        Setting::set('autopay_retry_days', '1,1,1,1');
        $this->useBank();
        $this->enroll();
        $invoice = $this->invoice('2027-03-05');

        foreach (['2027-03-05', '2027-03-08', '2027-03-11', '2027-03-14'] as $i => $date) {
            $this->runOn($date);
            app(BankSettlement::class)->apply('stripe', 'pi_'.($i + 1), ['status' => ReportsSettlement::FAILED, 'reason' => 'Insufficient funds.']);
            $this->runOn(date('Y-m-d', strtotime($date.' +1 day')));
        }
        $this->runOn('2027-03-25');

        $this->assertCount(3, $this->charges);
        $this->assertSame(AutopayCharge::FAILED, $invoice->autopayCharge->status);
        Mail::assertSent(AutopayFailedMail::class, 1);
    }

    public function test_a_debit_returned_after_clearing_is_flagged_not_retried(): void
    {
        $this->useBank();
        $this->enroll();
        $invoice = $this->invoice('2027-03-05');
        $this->runOn('2027-03-05');
        app(BankSettlement::class)->apply('stripe', 'pi_1', ['status' => ReportsSettlement::SETTLED, 'reason' => null]);
        $this->runOn('2027-03-09');
        app(BankSettlement::class)->apply('stripe', 'pi_1', ['status' => ReportsSettlement::RETURNED, 'reason' => 'Disputed.']);

        $this->runOn('2027-03-10');
        $this->runOn('2027-03-20');

        $this->assertCount(1, $this->charges);
        $this->assertSame(AutopayCharge::FAILED, $invoice->autopayCharge->status);
        Mail::assertSent(AutopayFailedMail::class, 1);
    }

    public function test_covers_pledge_installments_and_new_dues(): void
    {
        $this->enroll();
        $campaign = FundraisingCampaign::create(['name' => 'Building Fund', 'slug' => 'building', 'goal_amount' => 1000, 'status' => 'active']);
        app(PledgeService::class)->createPledge($campaign, [
            'member_id' => $this->member->id, 'amount' => 200, 'schedule' => 'monthly', 'installments' => 2, 'first_due_on' => '2027-03-01',
        ]);

        $this->runOn('2027-03-01');
        $this->assertEquals([100], array_column($this->charges, 'amount'));
        $this->runOn('2027-04-01');
        $this->assertEquals(200, Gift::sum('amount'));

        $tier = MembershipTier::create(['slug' => 'family', 'price' => 500, 'is_active' => true, 'billing_period' => 'annual', 'name' => 'Family']);
        MembershipPeriod::create(['member_id' => $this->member->id, 'membership_tier_id' => $tier->id, 'begin_date' => '2026-04-05', 'end_date' => null]);
        $this->member->update(['last_renewal' => null]);
        app(MembershipBillingService::class)->generateDuesInvoices(now());

        $dues = Invoice::where('total', 500)->sole();
        $this->assertSame('open', $dues->status);
        $this->runOn($dues->due_date->toDateString());
        $this->assertSame('paid', $dues->fresh()->status);
    }

    public function test_the_method_autopay_uses_cannot_be_removed(): void
    {
        $this->enroll();

        $this->actingAs($this->user)->delete("/member/payment-methods/{$this->card->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($this->card);

        $this->actingAs($this->user)->delete('/member/autopay')->assertSessionHas('success');
        $this->actingAs($this->user)->delete("/member/payment-methods/{$this->card->id}")->assertSessionHas('success');
    }

    public function test_office_sees_who_is_on_autopay_and_turns_it_off(): void
    {
        $enrollment = $this->enroll();
        $this->invoice('2027-03-05');
        $this->actingAs($this->user)->get('/admin/autopay')->assertForbidden();
        $this->actingAs($this->user)->delete("/admin/autopay/{$enrollment->id}")->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/autopay')->assertInertia(fn (Assert $page) => $page->component('admin/autopay')
            ->has('enrollments', 1)
            ->where('enrollments.0.method.name', 'Visa ending in 4242')
            ->where('enrollments.0.next.date', '2027-03-05'));

        $this->actingAs($admin)->delete("/admin/autopay/{$enrollment->id}")->assertSessionHas('success');
        $this->assertSame($admin->id, $enrollment->fresh()->ended_by);
        // The authorization stays on record.
        $this->assertStringContainsString('I authorize', $enrollment->fresh()->authorization_text);

        $this->runOn('2027-03-05');
        $this->assertSame([], $this->charges);
    }

    public function test_dry_run_lists_without_charging(): void
    {
        $this->enroll();
        $invoice = $this->invoice('2027-03-01');

        $this->artisan('autopay:charge --dry-run')->expectsOutputToContain($invoice->invoice_number)->assertSuccessful();

        $this->assertSame([], $this->charges);
        $this->assertSame(0, AutopayCharge::count());
    }

    public function test_retry_days_setting_is_checked(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['autopay_retry_days' => 'soon']])->assertSessionHasErrors('settings.autopay_retry_days');
        $this->actingAs($admin)->put('/admin/settings', ['settings' => ['autopay_retry_days' => '']])->assertSessionHasNoErrors();

        $this->enroll();
        $invoice = $this->invoice('2027-03-05');
        $this->answers = [new PaymentDeclinedException('No.')];
        $this->runOn('2027-03-05');
        $this->assertSame(AutopayCharge::FAILED, $invoice->autopayCharge->status);
    }

    public function test_the_next_recurring_invoice_starts_unpaid(): void
    {
        $invoice = $this->invoice('2027-03-05', ['recurring' => true, 'recurring_interval' => 'monthly', 'recurring_interval_count' => 1, 'next_invoice_date' => '2027-04-05', 'amount_paid' => 100, 'status' => 'paid']);
        $invoice->items()->update(['amount_paid' => 100]);

        $next = $invoice->fresh()->createNextRecurringInvoice();

        $this->assertEquals(0, $next->fresh()->amount_paid);
        $this->assertEquals(0, $next->items()->sum('amount_paid'));
    }
}
