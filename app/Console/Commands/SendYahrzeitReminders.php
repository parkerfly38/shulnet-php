<?php

namespace App\Console\Commands;

use App\Services\YahrzeitReminders\PlannedReminder;
use App\Services\YahrzeitReminders\ReminderPolicy;
use App\Services\YahrzeitReminders\ReminderRunner;
use App\Services\YahrzeitReminders\ReminderSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendYahrzeitReminders extends Command
{
    protected $signature = 'yahrzeits:send-reminders
                            {--dry-run : List what would be sent without sending anything}
                            {--date= : With --dry-run, the day to list (Y-m-d format, defaults to today)}';

    protected $description = 'Remind mourners by email, push and text the configured number of days before a yahrzeit';

    public function handle(ReminderSchedule $schedule, ReminderRunner $runner): int
    {
        if ($this->option('dry-run')) {
            return $this->dryRun($schedule);
        }

        if ($this->option('date')) {
            $this->error('--date only works with --dry-run.');

            return self::INVALID;
        }

        if (! ReminderPolicy::enabled()) {
            $this->info('Yahrzeit reminders are turned off.');

            return self::SUCCESS;
        }

        $result = $runner->run();
        $this->info("Sent {$result['sent']} yahrzeit reminder(s).");

        if ($result['unreachable']) {
            $this->warn('No email address, device or phone to send to: '.implode(', ', $result['unreachable']));
        }

        if ($result['failed']) {
            $this->error('Failed to send to: '.implode(', ', $result['failed']));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function dryRun(ReminderSchedule $schedule): int
    {
        $date = $this->option('date');

        if ($date && ! CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d')) {
            $this->error('Enter the date as YYYY-MM-DD.');

            return self::INVALID;
        }

        $day = $date ? CarbonImmutable::parse($date) : ReminderSchedule::today();
        $planned = $schedule->between($day, $day);

        $this->table(['Mourner', 'Yahrzeit of', 'Observed', 'Days before', 'Email', 'Devices', 'Text'], $planned->map(fn (PlannedReminder $r) => [
            $r->memberName(),
            $r->yahrzeit->name,
            $r->observedOn->toDateString(),
            $r->daysBefore,
            $r->email ?? '-',
            count($r->deviceTokens),
            $r->phone ?? '-',
        ])->all());
        $this->info("{$planned->filter->reachable()->count()} reminder(s) would be sent.");

        if (! ReminderPolicy::enabled()) {
            $this->warn('Yahrzeit reminders are turned off, so nothing goes out until they are turned on.');
        }

        return self::SUCCESS;
    }
}
