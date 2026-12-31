<?php

namespace App\Console\Commands;

use App\Services\Statements\StatementEmailException;
use App\Services\Statements\StatementMailer;
use Illuminate\Console\Command;

class SendStatements extends Command
{
    protected $signature = 'statements:send {--limit=100 : The most to send in one run}';

    protected $description = 'Email the account and tax statements that are waiting to go out';

    public function handle(StatementMailer $mailer): int
    {
        try {
            $result = $mailer->sendQueued((int) $this->option('limit'));
        } catch (StatementEmailException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Sent {$result['sent']}, failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
