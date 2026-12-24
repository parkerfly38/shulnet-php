<?php

namespace App\Console\Commands;

use App\Services\WorshipSchedule\ScheduleMailer;
use App\Services\WorshipSchedule\SchedulePolicy;
use Illuminate\Console\Command;

class SendWeeklySchedule extends Command
{
    protected $signature = 'services:email-schedule
                            {--dry-run : Show the next email and how many people get it, without sending}';

    protected $description = 'Email members the weekly service schedule when it is due';

    public function handle(ScheduleMailer $mailer): int
    {
        if ($this->option('dry-run')) {
            $next = SchedulePolicy::nextEmailAfter(SchedulePolicy::now());
            $this->info("Next email: {$next->format('l, F j \\a\\t g:i A')}, for the week from ".SchedulePolicy::weekEmailedOn($next)->format('l, F j').", to {$mailer->recipients()->count()} address(es).");

            if (! SchedulePolicy::emailEnabled()) {
                $this->warn('The weekly email is turned off, so nothing goes out until it is turned on.');
            }

            return self::SUCCESS;
        }

        if (! $week = SchedulePolicy::weekDue()) {
            $this->info('No weekly schedule email is due.');

            return self::SUCCESS;
        }

        $result = $mailer->send($week);
        $this->info("Sent the week from {$week->toDateString()} to {$result['sent']} address(es).");

        if ($result['failed']) {
            $this->error('Failed to send to: '.implode(', ', $result['failed']));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
