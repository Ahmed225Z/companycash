<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            SettingsSeeder::class,
            ExpenseCategorySeeder::class,
        ]);

        // Eighteen months of invented spending belongs in development only;
        // a real installation starts with an empty ledger.
        if (! app()->isProduction()) {
            $this->call(DemoExpenseSeeder::class);
        }
    }
}
