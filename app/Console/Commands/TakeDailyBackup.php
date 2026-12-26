<?php

namespace App\Console\Commands;

use App\Backups\Vault;
use Illuminate\Console\Command;

/**
 * The scheduled half of §13's "a daily automatic backup, beside the
 * manual one". A failure is thrown and not swallowed, so it reaches the
 * log: a backup that quietly stopped is found out on the worst day.
 */
class TakeDailyBackup extends Command
{
    protected $signature = 'backup:daily';

    protected $description = 'Write a full backup to the private disk and drop the oldest ones';

    public function handle(Vault $vault): int
    {
        $this->info($vault->take());

        return self::SUCCESS;
    }
}
