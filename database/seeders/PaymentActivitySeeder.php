<?php

namespace Database\Seeders;

use App\Models\AutopayCharge;
use App\Models\AutopayEnrollment;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\SavedPaymentMethod;
use App\Services\Autopay\Autopay;
use App\Services\Payments\Refunds\Refunds;
use Carbon\CarbonInterface;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Bank payments, refunds, saved payment methods and autopay at each stage. All tokens are made up: a real processor
 * would refuse them, so no money can move.
 */
class PaymentActivitySeeder extends Seeder
{
    use SeedsDemoData;

    public function run(Refunds $refunds, Autopay $autopay): void
    {
        if (SavedPaymentMethod::withTrashed()->where('gateway_method_id', 'like', 'demo_%')->exists()) {
            return;
        }

        $members = $this->demoMembers(6);
        $this->bankPayments($members[1], $members[2], $members[3]);

        $tickets = $this->pay($this->invoice($members[4], 'Community concert tickets (x3)', 108, '4300', now()->subDays(18)), 'stripe', now()->subDays(17), 'DEMO-REFUNDED-CARD');
        $refunds->refund($tickets, 36, 'One guest could not come', Refunds::MANUAL, (string) Str::uuid(), $this->admin());

        // The portal demo account has methods saved but isn't on autopay, so it can be turned on there.
        $this->savedCard($members[0], 'Visa', '4242', true);
        $this->savedMethod($members[0], SavedPaymentMethod::TYPE_BANK, 'Test Bank', '6789', false);

        $this->autopay($autopay, $members[1], $members[2], $members[3]);
    }

    private function bankPayments(Member $settled, Member $clearing, Member $returned): void
    {
        $details = ['payment_details' => ['processor' => 'stripe', 'demo' => true, 'bank_name' => 'Test Bank', 'last4' => '6789']];

        $this->pay($this->invoice($settled, 'Adult education series', 120, '4950', now()->subDays(20)), Payment::METHOD_ACH, now()->subDays(16), 'DEMO-ACH-SETTLED',
            $details + ['settled_at' => now()->subDays(12)]);

        $this->pay($this->invoice($clearing, 'Simcha room deposit', 200, '4800', now()->subDays(4)), Payment::METHOD_ACH, now()->subDay(), 'DEMO-ACH-PENDING',
            $details + ['status' => Payment::STATUS_PENDING]);

        $invoice = $this->invoice($returned, 'Memorial plaque', 350, '4600', now()->subDays(30));
        $payment = $this->pay($invoice, Payment::METHOD_ACH, now()->subDays(26), 'DEMO-ACH-RETURNED', $details + ['settled_at' => now()->subDays(22)]);
        $invoice->reversePayment($payment, 'The bank returned the debit: insufficient funds.');
    }

    private function autopay(Autopay $autopay, Member $paying, Member $retrying, Member $failed): void
    {
        foreach ([$paying, $retrying, $failed] as $index => $member) {
            $this->savedCard($member, ['Mastercard', 'Visa', 'Amex'][$index], ['4444', '0341', '0005'][$index], true);
            AutopayEnrollment::create([
                'member_id' => $member->id,
                'starts_on' => now()->subDays(12)->toDateString(),
                'authorization_text' => $autopay->authorizationText(),
            ]);
        }

        $invoice = $this->invoice($paying, 'Monthly building maintenance share', 45, '4950', now()->subDays(10));
        $payment = $this->pay($invoice, 'stripe', now()->subDays(10), 'DEMO-AUTOPAY-PAID');
        $this->charge($invoice, AutopayCharge::PAID, 1, ['payment_id' => $payment->id]);
        // Not due yet, so it shows as scheduled.
        $this->invoice($paying, 'Monthly building maintenance share', 45, '4950', now()->addDays(20));

        $this->charge($this->invoice($retrying, 'Youth group registration', 90, '4950', now()->subDays(2)), AutopayCharge::RETRYING, 1, [
            'next_attempt_on' => now()->addDays(3)->toDateString(), 'last_error' => 'Your card has insufficient funds.',
        ]);
        $this->charge($this->invoice($failed, 'Hebrew school materials', 60, '4100', now()->subDays(11)), AutopayCharge::FAILED, 3, [
            'last_error' => 'Your card has expired.',
        ]);
    }

    private function charge(Invoice $invoice, string $status, int $attempts, array $attributes): void
    {
        AutopayCharge::create($attributes + ['invoice_id' => $invoice->id, 'status' => $status, 'attempts' => $attempts, 'last_attempt_at' => now()->subDay()]);
    }

    private function savedCard(Member $member, string $brand, string $last4, bool $default): void
    {
        $this->savedMethod($member, SavedPaymentMethod::TYPE_CARD, $brand, $last4, $default, ['exp_month' => 12, 'exp_year' => now()->year + 3]);
    }

    private function savedMethod(Member $member, string $type, string $label, string $last4, bool $default, array $expiry = []): void
    {
        SavedPaymentMethod::create($expiry + [
            'member_id' => $member->id,
            'processor' => 'stripe',
            'type' => $type,
            'gateway_customer_id' => "demo_customer_{$member->id}",
            'gateway_method_id' => "demo_{$type}_{$member->id}",
            'label' => $label,
            'last4' => $last4,
            'is_default' => $default,
        ]);
    }

    private function invoice(Member $member, string $description, float $amount, string $account, CarbonInterface $due): Invoice
    {
        $invoice = Invoice::create([
            'member_id' => $member->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'invoice_date' => $due->copy()->subDays(21),
            'due_date' => $due,
            'status' => $due->isPast() ? 'overdue' : 'open',
            'subtotal' => $amount,
            'tax_amount' => 0,
            'total' => $amount,
            'amount_paid' => 0,
            'notes' => $description,
        ]);
        $invoice->items()->create([
            'description' => $description,
            'gl_account_id' => $this->account($account)->id,
            'quantity' => 1,
            'unit_price' => $amount,
            'total' => $amount,
            'sort_order' => 0,
        ]);

        return $invoice;
    }
}
