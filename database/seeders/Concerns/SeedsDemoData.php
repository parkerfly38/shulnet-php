<?php

namespace Database\Seeders\Concerns;

use App\Models\ChartOfAccount;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\MemberDirectory\DirectoryPolicy;
use Carbon\CarbonInterface;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\SeatingSeeder;
use Illuminate\Support\Collection;

/**
 * What the feature seeders share: people, accounts and payments. Each creates what it needs when missing, so a
 * seeder also works on its own with `php artisan db:seed --class=...`.
 */
trait SeedsDemoData
{
    /**
     * Current adult members, always the same ones in the same order, with the member portal demo account first.
     *
     * @return Collection<int, Member>
     */
    protected function demoMembers(int $count): Collection
    {
        $missing = $count - DirectoryPolicy::eligible()->count();
        if ($missing > 0) {
            Member::factory()->count($missing)->create(['member_type' => 'member', 'deceased' => false]);
        }

        $portalMember = DirectoryPolicy::eligible()->where('email', SeatingSeeder::PORTAL_MEMBER_EMAIL)->first();

        return DirectoryPolicy::eligible()
            ->when($portalMember, fn ($query) => $query->whereKeyNot($portalMember->id))
            ->orderBy('id')->limit($count)->get()
            ->when($portalMember, fn (Collection $members) => $members->prepend($portalMember))
            ->take($count)->values();
    }

    protected function account(string $code): ChartOfAccount
    {
        if (! ChartOfAccount::where('account_code', $code)->exists()) {
            $this->call(ChartOfAccountsSeeder::class);
        }

        return ChartOfAccount::where('account_code', $code)->firstOrFail();
    }

    protected function admin(): User
    {
        return User::whereJsonContains('roles', 'admin')->orderBy('id')->first()
            ?? User::factory()->create(['roles' => ['admin']]);
    }

    /** Record a payment on an invoice the way the app does. No payment processor is contacted. */
    protected function pay(Invoice $invoice, string $method, CarbonInterface $paidAt, string $reference, array $attributes = []): Payment
    {
        $payment = Payment::create($attributes + [
            'invoice_id' => $invoice->id,
            'member_id' => $invoice->member_id,
            'amount' => $invoice->total,
            'payment_method' => $method,
            'transaction_id' => $reference,
            'status' => Payment::STATUS_COMPLETED,
            'payment_details' => ['demo' => true, 'note' => 'Simulated payment; no external gateway was contacted.'],
            'paid_at' => $paidAt,
        ]);

        if ($payment->status === Payment::STATUS_COMPLETED) {
            $invoice->applyPayment($payment);
        }

        return $payment;
    }
}
