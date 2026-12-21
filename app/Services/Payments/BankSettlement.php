<?php

namespace App\Services\Payments;

use App\Enums\Permission;
use App\Mail\BankPaymentFailedMail;
use App\Models\EmailSetting;
use App\Models\Gift;
use App\Models\Payment;
use App\Models\User;
use App\Services\Fundraising\EmailNotConfiguredException;
use App\Services\Fundraising\FundraisingOutreachService;
use App\Services\Payments\Contracts\ReportsSettlement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * What happens when a bank payment clears or doesn't. The webhook and the reconcile command both end here,
 * and every step is safe to repeat: a payment is applied once and reversed once.
 */
class BankSettlement
{
    /**
     * Apply a processor's report about one transaction to every payment and gift it covers.
     *
     * @param  array{status: string, reason: ?string}  $report
     * @return int how many records changed
     */
    public function apply(string $processor, string $transactionId, array $report): int
    {
        $changed = 0;

        foreach ($this->payments($processor, $transactionId) as $payment) {
            $changed += (int) match ($report['status']) {
                ReportsSettlement::SETTLED => $this->settlePayment($payment),
                ReportsSettlement::FAILED, ReportsSettlement::RETURNED => $this->failPayment($payment, $report['reason'] ?? 'The bank debit failed.'),
                default => false,
            };
        }

        foreach ($this->gifts($processor, $transactionId) as $gift) {
            $changed += (int) match ($report['status']) {
                ReportsSettlement::SETTLED => $this->settleGift($gift),
                ReportsSettlement::FAILED, ReportsSettlement::RETURNED => $this->failGift($gift, $report['reason'] ?? 'The bank debit failed.'),
                default => false,
            };
        }

        return $changed;
    }

    /** A pending payment cleared: it now counts toward the invoice (and any pledge on it). */
    public function settlePayment(Payment $payment): bool
    {
        return DB::transaction(function () use ($payment) {
            $payment = Payment::lockForUpdate()->find($payment->id);

            if ($payment?->status !== Payment::STATUS_PENDING) {
                return false;
            }

            $payment->update(['status' => Payment::STATUS_COMPLETED, 'settled_at' => now(), 'paid_at' => now()]);
            $payment->invoice->applyPayment($payment);

            return true;
        });
    }

    /**
     * A debit failed. A pending one is simply marked failed (it never counted); one that had settled is taken
     * back off the invoice, which reopens it. Either way the office is told.
     */
    public function failPayment(Payment $payment, string $reason): bool
    {
        $changed = DB::transaction(function () use ($payment, $reason) {
            $payment = Payment::lockForUpdate()->find($payment->id);

            return match ($payment?->status) {
                Payment::STATUS_PENDING => $payment->update(['status' => Payment::STATUS_FAILED, 'failure_reason' => $reason]),
                Payment::STATUS_COMPLETED => tap(true, fn () => $payment->invoice->reversePayment($payment, $reason)),
                default => false,
            };
        });

        if ($changed) {
            $payment->refresh()->load('invoice', 'member');
            $this->notifyOffice(
                'Bank payment failed: invoice '.$payment->invoice?->invoice_number,
                [
                    'Member: '.trim(($payment->member?->first_name ?? '').' '.($payment->member?->last_name ?? '')),
                    'Invoice: '.$payment->invoice?->invoice_number,
                    'Amount: $'.number_format((float) $payment->amount, 2),
                    'Reason: '.$reason,
                    $payment->status === Payment::STATUS_REVERSED
                        ? 'The payment had already been applied. It has been taken off the invoice, which is open again.'
                        : 'The payment was never applied, so the invoice still shows its full balance.',
                ],
                url('/admin/invoices/'.$payment->invoice_id),
            );
        }

        return (bool) $changed;
    }

    /** A pending gift cleared: it now counts toward the campaign, and the donor gets their receipt. */
    public function settleGift(Gift $gift): bool
    {
        $updated = Gift::withoutGlobalScope('settled')
            ->whereKey($gift->id)
            ->where('settlement_status', Gift::SETTLEMENT_PENDING)
            ->update(['settlement_status' => null, 'received_on' => now()->toDateString()]);

        if (! $updated) {
            return false;
        }

        $gift = Gift::find($gift->id);
        $gift->pledge?->refreshStatus();

        try {
            app(FundraisingOutreachService::class)->sendThankYous([$gift]);
        } catch (EmailNotConfiguredException) {
            // Staff will see it on the not-yet-thanked list.
        }

        return true;
    }

    public function failGift(Gift $gift, string $reason): bool
    {
        $gift = Gift::withoutGlobalScope('settled')->find($gift->id);

        if (! $gift || $gift->settlement_status === Gift::SETTLEMENT_FAILED) {
            return false;
        }

        $gift->update([
            'settlement_status' => Gift::SETTLEMENT_FAILED,
            'notes' => trim(($gift->notes ? $gift->notes."\n" : '').'Bank debit failed: '.$reason),
        ]);

        $this->notifyOffice(
            'Bank gift failed: '.$gift->campaign?->name,
            [
                'Giver: '.$gift->giver_name,
                'Email: '.($gift->giver_email ?? 'none'),
                'Amount: $'.number_format((float) $gift->amount, 2),
                'Reason: '.$reason,
                'The gift was never counted in the campaign and no receipt was sent.',
            ],
            url('/admin/fundraising/'.$gift->campaign_id),
        );

        return true;
    }

    /** @return Collection<int, Payment> */
    private function payments(string $processor, string $transactionId): Collection
    {
        return Payment::where('payment_method', Payment::METHOD_ACH)
            ->where('transaction_id', $transactionId)
            ->get()
            ->filter(fn (Payment $p) => ($p->payment_details['processor'] ?? null) === $processor);
    }

    /** @return Collection<int, Gift> */
    private function gifts(string $processor, string $transactionId): Collection
    {
        return Gift::withoutGlobalScope('settled')
            ->where('reference', $transactionId)
            ->where('settlement_processor', $processor)
            ->get();
    }

    /** Email everyone who can see finances. A mail failure is logged, never thrown: the money record matters more. */
    private function notifyOffice(string $subject, array $lines, string $url): void
    {
        $recipients = User::whereNotNull('email')->get()
            ->filter(fn (User $user) => $user->hasPermission(Permission::Finance))
            ->pluck('email')->unique()->values();

        Log::warning($subject, ['details' => $lines]);

        if ($recipients->isEmpty()) {
            return;
        }

        try {
            EmailSetting::configureMailer();
        } catch (\Throwable) {
            // Email Settings not filled in: fall back to the mailer in .env.
        }

        try {
            Mail::to($recipients->all())->send(new BankPaymentFailedMail($subject, $lines, $url));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
