<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\SavedPaymentMethod;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\Vault\AuthorizeNetVault;
use App\Services\Payments\Vault\GatewayUnavailableException;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\Payments\Vault\StripeVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use net\authorize\api\contract\v1 as AnetAPI;
use Tests\TestCase;

class SavedPaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->member = Member::factory()->create(['user_id' => $this->user->id, 'member_type' => 'member']);
        $this->user->refresh();
        $this->useStripe();
    }

    private function useStripe(): void
    {
        Setting::set('payment_processor', 'stripe');
        Setting::set('stripe_public_key', 'pk_test_x');
        Setting::set('stripe_secret_key', 'sk_test_x');
        Setting::set('ach_enabled', 'true');
    }

    private function useAuthorizeNet(): void
    {
        Setting::set('payment_processor', 'authorize_net');
        config(['services.authorize_net.api_login_id' => 'login', 'services.authorize_net.transaction_key' => 'key']);
    }

    private function save(string $token, array $attributes = []): SavedPaymentMethod
    {
        return SavedPaymentMethod::create($attributes + [
            'member_id' => $this->member->id, 'processor' => 'stripe', 'type' => 'card', 'gateway_customer_id' => 'cus_1',
            'gateway_method_id' => $token, 'label' => 'Visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2040, 'is_default' => false,
        ]);
    }

    private function invoice(float $total = 100): Invoice
    {
        $invoice = Invoice::factory()->create([
            'member_id' => $this->member->id, 'status' => 'open', 'subtotal' => $total, 'tax_amount' => 0, 'total' => $total,
            'amount_paid' => 0, 'due_date' => now()->addWeek(),
        ]);
        $invoice->items()->create(['description' => 'Dues', 'quantity' => 1, 'unit_price' => $total, 'total' => $total, 'amount_paid' => 0, 'sort_order' => 0]);

        return $invoice;
    }

    public function test_member_saves_a_card_through_stripe_and_the_first_is_the_default(): void
    {
        $this->mock(StripeVault::class, function ($mock) {
            $mock->shouldReceive('createSetupIntent')->withArgs(fn ($m, $type, $customer) => $m->id === $this->member->id && $type === 'card' && $customer === null)
                ->once()->andReturn(['client_secret' => 'seti_secret']);
            $mock->shouldReceive('confirmedMethod')->withArgs(fn ($m, $id) => $id === 'seti_1')->andReturn([
                'processor' => 'stripe', 'gateway_customer_id' => 'cus_9', 'gateway_method_id' => 'pm_9',
                'type' => 'card', 'label' => 'Visa', 'last4' => '4242', 'exp_month' => 1, 'exp_year' => 2040,
            ]);
        });

        $this->actingAs($this->user)->postJson('/member/payment/setup-intent', ['type' => 'card'])
            ->assertOk()->assertJson(['client_secret' => 'seti_secret']);

        // Posting the same confirmation twice saves it once.
        foreach ([1, 2] as $_) {
            $this->actingAs($this->user)->post('/member/payment-methods', ['setup_intent_id' => 'seti_1'])->assertSessionHas('success');
        }

        $method = SavedPaymentMethod::sole();
        $this->assertTrue($method->is_default);

        $this->actingAs($this->user)->get('/member/payment-methods')
            ->assertInertia(fn (Assert $page) => $page->component('member/payment-methods')
                ->where('methods.0.name', 'Visa ending in 4242')
                ->missing('methods.0.gateway_method_id'));
    }

    public function test_default_can_change_and_removing_it_promotes_another(): void
    {
        $first = $this->save('pm_1', ['is_default' => true]);
        $second = $this->save('pm_2');
        $this->mock(StripeVault::class, fn ($mock) => $mock->shouldReceive('forget')->once()->withArgs(fn ($m) => $m->id === $second->id));

        $this->actingAs($this->user)->put("/member/payment-methods/{$second->id}/default")->assertSessionHas('success');
        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);

        $this->actingAs($this->user)->delete("/member/payment-methods/{$second->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($second);
        $this->assertTrue($first->fresh()->is_default);
    }

    public function test_a_method_stays_when_the_processor_cannot_remove_it(): void
    {
        $method = $this->save('pm_1');
        $this->mock(StripeVault::class, fn ($mock) => $mock->shouldReceive('forget')->andThrow(new \RuntimeException('down')));

        $this->actingAs($this->user)->delete("/member/payment-methods/{$method->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($method);
    }

    public function test_members_cannot_touch_or_pay_with_another_members_method(): void
    {
        $method = $this->save('pm_1', ['member_id' => Member::factory()->create()->id]);
        $invoice = $this->invoice();

        $this->actingAs($this->user)->put("/member/payment-methods/{$method->id}/default")->assertNotFound();
        $this->actingAs($this->user)->delete("/member/payment-methods/{$method->id}")->assertNotFound();
        $this->actingAs($this->user)->post("/member/invoices/{$invoice->id}/pay", ['amount' => 100, 'saved_payment_method_id' => $method->id])->assertNotFound();
        $this->assertSame(0, Payment::count());
    }

    public function test_authorize_net_details_go_to_the_vault_and_no_number_is_stored(): void
    {
        $this->useAuthorizeNet();
        $this->partialMock(AuthorizeNetVault::class, function ($mock) {
            $mock->shouldReceive('saveBank')->withArgs(fn ($m, $account) => $account['account_number'] === '000123456789')->andReturn([
                'processor' => 'authorize_net', 'gateway_customer_id' => '11', 'gateway_method_id' => '22',
                'type' => 'bank', 'label' => 'Checking account', 'last4' => '6789',
            ]);
            $mock->shouldReceive('saveCard')->andReturn([
                'processor' => 'authorize_net', 'gateway_customer_id' => '11', 'gateway_method_id' => '33',
                'type' => 'card', 'label' => 'Visa', 'last4' => '1111', 'exp_month' => 12, 'exp_year' => 2040,
            ]);
        });

        $this->actingAs($this->user)->post('/member/payment-methods', [
            'type' => 'bank', 'account_name' => 'Pat', 'routing_number' => '021000021', 'account_number' => '000123456789',
            'account_type' => 'checking', 'authorized' => true,
        ])->assertSessionHas('success');
        $this->actingAs($this->user)->post('/member/payment-methods', [
            'type' => 'card', 'card_number' => '4111 1111 1111 1111', 'expiration_date' => '12/40', 'cvv' => '123',
        ])->assertSessionHas('success');

        $this->assertSame(2, SavedPaymentMethod::count());
        $stored = json_encode([DB::table('saved_payment_methods')->get(), DB::table('audit_logs')->get()]);
        foreach (['000123456789', '021000021', '4111 1111 1111 1111', '4111111111111111'] as $number) {
            $this->assertStringNotContainsString($number, $stored);
        }
    }

    public function test_a_rejected_form_does_not_leave_numbers_in_the_session(): void
    {
        $this->useAuthorizeNet();

        $this->actingAs($this->user)->post('/member/payment-methods', [
            'type' => 'card', 'card_number' => '4111111111111111', 'expiration_date' => '12/40', 'cvv' => 'bad',
        ])->assertSessionHasErrors('cvv');

        $this->assertStringNotContainsString('4111111111111111', json_encode(session()->all()));
    }

    public function test_bank_accounts_need_ach_turned_on(): void
    {
        $this->save('pm_bank', ['type' => 'bank', 'is_default' => true]);
        Setting::set('ach_enabled', 'false');

        $this->actingAs($this->user)->postJson('/member/payment/setup-intent', ['type' => 'bank'])->assertUnprocessable();
        $this->actingAs($this->user)->get('/member/payment-methods')->assertInertia(fn (Assert $page) => $page->where('methods', []));
    }

    public function test_paypal_and_no_processor_cannot_save_methods(): void
    {
        Setting::set('payment_processor', 'none');

        $this->actingAs($this->user)->get('/member/payment-methods')->assertInertia(fn (Assert $page) => $page->where('enabled', false));
        $this->actingAs($this->user)->post('/member/payment-methods', ['setup_intent_id' => 'seti_1'])->assertForbidden();
    }

    public function test_member_pays_an_invoice_with_a_saved_card(): void
    {
        $method = $this->save('pm_1', ['is_default' => true]);
        $invoice = $this->invoice();
        $this->mock(StripeVault::class, fn ($mock) => $mock->shouldReceive('charge')->once()
            ->withArgs(fn ($m, $amount) => $m->id === $method->id && $amount === 40.0)
            ->andReturn(['transaction_id' => 'pi_1', 'settled' => true, 'details' => ['processor' => 'stripe']]));

        $this->actingAs($this->user)->get("/member/invoices/{$invoice->id}/pay")
            ->assertInertia(fn (Assert $page) => $page->where('savedMethods.0.id', $method->id));
        $this->actingAs($this->user)->post("/member/invoices/{$invoice->id}/pay", ['amount' => 40, 'saved_payment_method_id' => $method->id])
            ->assertRedirect("/member/invoices/{$invoice->id}")->assertSessionHas('success');

        $this->assertSame('partial', $invoice->fresh()->status);
        $this->assertEquals(40, $invoice->fresh()->amount_paid);
        $this->assertSame(['stripe', 'completed'], [Payment::sole()->payment_method, Payment::sole()->status]);
    }

    public function test_a_declined_saved_card_records_a_failed_payment_and_leaves_the_invoice_open(): void
    {
        $method = $this->save('pm_1');
        $invoice = $this->invoice();
        $keys = [];
        $this->mock(StripeVault::class, function ($mock) use (&$keys) {
            $mock->shouldReceive('charge')->twice()->andReturnUsing(function ($m, $amount, $description, $key) use (&$keys) {
                $keys[] = $key;
                throw new PaymentDeclinedException('Your card was declined.');
            });
        });

        foreach ([1, 2] as $_) {
            $this->actingAs($this->user)->post("/member/invoices/{$invoice->id}/pay", ['amount' => 100, 'saved_payment_method_id' => $method->id])
                ->assertSessionHas('error', 'Payment failed: Your card was declined.');
        }

        // A new try must not replay the first decline.
        $this->assertCount(2, array_unique($keys));
        $this->assertSame(['failed', 'failed'], Payment::pluck('status')->all());
        $this->assertSame('open', $invoice->fresh()->status);
    }

    private function anetResponse(string $resultCode, ?string $responseCode, string $messageCode = 'I00001'): AnetAPI\CreateTransactionResponse
    {
        $response = new AnetAPI\CreateTransactionResponse;
        $response->setMessages((new AnetAPI\MessagesType)->setResultCode($resultCode)
            ->setMessage([(new AnetAPI\MessagesType\MessageAType)->setCode($messageCode)->setText('Message text')]));

        if ($responseCode !== null) {
            $response->setTransactionResponse((new AnetAPI\TransactionResponseType)->setResponseCode($responseCode)->setTransId('77'));
        }

        return $response;
    }

    public function test_authorize_net_answers_are_sorted_into_paid_declined_unavailable_and_unknown(): void
    {
        $this->assertSame(['77', true], array_values(array_slice(AuthorizeNetVault::chargeResult($this->anetResponse('Ok', '1'), false), 0, 2)));
        $this->assertFalse(AuthorizeNetVault::chargeResult($this->anetResponse('Ok', '1'), true)['settled']);

        $cases = [
            [PaymentDeclinedException::class, $this->anetResponse('Ok', '2')],
            [PaymentDeclinedException::class, $this->anetResponse('Error', null, 'E00040')],
            [GatewayUnavailableException::class, $this->anetResponse('Error', null, 'E00007')],
            [\RuntimeException::class, $this->anetResponse('Ok', '4')],
            [\RuntimeException::class, $this->anetResponse('Error', null, 'E00001')],
            [\RuntimeException::class, null],
        ];

        foreach ($cases as $i => [$expected, $response]) {
            try {
                AuthorizeNetVault::chargeResult($response, false);
                $this->fail("Case {$i} did not throw.");
            } catch (\RuntimeException $e) {
                $this->assertSame($expected, $e::class, "Case {$i}");
            }
        }
    }
}
