<?php

namespace App\Console\Commands;

use App\Services\SignUps\Reminders;
use App\Services\SignUps\SlotClaims;
use Illuminate\Console\Command;

class SendSignUpReminders extends Command
{
    protected $signature = 'signups:send-reminders {--dry-run : List who would be reminded without sending anything}';

    protected $description = 'Email members about the sign-up sheet slots they took, the number of days before that each sheet asks for';

    public function handle(Reminders $reminders): int
    {
        $today = SlotClaims::today();

        if ($this->option('dry-run')) {
            $this->table(['Member', 'Sheet', 'Slot', 'Date'], $reminders->due($today)->map(fn ($claim) => [
                trim("{$claim->member->first_name} {$claim->member->last_name}"),
                $claim->slot->form->name,
                $claim->slot->label,
                $claim->slot->date->toDateString(),
            ])->all());

            return self::SUCCESS;
        }

        $result = $reminders->send($today);
        $this->info("Sent {$result['sent']} sign-up reminder(s).");

        if ($result['no_email']) {
            $this->warn('No email address on file: '.implode(', ', $result['no_email']));
        }

        if ($result['failed']) {
            $this->error('Failed to send to: '.implode(', ', $result['failed']));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
