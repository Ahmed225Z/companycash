<?php

use App\Backups\Backup;
use App\Backups\Restore;
use App\Backups\Shape;
use App\Domain\Capital\Actions\SaveCapitalMovement;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Actions\ApprovePayroll;
use App\Domain\Payroll\Actions\GiveAdvance;
use App\Domain\Payroll\Models\PayrollLine;
use App\Domain\Payroll\Services\PayrollBuilder;
use App\Domain\Receivables\Actions\SaveReceivable;
use App\Domain\Receivables\Actions\WriteOffReceivable;
use App\Domain\Recurring\Actions\SaveTemplate;
use App\Domain\Recurring\Models\RecurringTemplate;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Models\User;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
| P13.5 to P14.10 — the backup carries the capital, the receivables, the
| payroll and the recurring templates, with everything they point at.
*/

/**
 * @return array<string, list<mixed>>
 */
function everyTable(): array
{
    $tables = [];

    foreach (array_keys(Shape::TABLES) as $table) {
        $tables[$table] = DB::table($table)->orderBy('id')->get(Shape::columns($table))
            ->map(fn (object $row) => Shape::read($table, $row))
            ->all();
    }

    return $tables;
}

test('the capital, the receivables, the payroll and the templates come back as they were', function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    $this->seed(ExpenseCategorySeeder::class);
    $this->actingAs(User::factory()->manager()->create());

    $client = Client::factory()->create();
    $service = Service::query()->where('code', 'development')->value('id');
    $employee = Employee::factory()->on(Department::query()->where('slug', 'programming')->sole())
        ->create(['salary' => 10000]);

    app(SaveCapitalMovement::class)->handle(['type' => 'capital_deposit', 'moved_at' => '2026-01-01', 'description' => 'إيداع', 'amount' => '100000']);
    app(RecordSettingValue::class)->handle(Employee::COMMISSION_RATE, '5', '2026-01-01', $employee);
    app(GiveAdvance::class)->handle($employee, '2000', '2026-11-10', '2026-11');
    app(ApprovePayroll::class)->handle(app(PayrollBuilder::class)->open('2026-11'));

    $debt = fn (string $amount) => app(SaveReceivable::class)->handle([
        'client_id' => $client->getKey(), 'description' => 'باقة', 'due_at' => '2026-12-01', 'amount' => $amount,
    ]);
    app(RecordIncome::class)->handle([
        'collected_at' => '2026-12-05', 'client_id' => $client->getKey(), 'service_id' => $service,
        'description' => 'دفعة', 'amount' => '400', 'receivable_id' => $debt('1000')->getKey(),
    ]);
    app(WriteOffReceivable::class)->handle($debt('700'));

    app(SaveTemplate::class)->handle([
        'kind' => 'expense', 'frequency' => 'monthly', 'title' => 'إيجار', 'amount' => '15000', 'currency' => 'EGP',
        'expense_category_id' => ExpenseCategory::query()->where('slug', 'company-marketing')->value('id'),
        'next_on' => '2026-12-01', 'is_active' => true,
    ]);
    $this->artisan('recurring:run')->assertSuccessful();

    ClientSource::query()->firstOrFail()->update([
        'expense_category_id' => ExpenseCategory::query()->where('slug', 'company-marketing')->value('id'),
    ]);

    $before = everyTable();
    $file = '';
    app(Backup::class)->writeTo(function (string $chunk) use (&$file) {
        $file .= $chunk;
    });

    // What has happened since is what a restore takes away.
    app(SaveCapitalMovement::class)->handle(['type' => 'capital_withdraw', 'moved_at' => '2026-12-01', 'description' => 'سحب', 'amount' => '5000']);
    RecurringTemplate::query()->update(['title' => 'اتغيّر']);

    app(Restore::class)->fromJson($file);

    expect(everyTable())->toEqual($before)
        ->and(PayrollLine::query()->sole()->employee_id)->toBe($employee->getKey());

    foreach (Shape::BOOKS as $table) {
        expect($before[$table])->not->toBeEmpty();
    }
});
