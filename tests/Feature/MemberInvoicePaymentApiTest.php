<?php

namespace Tests\Feature;

use App\Models\AutopayCharge;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/** Paying by card, with the real Stripe SDK against canned answers. An invoice is paid only if Stripe took the money. */
class MemberInvoicePaymentApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Invoice $invoice;

    private object $stripe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->invoice = $this->invoiceFor(Member::factory()->create(['user_id' => $this->user->id, 'member_type' => 'member']));
        $this->user->refresh();
        Setting::set('payment_processor', 'stripe');
        Setting::set('stripe_public_key', 'pk_test_x');
        Setting::set('stripe_secret_key', 'sk_test_x');
        $this->stripeAnswers(200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded']);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function invoiceFor(Member $member): Invoice
    {
        $invoice = Invoice::factory()->create([
            'member_id' => $member->id, 'status' => 'open', 'subtotal' => 100, 'tax_amount' => 0, 'total' => 100,
            'amount_paid' => 0, 'due_date' => now()->addWeek(),
        ]);
        $invoice->items()->create(['description' => 'Dues', 'quantity' => 1, 'unit_price' => 100, 'total' => 100, 'amount_paid' => 0, 'sort_order' => 0]);

        return $invoice;
    }

    private function stripeAnswers(int $status, array $body): void
    {
        $this->stripe = new class($status, $body) implements ClientInterface
        {
            public array $sent = [];

            public function __construct(private int $status, private array $body) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->sent[] = $params;

                return [json_encode($this->body), $this->status, []];
            }
        };
        ApiRequestor::setHttpClient($this->stripe);
    }

    private function pay(array $data, ?Invoice $invoice = null): TestResponse
    {
        Sanctum::actingAs($this->user);

        return $this->postJson('/api/member/invoices/'.($invoice ?? $this->invoice)->id.'/pay', $data);
    }

    private function assertNothingPaid(?Invoice $invoice = null): void
    {
        $invoice = ($invoice ?? $this->invoice)->fresh();
        $this->assertSame(['open', 0.0], [$invoice->status, (float) $invoice->amount_paid]);
        $this->assertSame(0, Payment::where('status', 'completed')->count());
    }

    public function test_a_claimed_payment_is_not_recorded(): void
    {
        foreach (['stripe', 'authorize_net', 'paypal', 'credit_card', 'external'] as $method) {
            $this->pay(['amount' => 100, 'payment_method' => $method, 'transaction_id' => 'pi_made_up', 'payment_details' => ['card_last4' => '4242']])
                ->assertUnprocessable()->assertJsonValidationErrors('payment_method_id');
        }

        $this->assertSame([], $this->stripe->sent);
        $this->assertSame(0, Payment::count());
        $this->assertNothingPaid();
    }

    public function test_a_claim_is_refused_whichever_processor_is_chosen(): void
    {
        config(['services.paypal.client_id' => 'id', 'services.paypal.secret' => 's',
            'services.authorize_net.api_login_id' => 'login', 'services.authorize_net.transaction_key' => 'key']);

        foreach (['none' => 409, 'paypal' => 409, 'authorize_net' => 422] as $processor => $status) {
            Setting::set('payment_processor', $processor);
            $this->pay(['amount' => 100, 'payment_method' => $processor, 'transaction_id' => 'X', 'payment_method_id' => 'pm_1'])->assertStatus($status);
        }

        $this->assertNothingPaid();
    }

    public function test_the_server_charges_the_card_and_records_what_stripe_took(): void
    {
        $this->pay(['amount' => 19.99, 'payment_method_id' => 'pm_1', 'transaction_id' => 'pi_made_up', 'payment_method' => 'external'])
            ->assertOk()
            ->assertJsonPath('payment.transaction_id', 'pi_1')
            ->assertJsonPath('payment.payment_method', 'stripe')
            ->assertJsonPath('invoice.status', 'partial')
            ->assertJsonPath('invoice.items.0.amount_paid', '19.99');

        $this->assertCount(1, $this->stripe->sent);
        $this->assertSame([1999, 'pm_1'], [$this->stripe->sent[0]['amount'], $this->stripe->sent[0]['payment_method']]);

        $this->pay(['amount' => 80.01, 'payment_method_id' => 'pm_2'])->assertOk()->assertJsonPath('invoice.status', 'paid');
        $this->pay(['amount' => 1, 'payment_method_id' => 'pm_3'])->assertStatus(400);
    }

    public function test_a_declined_card_pays_nothing(): void
    {
        $this->stripeAnswers(402, ['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.']]);

        $this->pay(['amount' => 100, 'payment_method_id' => 'pm_1'])->assertStatus(402)->assertJson(['error' => 'Payment failed: Your card was declined.']);

        $this->assertSame('failed', Payment::sole()->status);
        $this->assertNothingPaid();
    }

    public function test_an_unfinished_stripe_payment_pays_nothing_in_the_app_or_on_the_website(): void
    {
        foreach (['requires_action', 'processing', 'requires_payment_method'] as $status) {
            $this->stripeAnswers(200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => $status]);

            $this->pay(['amount' => 100, 'payment_method_id' => 'pm_1'])->assertStatus(402);
            $this->actingAs($this->user, 'web')->post("/member/invoices/{$this->invoice->id}/pay", ['amount' => 100, 'payment_method_id' => 'pm_1'])
                ->assertSessionHas('error');
            $this->assertNothingPaid();
        }
    }

    public function test_the_website_still_takes_a_card(): void
    {
        $this->actingAs($this->user)->post("/member/invoices/{$this->invoice->id}/pay", ['amount' => 100, 'payment_method_id' => 'pm_1'])
            ->assertRedirect("/member/invoices/{$this->invoice->id}")->assertSessionHas('success');

        $this->assertSame('paid', $this->invoice->fresh()->status);
        $this->assertSame('pi_1', Payment::sole()->transaction_id);
    }

    public function test_the_card_is_not_charged_when_the_invoice_cannot_be_paid(): void
    {
        $card = ['amount' => 100, 'payment_method_id' => 'pm_1'];

        $this->postJson("/api/member/invoices/{$this->invoice->id}/pay", $card)->assertUnauthorized();

        $this->pay($card, $this->invoiceFor(Member::factory()->create()))->assertForbidden();
        $this->pay(['amount' => 100.01] + $card)->assertUnprocessable();

        $pending = $this->invoice->payments()->create(['member_id' => $this->invoice->member_id, 'amount' => 60, 'payment_method' => 'ach', 'status' => 'pending']);
        $this->pay($card)->assertUnprocessable();
        $pending->delete();

        AutopayCharge::create(['invoice_id' => $this->invoice->id, 'status' => AutopayCharge::PROCESSING]);
        $this->pay($card)->assertStatus(409);

        $this->assertSame([], $this->stripe->sent);
        $this->assertNothingPaid();
    }
}
