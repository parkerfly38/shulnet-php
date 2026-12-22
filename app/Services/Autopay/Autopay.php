<?php

namespace App\Services\Autopay;

use App\Models\AutopayCharge;
use App\Models\AutopayEnrollment;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\Vault\SavedMethods;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who is on autopay, and which invoices it covers. AutopayRunner does the charging.
 */
class Autopay
{
    /** Invoices autopay may charge. Drafts wait until the office opens them. */
    private const CHARGEABLE = ['open', 'partial', 'overdue'];

    public function __construct(
        private readonly SavedMethods $methods,
        private readonly SettingsService $settings,
    ) {}

    /** Today where the synagogue is; due dates are calendar days there. */
    public static function today(): CarbonImmutable
    {
        $timezone = (string) Setting::get('site_timezone', '');

        return CarbonImmutable::parse(
            CarbonImmutable::now(in_array($timezone, timezone_identifiers_list(), true) ? $timezone : config('app.timezone'))->toDateString()
        );
    }

    public function enrollment(Member $member): ?AutopayEnrollment
    {
        return AutopayEnrollment::active()->where('member_id', $member->id)->latest('id')->first();
    }

    /** What a member agrees to when turning autopay on. */
    public function authorizationText(): string
    {
        return __('I authorize :payee to charge my default payment method for the balance of each of my invoices on its due date, including membership dues, pledge installments, tuition and event charges, until I turn autopay off. A payment that fails may be tried again.', [
            'payee' => $this->settings->organizationName(),
        ]);
    }

    /**
     * Turn autopay on. Only invoices due today or later are covered, so nobody is surprised by old balances.
     *
     * @throws \DomainException when there is no payment method to charge
     */
    public function enroll(Member $member): AutopayEnrollment
    {
        if (! $this->methods->default($member)) {
            throw new \DomainException('Save a payment method before turning autopay on.');
        }

        return DB::transaction(function () use ($member) {
            Member::whereKey($member->id)->lockForUpdate()->first();

            return $this->enrollment($member) ?? AutopayEnrollment::create([
                'member_id' => $member->id,
                'starts_on' => self::today()->toDateString(),
                'authorization_text' => $this->authorizationText(),
            ]);
        });
    }

    public function end(AutopayEnrollment $enrollment, User $by): void
    {
        if (! $enrollment->ended_at) {
            $enrollment->update(['ended_at' => now(), 'ended_by' => $by->id]);
        }
    }

    /**
     * Keep autopay off an invoice, e.g. one a refund reopened: charging it would take the refund straight back.
     */
    public function stop(Invoice $invoice): void
    {
        $charge = AutopayCharge::firstOrNew(['invoice_id' => $invoice->id]);

        if (! $charge->exists || $charge->status === AutopayCharge::RETRYING) {
            $charge->fill(['status' => AutopayCharge::STOPPED, 'next_attempt_on' => null])->save();
        }
    }

    /**
     * What a member sees about autopay on one of their unpaid invoices.
     *
     * @return array{status: 'scheduled'|'retrying'|'failed', date: ?string}|null
     */
    public function noticeFor(Invoice $invoice): ?array
    {
        if (in_array($invoice->status, ['paid', 'cancelled'], true)) {
            return null;
        }

        $enrollment = $this->enrollment($invoice->member);

        if ($enrollment && $invoice->payableBalance() > 0 && $covered = $this->coveredInvoices($enrollment)->with('autopayCharge')->find($invoice->id)) {
            return $covered->autopayCharge
                ? ['status' => 'retrying', 'date' => $covered->autopayCharge->next_attempt_on->toDateString()]
                : ['status' => 'scheduled', 'date' => $covered->due_date->toDateString()];
        }

        return $invoice->autopayCharge?->status === AutopayCharge::FAILED ? ['status' => 'failed', 'date' => null] : null;
    }

    /**
     * The charges to come, soonest first. A retry is dated by when it will be tried again.
     *
     * @return Collection<int, array{id: int, invoice_number: string, date: string, amount: float, retrying: bool}>
     */
    public function upcoming(AutopayEnrollment $enrollment): Collection
    {
        return $this->coveredInvoices($enrollment)->with('autopayCharge')->get()
            ->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'date' => ($invoice->autopayCharge?->next_attempt_on ?? $invoice->due_date)->toDateString(),
                'amount' => $invoice->payableBalance(),
                'retrying' => (bool) $invoice->autopayCharge,
            ])
            ->filter(fn (array $row) => $row['amount'] > 0)
            ->sortBy('date')->values();
    }

    /**
     * Invoices this enrollment will charge, whether due yet or not, leaving out any that autopay already
     * charged or gave up on.
     *
     * @return Builder<Invoice>
     */
    public function coveredInvoices(AutopayEnrollment $enrollment): Builder
    {
        return Invoice::query()
            ->where('member_id', $enrollment->member_id)
            ->whereIn('status', self::CHARGEABLE)
            ->whereDate('due_date', '>=', $enrollment->starts_on->toDateString())
            ->whereColumn('amount_paid', '<', 'total')
            ->where(fn (Builder $q) => $q->doesntHave('autopayCharge')
                ->orWhereHas('autopayCharge', fn (Builder $c) => $c->where('status', AutopayCharge::RETRYING)))
            ->orderBy('due_date')->orderBy('id');
    }
}
