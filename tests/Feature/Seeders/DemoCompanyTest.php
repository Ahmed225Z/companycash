<?php

use App\Domain\Access\Enums\Role;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Every ledger table and how many rows it holds.
 *
 * @return array<string, int>
 */
function demoLedgers(): array
{
    return collect([
        'expenses', 'income_entries', 'income_direct_costs', 'clients', 'employees', 'receivables',
        'capital_movements', 'payroll_sheets', 'payroll_lines', 'recurring_templates', 'exchange_rates', 'period_locks',
    ])->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => Role::Manager->value, 'is_active' => true]);
});

test('every module has something in it and nothing is dated in the future', function (string $day) {
    // The first of a month, a short month and the end of the year: the
    // days a loop over months goes wrong on.
    $this->travelTo(Carbon::parse($day.' 12:00'));

    $this->seed(DemoCompanySeeder::class);

    expect(demoLedgers())->each->toBeGreaterThan(0)
        ->and(DB::table('expenses')->where('spent_at', '>', $day.' 23:59:59')->count())->toBe(0)
        ->and(DB::table('income_entries')->where('collected_at', '>', $day.' 23:59:59')->count())->toBe(0)
        ->and(DB::table('receivables')->distinct()->count('status'))->toBe(3)
        ->and(Expense::query()->where('status', 'draft')->count())->toBeGreaterThan(0);

    // A team's salaries come from its payroll and from nowhere else.
    $lines = ExpenseCategory::query()->whereIn('slug', [
        'salaries-engineering', 'salaries-social-media', 'salaries-sales', 'salaries-administration-hr',
    ])->pluck('id');

    expect(Expense::query()->whereIn('expense_category_id', $lines)->whereNull('payroll_line_id')->count())->toBe(0);
})->with(['2026-12-29', '2027-01-01', '2027-02-28', '2027-03-31']);

test('it refuses books that already have a row, and writes nothing', function () {
    $this->seed(DemoCompanySeeder::class);

    $before = demoLedgers();

    expect(fn () => $this->seed(DemoCompanySeeder::class))->toThrow(RuntimeException::class, 'already has rows')
        ->and(demoLedgers())->toBe($before);
});

test('a production installation has to ask for it by name', function () {
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => app(DemoCompanySeeder::class)->setContainer($this->app)->run())
        ->toThrow(RuntimeException::class, 'DEMO_DATA=1')
        ->and(array_sum(demoLedgers()))->toBe(0);
});

test('the accounts it makes do not open with the password in the repository', function () {
    $password = $this->admin->password;

    $this->seed(DemoCompanySeeder::class);

    foreach ([AdminUserSeeder::OFFICE_MANAGER_EMAIL, AdminUserSeeder::SALES_EMAIL] as $email) {
        $user = User::query()->where('email', $email)->firstOrFail();

        expect(Hash::check(AdminUserSeeder::PASSWORD, $user->password))->toBeFalse();
    }

    expect($this->admin->fresh()->password)->toBe($password);
});
