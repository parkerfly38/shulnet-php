<?php

namespace App\Console\Commands;

use App\Services\InvoiceReminders\ReminderPolicy;
use App\Services\InvoiceReminders\ReminderRunner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendInvoiceReminders extends Command
{
    protected $signature = 'invoices:send-reminders
                            {--dry-run : List what would be sent without sending anything}
                            {--date= : With --dry-run, the day to list (Y-m-d format, defaults to today)}';

    protected $description = 'Email and text members reminders about unpaid invoices on the configured days';

    public function handle(ReminderRunner $runner): int
    {
        if ($this->option('dry-run')) {
            return $this->dryRun($runner);
        }

        if ($this->option('date')) {
            $this->error('--date only works with --dry-run.');

            return self::INVALID;
        }

        if (! ReminderPolicy::enabled()) {
            $this->info('Invoice reminders are turned off.');

            return self::SUCCESS;
        }

        $result = $runner->run();
        $this->info("Sent {$result['sent']} invoice reminder(s).");

        if ($result['no_email']) {
            $this->warn('No email address or phone to send to for invoices: '.implode(', ', $result['no_email']));
        }

        if ($result['failed']) {
            $this->error('Failed to send for invoices: '.implode(', ', $result['failed']));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function dryRun(ReminderRunner $runner): int
    {
        $date = $this->option('date');

        if ($date && ! CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d')) {
            $this->error('Enter the date as YYYY-MM-DD.');

            return self::INVALID;
        }

        $due = $runner->due($date ? CarbonImmutable::parse($date) : null);

        $this->table(['Invoice', 'Member', 'Email', 'Text', 'Due', 'Reminder', 'Balance'], $due->map(fn (array $row) => [
            $row['invoice']->invoice_number,
            trim($row['invoice']->member->first_name.' '.$row['invoice']->member->last_name),
            $row['email'] ?? ($row['phone'] ? 'none on file' : 'none on file, will be skipped'),
            $row['phone'] ?? '-',
            $row['invoice']->due_date->toDateString(),
            match (true) {
                $row['days'] < 0 => abs($row['days']).' days before',
                $row['days'] > 0 => $row['days'].' days after',
                default => 'due date',
            },
            number_format($row['invoice']->payableBalance(), 2),
        ])->all());
        $this->info("{$due->filter(fn (array $row) => $row['email'] || $row['phone'])->count()} reminder(s) would be sent.");

        if (! ReminderPolicy::enabled()) {
            $this->warn('Invoice reminders are turned off, so nothing goes out until they are turned on.');
        }

        return self::SUCCESS;
    }
}
