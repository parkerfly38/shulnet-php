<?php

namespace App\Console\Commands;

use App\Services\Autopay\AutopayRunner;
use Illuminate\Console\Command;

/**
 * Charges the due invoices of members on autopay, and retries earlier failures whose day has come.
 */
class ChargeAutopay extends Command
{
    protected $signature = 'autopay:charge {--dry-run : List what would be charged without charging anything}';

    protected $description = 'Charge due invoices for members on autopay';

    public function handle(AutopayRunner $runner): int
    {
        if ($this->option('dry-run')) {
            $due = $runner->dueInvoices();
            $this->table(['Invoice', 'Member', 'Due', 'Amount'], $due->map(fn (array $row) => [
                $row[1]->invoice_number,
                trim($row[1]->member->first_name.' '.$row[1]->member->last_name),
                $row[1]->due_date->toDateString(),
                number_format($row[1]->payableBalance(), 2),
            ])->all());
            $this->info("{$due->count()} invoices would be charged.");

            return self::SUCCESS;
        }

        $totals = $runner->run();
        $this->info("Autopay: {$totals['charged']} paid, {$totals['clearing']} bank debits sent, {$totals['failed']} failed, {$totals['review']} need checking.");

        if ($totals['stopped']) {
            $this->warn('Stopped: '.$totals['stopped']);
        }

        return self::SUCCESS;
    }
}
