<?php

namespace App\Console\Commands;

use App\Services\Sms\Sender;
use App\Services\Sms\SmsSettings;
use Illuminate\Console\Command;

class SendTextMessages extends Command
{
    protected $signature = 'sms:send';

    protected $description = 'Send the text messages that are waiting, outside quiet hours';

    public function handle(Sender $sender): int
    {
        if (! SmsSettings::ready()) {
            $this->info('Text messages are turned off or not set up.');

            return self::SUCCESS;
        }

        if ($until = SmsSettings::quietUntil()) {
            $this->info("Quiet hours: nothing goes out until {$until->format('g:i A')}.");

            return self::SUCCESS;
        }

        $result = $sender->run();
        $this->info("Sent {$result['sent']}, skipped {$result['skipped']}, failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
