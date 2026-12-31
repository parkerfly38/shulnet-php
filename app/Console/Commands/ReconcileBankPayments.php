<?php

namespace App\Console\Commands;

use App\Models\Gift;
use App\Models\Payment;
use App\Services\Payments\BankPayments;
use App\Services\Payments\BankSettlement;
use App\Services\Payments\Contracts\ReportsSettlement;
use Illuminate\Console\Command;

/**
 * Asks the processor about every bank payment still clearing, and about recently settled Authorize.Net
 * eChecks (a bank can return a debit days after it settled). Authorize.Net has no settlement webhook, so this
 * is how its eChecks settle; for Stripe it catches anything a missed webhook left behind.
 */
class ReconcileBankPayments extends Command
{
    /** How long after settling an eCheck is still checked for a return. */
    private const RETURN_WINDOW_DAYS = 14;

    protected $signature = 'payments:reconcile-bank';

    protected $description = 'Settle, fail or reverse bank (ACH) payments from the processor\'s current status';

    public function handle(BankPayments $bank, BankSettlement $settlement): int
    {
        $checks = collect();

        Payment::where('payment_method', Payment::METHOD_ACH)
            ->where(fn ($q) => $q->where('status', Payment::STATUS_PENDING)
                ->orWhere(fn ($q) => $q->where('status', Payment::STATUS_COMPLETED)->where('settled_at', '>=', now()->subDays(self::RETURN_WINDOW_DAYS))))
            ->get()
            // Stripe reports returns as disputes, by webhook; only eChecks are polled after settling.
            ->reject(fn (Payment $p) => $p->status === Payment::STATUS_COMPLETED && ($p->payment_details['processor'] ?? null) !== 'authorize_net')
            ->each(fn (Payment $p) => $checks->push([$p->payment_details['processor'] ?? null, $p->transaction_id]));

        // PayPal payments held for review.
        Payment::where('payment_method', 'paypal')->where('status', Payment::STATUS_PENDING)->get()
            ->each(fn (Payment $p) => $checks->push([$p->processor(), $p->transaction_id]));

        Gift::withoutGlobalScope('settled')
            ->where('settlement_status', Gift::SETTLEMENT_PENDING)
            ->get()
            ->each(fn (Gift $g) => $checks->push([$g->settlement_processor, $g->reference]));

        $changed = 0;

        foreach ($checks->unique(fn ($c) => $c[0].'|'.$c[1]) as [$processor, $transactionId]) {
            if (! $processor || ! $transactionId) {
                continue;
            }

            try {
                $report = $bank->gateway($processor)->settlementStatus($transactionId);

                if ($report['status'] !== ReportsSettlement::PENDING) {
                    $changed += $settlement->apply($processor, $transactionId, $report);
                }
            } catch (\Throwable $e) {
                report($e);
                $this->warn("Could not check {$processor} transaction {$transactionId}: {$e->getMessage()}");
            }
        }

        $this->info("Checked {$checks->count()} bank payments; {$changed} changed.");

        return self::SUCCESS;
    }
}
