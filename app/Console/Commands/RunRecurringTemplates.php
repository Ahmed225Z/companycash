<?php

namespace App\Console\Commands;

use App\Domain\Recurring\Actions\RunRecurring;
use Illuminate\Console\Command;

class RunRecurringTemplates extends Command
{
    protected $signature = 'recurring:run';

    protected $description = 'Raise the recurring expenses and receivables whose day has come';

    public function handle(RunRecurring $run): int
    {
        $result = $run->handle();

        $this->info($result['raised'].' raised');

        foreach ($result['failed'] as $title => $reason) {
            $this->error($title.': '.$reason);
        }

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
