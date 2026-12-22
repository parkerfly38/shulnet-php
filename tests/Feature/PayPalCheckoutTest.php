<?php

namespace Tests\Feature;

use App\Mail\BankPaymentFailedMail;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\PayPalPaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use PaypalServerSdkLib\Http\ApiResponse;
use PaypalServerSdkLib\Models\AmountWithBreakdown;
use PaypalServerSdkLib\Models\CapturedPayment;
use PaypalServerSdkLib\Models\Money;
use PaypalServerSdkLib\Models\Order;
use PaypalServerSdkLib\Models\OrdersCapture;
use PaypalServerSdkLib\Models\PaymentCollection;
use PaypalServerSdkLib\Models\PurchaseUnit;
use Tests\TestCase;

/** Paying an invoice with PayPal, with PayPal's own SDK objects as answers. PayPal is never called. */
class PayPalCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const ALREADY_CAPTURED = '{"details":[{"issue":"ORDER_ALREADY_CAPTURED"}]}';

    private Member $member;

    private Invoice $invoice;

    private MockInterface $orders;

    private MockInterface $payments;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $user = User::factory()->create();
        $this->member = Member::factory()->create(['user_id' => $user->id, 'member_type' => 'member']);
        User::factory()->create(['roles' => ['admin'], 'email' => 'office@example.com']);
        $this->actingAs($user->refresh());
        $this->invoice = $this->invoice('INV-000100');

        Setting::set('payment_processor', 'paypal');
        config(['services.paypal.client_id' => 'client-1', 'services.paypal.secret' => 'secret', 'services.paypal.currency' => 'USD']);

        $this->orders = \Mockery::mock();
        $this->payments = \Mockery::mock();
        $gateway = new PayPalPaymentGateway;
        (new \ReflectionProperty($gateway, 'client'))->setValue($gateway, new class($this->orders, $this->payments)
        {
            public function __construct(private object $orders, private object $payments) {}

            public function getOrdersController(): object
            {
                return $this->orders;
            }

            public function getPaymentsController(): object
            {
                return $this->payments;
            }
        });
        $this->app->instance(PayPalPaymentGateway::class, $gateway);
    }

    private function invoice(string $number): Invoice
    {
        $invoice = Invoice::create([
            'member_id' => $this->member->id, 'invoice_number' => $number, 'invoice_date' => now()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(), 'status' => 'open', 'subtotal' => 100, 'tax_amount' => 0, 'total' => 100, 'amount_paid' => 0,
        ]);
        $invoice->items()->create(['description' => 'Dues', 'quantity' => 1, 'unit_price' => 100, 'total' => 100, 'amount_paid' => 0, 'sort_order' => 0]);

        return $invoice;
    }

    private function answer(int $status, mixed $result, string $body = '{}'): ApiResponse
    {
        return new ApiResponse(null, $status, null, [], $result, $body);
    }

    /** An order for $value; captured once $captureStatus is given. */
    private function order(string $value = '100.00', ?string $captureStatus = null, string $currency = 'USD', ?Invoice $for = null, ?string $captured = null): Order
    {
        $reference = 'invoice-'.($for ?? $this->invoice)->id;
        $unit = new PurchaseUnit;
        $unit->setAmount(new AmountWithBreakdown($currency, $value));
        $unit->setCustomId($reference);

        if ($captureStatus) {
            $capture = new OrdersCapture;
            $capture->setId('CAP-1');
            $capture->setStatus($captureStatus);
            $capture->setAmount(new Money($currency, $captured ?? $value));
            $capture->setCustomId($reference);
            $collection = new PaymentCollection;
            $collection->setCaptures([$capture]);
            $unit->setPayments($collection);
        }

        $order = new Order;
        $order->setId('ORDER-1');
        $order->setStatus($captureStatus ? 'COMPLETED' : 'APPROVED');
        $order->setPurchaseUnits([$unit]);

        return $order;
    }

    private function approved(Order $order): void
    {
        $this->orders->shouldReceive('getOrder')->once()->with(['id' => 'ORDER-1'])->andReturn($this->answer(200, $order));
    }

    private function pay(float $amount = 100, ?Invoice $invoice = null)
    {
        return $this->from('/member/pay-page')->post(route('member.invoices.payment.store', ($invoice ?? $this->invoice)->id), ['order_id' => 'ORDER-1', 'amount' => $amount]);
    }

    private function assertNothingPaid(): void
    {
        $this->assertSame(0, Payment::where('status', '!=', 'failed')->count());
        $this->assertSame(['open', '0.00'], [$this->invoice->refresh()->status, $this->invoice->amount_paid]);
    }

    public function test_the_pay_page_gets_the_client_id_and_currency(): void
    {
        $this->get(route('member.invoices.pay', $this->invoice->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('paypal', ['clientId' => 'client-1', 'currency' => 'USD']));

        Setting::set('payment_processor', 'stripe');
        Setting::set('stripe_public_key', 'pk');
        Setting::set('stripe_secret_key', 'sk');
        $this->get(route('member.invoices.pay', $this->invoice->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('paypal', null));
    }

    public function test_the_server_creates_the_order_for_a_valid_amount(): void
    {
        $this->orders->shouldReceive('createOrder')->once()->withArgs(function ($o) {
            $unit = $o['body']['purchase_units'][0];

            return $unit['amount'] === ['currency_code' => 'USD', 'value' => '40.50']
                && $unit['custom_id'] === 'invoice-'.$this->invoice->id
                // PayPal refuses a repeated invoice_id, which would block a second partial payment.
                && ! isset($unit['invoice_id']);
        })->andReturn($this->answer(201, $this->order('40.50')));
        $url = route('member.invoices.payment.paypal-order', $this->invoice->id);

        $this->postJson($url, ['amount' => 40.5])->assertOk()->assertExactJson(['id' => 'ORDER-1']);

        foreach ([0, 100.01, 10.005, null] as $amount) {
            $this->postJson($url, ['amount' => $amount])->assertUnprocessable();
        }

        $stranger = User::factory()->create();
        Member::factory()->create(['user_id' => $stranger->id, 'member_type' => 'member']);
        $this->actingAs($stranger->refresh())->postJson($url, ['amount' => 10])->assertForbidden();
    }

    public function test_a_failed_order_and_a_paid_invoice_are_explained(): void
    {
        $this->orders->shouldReceive('createOrder')->once()->andReturn($this->answer(500, []));
        $url = route('member.invoices.payment.paypal-order', $this->invoice->id);
        $this->postJson($url, ['amount' => 10])->assertServiceUnavailable()->assertJsonStructure(['message']);

        $this->invoice->update(['status' => 'paid', 'amount_paid' => 100]);
        $this->postJson($url, ['amount' => 10])->assertConflict()->assertJson(['message' => 'This invoice has already been paid.']);
    }

    public function test_an_approved_order_is_captured_and_pays_the_invoice(): void
    {
        $this->approved($this->order());
        $this->orders->shouldReceive('captureOrder')->once()->andReturn($this->answer(201, $this->order(captureStatus: 'COMPLETED')));

        $this->pay()->assertRedirect(route('member.invoices.show', $this->invoice->id))
            ->assertSessionHas('success', 'Payment processed successfully! Invoice is now fully paid.');

        $payment = Payment::sole();
        $this->assertSame(['completed', '100.00', 'paypal', 'CAP-1', 'ORDER-1'], [
            $payment->status, number_format($payment->amount, 2), $payment->payment_method, $payment->transaction_id, $payment->paypal_order_id,
        ]);
        // What a refund uses.
        $this->assertSame(['paypal', 'CAP-1'], [$payment->refundProcessor(), $payment->processorReference()]);
        $this->assertSame('paid', $this->invoice->refresh()->status);
        $this->assertSame(100.0, (float) $this->invoice->items()->sole()->amount_paid);
    }

    public function test_a_partial_payment_leaves_the_rest_due(): void
    {
        $this->approved($this->order('40.50'));
        $this->orders->shouldReceive('captureOrder')->once()->andReturn($this->answer(201, $this->order('40.50', 'COMPLETED')));

        $this->pay(40.5)->assertSessionHas('success', 'Partial payment processed successfully!');

        $this->assertSame(['partial', 59.5], [$this->invoice->refresh()->status, $this->invoice->balance]);
    }

    public function test_a_declined_capture_is_shown_and_recorded_as_failed(): void
    {
        $this->orders->shouldReceive('getOrder')->twice()->andReturn($this->answer(200, $this->order()));
        $this->orders->shouldReceive('captureOrder')->twice()->andReturn(
            $this->answer(422, [], '{"details":[{"issue":"INSTRUMENT_DECLINED","description":"The card was declined."}]}'),
            $this->answer(201, $this->order(captureStatus: 'DECLINED')),
        );

        $this->pay()->assertRedirect('/member/pay-page')->assertSessionHas('error', 'Payment failed: The card was declined.');
        $this->pay()->assertSessionHas('error', 'Payment failed: PayPal did not complete the payment.');

        $this->assertSame(2, Payment::where('status', 'failed')->count());
        $this->assertNothingPaid();
        Mail::assertNothingSent();
    }

    public function test_an_order_for_another_amount_currency_or_invoice_is_never_captured(): void
    {
        $other = $this->invoice('INV-000101');
        $this->orders->shouldNotReceive('captureOrder');

        foreach ([$this->order('1.00'), $this->order(currency: 'EUR'), $this->order(for: $other)] as $order) {
            $this->approved($order);
            $this->pay()->assertRedirect('/member/pay-page');
            $this->assertStringContainsString('does not match this invoice', session('error'));
        }

        $this->assertNothingPaid();
    }

    public function test_more_than_the_balance_is_refused_before_paypal_is_asked(): void
    {
        $this->orders->shouldNotReceive('getOrder');
        $this->pay(100.01)->assertSessionHasErrors('amount');
        $this->assertNothingPaid();
    }

    public function test_a_capture_that_does_not_match_goes_to_the_office(): void
    {
        $this->approved($this->order());
        $this->orders->shouldReceive('captureOrder')->once()->andReturn($this->answer(201, $this->order(captureStatus: 'COMPLETED', captured: '1.00')));

        $this->pay();

        $this->assertStringContainsString('could not confirm this payment', session('error'));
        $this->assertNothingPaid();
        Mail::assertSent(BankPaymentFailedMail::class, fn ($m) => $m->hasTo('office@example.com'));
    }

    public function test_the_same_order_pays_only_once(): void
    {
        $this->approved($this->order());
        $this->orders->shouldReceive('captureOrder')->once()->andReturn($this->answer(201, $this->order(captureStatus: 'COMPLETED')));
        $other = $this->invoice('INV-000101');

        $this->pay()->assertSessionHas('success');
        $this->pay()->assertRedirect(route('member.invoices.show', $this->invoice->id))->assertSessionHas('success');

        $this->approved($this->order(captureStatus: 'COMPLETED'));
        $this->pay(invoice: $other)->assertSessionHas('error');

        $this->assertSame(1, Payment::count());
        $this->assertSame('100.00', $this->invoice->refresh()->amount_paid);
        $this->assertSame('open', $other->refresh()->status);
    }

    public function test_a_second_request_that_loses_the_race_finds_the_first_payment(): void
    {
        $this->approved($this->order('40.00'));
        // The other request records the order while this one is waiting for PayPal.
        $this->orders->shouldReceive('captureOrder')->once()->andReturnUsing(function () {
            $first = Payment::create(['invoice_id' => $this->invoice->id, 'member_id' => $this->member->id, 'amount' => 40, 'payment_method' => 'paypal', 'transaction_id' => 'CAP-1', 'paypal_order_id' => 'ORDER-1', 'status' => 'completed']);
            Invoice::find($this->invoice->id)->applyPayment($first);

            return $this->answer(422, [], self::ALREADY_CAPTURED);
        });
        $this->approved($this->order('40.00', 'COMPLETED'));

        $this->pay(40)->assertSessionHas('success');

        $this->assertSame(1, Payment::count());
        $this->assertSame('40.00', $this->invoice->refresh()->amount_paid);
    }

    public function test_an_unclear_capture_is_checked_before_giving_up(): void
    {
        $this->approved($this->order());
        $this->orders->shouldReceive('captureOrder')->twice()->andReturn($this->answer(500, []), $this->answer(422, [], self::ALREADY_CAPTURED));
        $this->approved($this->order(captureStatus: 'COMPLETED'));

        $this->pay()->assertSessionHas('success');

        $this->assertSame('CAP-1', Payment::sole()->transaction_id);
        Mail::assertNothingSent();
    }

    public function test_an_unknown_outcome_warns_the_member_and_the_office(): void
    {
        $this->approved($this->order());
        $this->orders->shouldReceive('captureOrder')->twice()->andThrow(new \RuntimeException('timed out'));

        $this->pay();

        $this->assertStringContainsString('contact the office before trying again', session('error'));
        $this->assertSame(0, Payment::count());
        $this->assertNothingPaid();
        Mail::assertSent(BankPaymentFailedMail::class, 1);
    }

    public function test_a_capture_the_office_already_refunded_does_not_count(): void
    {
        $this->approved($this->order(captureStatus: 'REFUNDED'));
        $this->orders->shouldReceive('captureOrder')->once()->andReturn($this->answer(422, [], self::ALREADY_CAPTURED));
        $this->approved($this->order(captureStatus: 'REFUNDED'));

        $this->pay()->assertSessionHas('error');
        $this->assertNothingPaid();
    }

    public function test_a_payment_paypal_holds_is_pending_until_paypal_decides(): void
    {
        $held = function (string $outcome) {
            $this->approved($this->order());
            $this->orders->shouldReceive('captureOrder')->once()->andReturn($this->answer(201, $this->order(captureStatus: 'PENDING')));
            $this->pay()->assertSessionHas('success', 'PayPal is reviewing this payment. The invoice shows Pending until PayPal releases it.');
            $this->assertSame([0.0, 'open'], [$this->invoice->refresh()->payableBalance(), $this->invoice->status]);

            $capture = new CapturedPayment;
            $capture->setStatus($outcome);
            $this->payments->shouldReceive('getCapturedPayment')->once()->with(['captureId' => 'CAP-1'])->andReturn($this->answer(200, $capture));
            $this->artisan('payments:reconcile-bank')->assertSuccessful();
        };

        $held('DECLINED');
        $this->assertSame('failed', Payment::sole()->status);
        $this->assertSame(100.0, $this->invoice->refresh()->payableBalance());
        Mail::assertSent(BankPaymentFailedMail::class, 1);

        Payment::query()->delete();
        $held('COMPLETED');
        $this->assertSame('completed', Payment::sole()->status);
        $this->assertSame('paid', $this->invoice->refresh()->status);
    }
}
