<?php

namespace App\Services\Autopay;

use App\Models\AutopayCharge;
use App\Models\AutopayEnrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\FinanceNotifier;
use App\Services\Payments\Vault\GatewayUnavailableException;
use App\Services\Payments\Vault\InvoiceCharger;
use App\Services\Payments\Vault\PaymentDeclinedException;
use App\Services\Payments\Vault\SavedMethods;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One autopay run: finish what earlier runs started, then charge what is due. A charge is written down as
 * "processing" before the processor is called, and an unclear answer is handed to the office instead of
 * being tried again, so a crash or timeout can't bill a member twice.
 */
class AutopayRunner
{
    public function __construct(
        private readonly Autopay $autopay,
        private readonly SavedMethods $methods,
        private readonly InvoiceCharger $charger,
        private readonly RetryPolicy $policy,
        private readonly AutopayMailer $mailer,
        private readonly FinanceNotifier $office,
    ) {}

    /**
     * @return array{charged: int, clearing: int, failed: int, review: int, stopped: ?string}
     */
    public function run(): array
    {
        $today = Autopay::today();
        $totals = ['charged' => 0, 'clearing' => 0, 'failed' => 0, 'review' => 0, 'stopped' => null];

        $totals['review'] += $this->flagAbandoned();
        $this->followBankDebits($today);

        if (! SavedMethods::enabled()) {
            $totals['stopped'] = 'The active payment processor can\'t charge saved payment methods.';

            return $totals;
        }

        foreach ($this->dueInvoices($today) as [$enrollment, $invoice]) {
            try {
                $outcome = $this->chargeInvoice($enrollment, $invoice, $today);
            } catch (GatewayUnavailableException $e) {
                report($e);
                $totals['stopped'] = $e->getMessage();
                $this->office->notify('Autopay could not run', [
                    'The payment processor refused the connection, so the remaining autopay charges were not tried. They will be tried on the next run.',
                    'Reason: '.$e->getMessage(),
                ], url('/admin/autopay'));
                break;
            }

            if ($outcome) {
                $totals[$outcome]++;
            }
        }

        return $totals;
    }

    /** @return Collection<int, array{0: AutopayEnrollment, 1: Invoice}> what today's run would charge */
    public function dueInvoices(?CarbonImmutable $today = null): Collection
    {
        $today ??= Autopay::today();

        return AutopayEnrollment::active()->with('member')->orderBy('id')->get()
            ->flatMap(fn (AutopayEnrollment $enrollment) => $this->autopay->coveredInvoices($enrollment)
                ->whereDate('due_date', '<=', $today->toDateString())
                ->where(fn (Builder $q) => $q->doesntHave('autopayCharge')
                    ->orWhereHas('autopayCharge', fn (Builder $c) => $c->whereDate('next_attempt_on', '<=', $today->toDateString())))
                ->with('member')->get()
                // Money already on its way from the member's bank may cover the whole balance.
                ->filter(fn (Invoice $invoice) => $invoice->payableBalance() > 0)
                ->map(fn (Invoice $invoice) => [$enrollment, $invoice]))
            ->values();
    }

    /** @return 'charged'|'clearing'|'failed'|'review'|null null when there was nothing to charge after all */
    private function chargeInvoice(AutopayEnrollment $enrollment, Invoice $invoice, CarbonImmutable $today): ?string
    {
        $claim = $this->claim($enrollment, $invoice);

        if (! $claim) {
            return null;
        }

        [$charge, $amount] = $claim;
        $method = $this->methods->default($enrollment->member);

        if (! $method) {
            $this->fail($charge, 'There is no saved payment method to charge.', null);

            return 'failed';
        }

        try {
            $payment = $this->charger->charge($invoice, $method, $amount, "autopay-{$invoice->id}-{$charge->attempts}");
        } catch (PaymentDeclinedException $e) {
            $this->fail($charge, $e->getMessage(), $this->policy->nextAttempt($charge->attempts, $method->isBank(), $today));

            return 'failed';
        } catch (GatewayUnavailableException $e) {
            // Not the member's doing, so it doesn't use up an attempt.
            $charge->update(['status' => AutopayCharge::RETRYING, 'attempts' => $charge->attempts - 1, 'next_attempt_on' => $today->addDay()]);

            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $this->flagForReview($charge, $e->getMessage());

            return 'review';
        }

        if ($payment->status === Payment::STATUS_PENDING) {
            $charge->update(['status' => AutopayCharge::CLEARING, 'payment_id' => $payment->id, 'last_error' => null]);

            return 'clearing';
        }

        $charge->update(['status' => AutopayCharge::PAID, 'payment_id' => $payment->id, 'last_error' => null]);
        $this->mailer->receipt($payment);

        return 'charged';
    }

    /**
     * Mark the invoice as being charged, re-checking under a lock that it still should be.
     *
     * @return array{0: AutopayCharge, 1: float}|null
     */
    private function claim(AutopayEnrollment $enrollment, Invoice $invoice): ?array
    {
        return DB::transaction(function () use ($enrollment, $invoice) {
            Invoice::lockForUpdate()->find($invoice->id);

            $current = $this->autopay->coveredInvoices($enrollment)->find($invoice->id);
            $amount = $current?->payableBalance() ?? 0;

            if ($amount <= 0 || ! AutopayEnrollment::active()->whereKey($enrollment->id)->exists()) {
                return null;
            }

            $charge = AutopayCharge::firstOrNew(['invoice_id' => $invoice->id]);
            $charge->fill([
                'status' => AutopayCharge::PROCESSING,
                'attempts' => (int) $charge->attempts + 1,
                'last_attempt_at' => now(),
                'next_attempt_on' => null,
            ])->save();

            return [$charge, $amount];
        });
    }

    /** Settle up with bank debits from earlier runs, which clear, fail or come back days later. */
    private function followBankDebits(CarbonImmutable $today): void
    {
        AutopayCharge::where('status', AutopayCharge::CLEARING)
            ->whereHas('payment', fn (Builder $q) => $q->where('status', Payment::STATUS_COMPLETED))
            ->with('payment')->get()
            ->each(function (AutopayCharge $charge) {
                $charge->update(['status' => AutopayCharge::PAID]);
                $this->mailer->receipt($charge->payment);
            });

        AutopayCharge::where('status', AutopayCharge::CLEARING)
            ->whereHas('payment', fn (Builder $q) => $q->where('status', Payment::STATUS_FAILED))
            ->with('payment')->get()
            ->each(fn (AutopayCharge $charge) => $this->fail(
                $charge,
                $charge->payment->failure_reason ?? 'The bank debit failed.',
                $this->policy->nextAttempt($charge->attempts, true, $today),
            ));

        // Returned or disputed after it cleared: a person should look before the member is debited again.
        AutopayCharge::whereIn('status', [AutopayCharge::CLEARING, AutopayCharge::PAID])
            ->whereHas('payment', fn (Builder $q) => $q->where('status', Payment::STATUS_REVERSED))
            ->with('payment')->get()
            ->each(fn (AutopayCharge $charge) => $this->fail($charge, $charge->payment->failure_reason ?? 'The bank returned the debit.', null));
    }

    /** Charges a stopped run left without an answer. */
    private function flagAbandoned(): int
    {
        return AutopayCharge::where('status', AutopayCharge::PROCESSING)
            ->where('last_attempt_at', '<', now()->subHour())->get()
            ->each(fn (AutopayCharge $charge) => $this->flagForReview($charge, 'The run stopped before the processor answered.'))
            ->count();
    }

    private function fail(AutopayCharge $charge, string $reason, ?CarbonInterface $retryOn): void
    {
        $charge->update([
            'status' => $retryOn ? AutopayCharge::RETRYING : AutopayCharge::FAILED,
            'next_attempt_on' => $retryOn,
            'last_error' => mb_substr($reason, 0, 500),
        ]);

        if ($retryOn) {
            return;
        }

        $invoice = $charge->invoice()->with('member')->first();
        $this->mailer->failed($invoice, $reason);
        $this->office->notify("Autopay failed: invoice {$invoice->invoice_number}", [
            ...$this->about($invoice),
            'Reason: '.$reason,
            'Autopay will not try this invoice again. The member has been emailed.',
        ], url('/admin/invoices/'.$invoice->id));
    }

    /** The money may or may not have been taken. Only the office is told, because only they can look it up. */
    private function flagForReview(AutopayCharge $charge, string $reason): void
    {
        $charge->update([
            'status' => AutopayCharge::FAILED,
            'next_attempt_on' => null,
            'last_error' => mb_substr('Check the payment processor before charging again. '.$reason, 0, 500),
        ]);

        $invoice = $charge->invoice()->with('member')->first();
        $this->office->notify("Autopay needs checking: invoice {$invoice->invoice_number}", [
            ...$this->about($invoice),
            'Reason: '.$reason,
            'The payment may have gone through. Look for it in your payment processor. If it is there, record it on the invoice; if not, ask the member to pay online.',
            'Autopay will not try this invoice again. The member has not been emailed.',
        ], url('/admin/invoices/'.$invoice->id));
    }

    /** @return list<string> */
    private function about(Invoice $invoice): array
    {
        return [
            'Member: '.trim($invoice->member?->first_name.' '.$invoice->member?->last_name),
            'Invoice: '.$invoice->invoice_number,
            'Balance: $'.number_format($invoice->balance, 2),
        ];
    }
}
