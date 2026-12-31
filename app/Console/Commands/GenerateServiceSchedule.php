<?php

namespace App\Console\Commands;

use App\Services\WorshipSchedule\ScheduleGenerator;
use Illuminate\Console\Command;

class GenerateServiceSchedule extends Command
{
    protected $signature = 'services:generate';

    protected $description = 'Put service times on the calendar from the service schedule rules, keeping changes made by hand';

    public function handle(ScheduleGenerator $generator): int
    {
        if ($missing = $generator->run()) {
            $this->warn("{$missing} service time(s) could not be worked out. Check the latitude and longitude in Settings.");
        }
        $this->info('The service schedule is up to date.');

        return self::SUCCESS;
    }
}
