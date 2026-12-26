<?php

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Reporting\Services\ClientReadings;
use App\Domain\Reporting\Services\DepartmentProfit;
use App\Domain\Reporting\Services\Indicators;
use App\Domain\Reporting\Services\ProfitLedger;
use App\Domain\Reporting\Services\StaffReadings;
use App\Domain\Reporting\Services\YearlyTrend;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Domain\Treasury\Models\Account;
use App\Exports\Dataset;
use App\Livewire\Reporting\Indicators as IndicatorsScreen;
use App\Livewire\Reporting\MySales;
use App\Livewire\Reports\Builder;
use App\Models\User;
use App\Reports\Grouping;
use App\Reports\ReportType;
use App\Support\Format;
use App\Support\Money;
use App\Support\Settings;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P14.4 to P14.9 — the reports a decision is made from (§10, §10-أ)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    app()->setLocale('ar');
    $this->seed(ExpenseCategorySeeder::class);
    $this->actingAs(User::factory()->manager()->create());
});

/** A collection whose net is its amount: no cost and no invoice. */
function netIncome(string $service, string $amount, string $day, ?Client $client = null, array $more = []): IncomeEntry
{
    return IncomeEntry::query()->forceCreate($more + [
        'description' => 'x',
        'currency' => 'EGP',
        'fx_rate' => 1,
        'status' => ApprovalStatus::Approved,
        'account_id' => Account::default()->getKey(),
        'service_id' => Service::query()->where('code', $service)->sole()->getKey(),
        'client_id' => ($client ?? Client::factory()->create())->getKey(),
        'amount' => $amount,
        'amount_egp' => $amount,
        'direct_cost_egp' => '0.00',
        'tax_egp' => '0.00',
        'net_egp' => $amount,
        'collected_at' => $day,
    ]);
}

function branchSpend(string $category, string $department, string $amount, string $day, array $more = []): Expense
{
    return Expense::factory()->create($more + [
        'expense_category_id' => ExpenseCategory::query()->where('slug', $category)->sole()->getKey(),
        'department_id' => Department::query()->where('slug', $department)->sole()->getKey(),
        'amount' => $amount,
        'spent_at' => $day,
    ]);
}

function november(): DateRange
{
    return DateRange::custom('2026-11-01', '2026-11-30');
}

/**
 * @return array<string, array<string, mixed>> department slug => its row
 */
function departmentRows(): array
{
    return collect(app(DepartmentProfit::class)->in(november()))
        ->keyBy(fn (array $row) => $row['department']->slug)
        ->all();
}

test('a department is its income less its salaries, its spending and its part of the shared', function () {
    netIncome('hosting', '30000', '2026-11-05');
    netIncome('development', '10000', '2026-11-06');
    branchSpend('salaries', 'programming', '4000', '2026-11-30');
    branchSpend('company-marketing', 'programming', '1000', '2026-11-10');
    branchSpend('company-marketing', 'shared', '8000', '2026-11-10');

    $rows = departmentRows();

    // The shared 8,000 by income: three quarters and a quarter.
    expect($rows['hosting']['net'])->toBe('24000.00')
        ->and($rows['programming']['profit'])->toBe('5000.00')
        ->and($rows['programming']['shared'])->toBe('2000.00')
        ->and($rows['programming']['net'])->toBe('3000.00')
        ->and($rows['shared']['net'])->toBe('0.00');
});

test('however the shared money is parted, the departments come to the company\'s profit', function (string $method) {
    app(RecordSettingValue::class)->handle('shared_allocation_method', $method, '2026-01-01');

    Employee::factory()->on(Department::query()->where('slug', 'programming')->sole())->count(2)->create();
    netIncome('hosting', '1000', '2026-11-05');
    netIncome('development', '2000', '2026-11-06');
    netIncome('smm', '333.33', '2026-11-07');
    branchSpend('company-marketing', 'shared', '100.01', '2026-11-10');
    branchSpend('salaries', 'administration', '500', '2026-11-10');

    $rows = departmentRows();
    $profit = ProfitLedger::total(app(ProfitLedger::class)->months(november()))['profit'];

    expect(Money::sum(array_column($rows, 'net')))->toBe($profit)
        ->and($rows['shared']['net'])->toBe($method === Settings::SHARE_NONE ? '-100.01' : '0.00');
})->with(Settings::ALLOCATIONS);

test('a client is new, continuing or stopped by what they paid and not by a field', function () {
    [$old, $new, $gone] = Client::factory()->count(3)->create();
    netIncome('smm', '1000', '2026-10-05', $old);
    netIncome('smm', '3000', '2026-11-05', $old);
    netIncome('smm', '1000', '2026-11-05', $new);
    netIncome('smm', '500', '2026-10-05', $gone);

    $rows = collect(app(ClientReadings::class)->in(november()))->keyBy(fn (array $row) => $row['client']->getKey());

    expect($rows[$old->getKey()]['state'])->toBe(ClientReadings::CONTINUING)
        ->and($rows[$old->getKey()]['share'])->toBe(75.0)
        ->and($rows[$new->getKey()]['state'])->toBe(ClientReadings::NEW)
        ->and($rows[$gone->getKey()]['state'])->toBe(ClientReadings::STOPPED);

    // Over the 25% limit is said on the row, with the average under them.
    $sheet = ReportType::Clients->builder(november(), Grouping::Month)->sheet();
    expect($sheet->rows[0][6])->toContain('25')
        ->and($sheet->rows[3][3])->toBe('2000.00');
});

test('the clients report is read by service and by salesperson', function () {
    $user = User::factory()->sales()->create();
    $seller = Employee::factory()->of($user)->sales(5)->create();
    $mine = Client::factory()->create(['sales_user_id' => $user->getKey()]);
    netIncome('smm', '1000', '2026-12-05', $mine);
    netIncome('hosting', '2000', '2026-12-05');

    $total = fn (array $set) => Livewire::test(Builder::class)
        ->set('type', 'clients')->set($set)
        ->viewData('table')->sheet->totals[3];

    expect($total(['service' => (string) Service::query()->where('code', 'hosting')->value('id')]))->toBe('2000.00')
        ->and($total(['seller' => (string) $seller->getKey()]))->toBe('1000.00')
        ->and($total([]))->toBe('3000.00');
});

test('a channel is what it cost divided by the clients it brought', function () {
    $source = ClientSource::query()->firstOrFail();
    $source->update(['expense_category_id' => ExpenseCategory::query()->where('slug', 'company-marketing')->value('id')]);
    branchSpend('company-marketing', 'sales-marketing', '3000', '2026-11-03');

    foreach (['4000', '5000'] as $amount) {
        netIncome('smm', $amount, '2026-11-05', Client::factory()->create(['source_id' => $source->getKey()]));
    }

    // Not new: they first paid in October.
    $old = Client::factory()->create(['source_id' => $source->getKey()]);
    netIncome('smm', '9000', '2026-10-05', $old);
    netIncome('smm', '9000', '2026-11-05', $old);

    expect(app(ClientReadings::class)->sources(november()))->toHaveCount(1)
        ->and(app(ClientReadings::class)->sources(november())[0])->toMatchArray([
            'spent' => '3000.00', 'clients' => 2, 'net' => '9000.00', 'cost' => '1500.00', 'return' => '3.00',
        ]);
});

test('a salesperson is their clients\' income over what they were paid', function () {
    $seller = Employee::factory()->sales(5)->create(['started_on' => '2025-11-01']);
    netIncome('smm', '20000', '2026-11-05', more: ['sales_employee_id' => $seller->getKey()]);
    branchSpend('salaries', 'sales-marketing', '4000', '2026-11-30', ['employee_id' => $seller->getKey()]);

    $row = app(StaffReadings::class)->sales(november())[0];

    expect($row['multiple'])->toBe('5.00')
        ->and($row['cost'])->toBe('4000.00')
        ->and($row['months'])->toBe(12);
});

test('who left is counted with everything they cost, and nobody else is', function () {
    $left = Employee::factory()->create(['started_on' => '2025-01-01', 'ended_on' => '2026-11-15']);
    Employee::factory()->create(['started_on' => '2025-01-01']);
    branchSpend('salaries', 'programming', '1000', '2025-03-01', ['employee_id' => $left->getKey()]);
    branchSpend('salaries', 'programming', '2000', '2026-03-01', ['employee_id' => $left->getKey()]);

    $rows = app(StaffReadings::class)->leavers(november());

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['cost'])->toBe('3000.00')
        ->and($rows[0]['months'])->toBe(22);
});

test('the year that is running is compared stretched to twelve months', function () {
    Carbon::setTestNow('2026-06-15 10:00:00');
    netIncome('smm', '1000', '2025-03-01');
    branchSpend('salaries', 'programming', '500', '2025-04-01');
    netIncome('smm', '1000', '2026-02-01');

    $rows = app(YearlyTrend::class)->years();

    expect(array_column($rows, 'year'))->toBe([2025, 2026, 2026])
        ->and($rows[0]['margin'])->toBe(50.0)
        ->and($rows[1])->toMatchArray(['estimated' => false, 'income' => '1000.00', 'income_growth' => null])
        ->and($rows[2])->toMatchArray(['estimated' => true, 'income' => '2000.00', 'income_growth' => 100.0]);
});

test('the eight indicators are worked out by their own formulas (§10-أ)', function () {
    Service::query()->update(['is_recurring' => false]);
    Service::query()->where('code', 'hosting')->update(['is_recurring' => true]);
    netIncome('hosting', '4000', '2026-11-05');
    netIncome('smm', '6000', '2026-11-05');
    branchSpend('salaries', 'programming', '6000', '2026-11-30');
    branchSpend('salaries', 'sales-marketing', '1000', '2026-11-30');
    branchSpend('company-marketing', 'sales-marketing', '500', '2026-11-30');
    branchSpend('company-marketing', 'shared', '3500', '2026-11-30');

    $lines = array_column(app(Indicators::class)->in(Carbon::parse('2026-11-01')), null, 'key');

    expect(array_map(fn (array $line) => $line['value'], $lines))->toBe([
        'net_profit' => '-1000.00',
        'payroll_share' => 70.0,
        'sales_share' => 50.0,
        'shared_share' => 35.0,
        'top_client_share' => 60.0,
        'break_even' => 10.0,
        'recurring_share' => 40.0,
        'overdue' => '0.00',
    ])
        // One losing month is not two, and 40% is not under 40%.
        ->and(array_keys(array_filter($lines, fn (array $line) => $line['alert'])))
        ->toBe(['payroll_share', 'sales_share', 'shared_share', 'top_client_share', 'break_even']);
});

test('a month is held to the limit it had, and two losing months are a warning', function () {
    app(RecordSettingValue::class)->handle('alert_payroll_share_max', '80', '2026-12-01');

    foreach (['2026-10', '2026-11', '2026-12'] as $month) {
        netIncome('smm', '1000', $month.'-05');
        branchSpend('salaries', 'programming', $month === '2026-10' ? '600' : '1100', $month.'-06');
    }

    $alerts = fn (string $month) => array_column(app(Indicators::class)->in(Carbon::parse($month.'-01')), 'alert', 'key');

    expect($alerts('2026-10')['payroll_share'])->toBeTrue()
        ->and($alerts('2026-11')['net_profit'])->toBeFalse()
        ->and($alerts('2026-12')['net_profit'])->toBeTrue();
});

test('a month with no income has no shares rather than shares of zero', function () {
    branchSpend('salaries', 'programming', '1000', '2026-11-05');

    Livewire::test(IndicatorsScreen::class)
        ->set('month', '2026-11')
        ->assertSee(__('indicators.no_income'))
        ->set('month', '2031-01')
        ->assertSet('month', '2026-12');
});

test('a salesperson sees their own clients and commission and nobody else\'s (§15-9)', function () {
    $users = User::factory()->sales()->count(2)->create();
    [$mine, $other] = $users->map(fn (User $user) => Employee::factory()->of($user)->sales(10)->create());
    $myClient = Client::factory()->create(['name' => 'عميل ليا', 'sales_user_id' => $users[0]->getKey()]);
    $theirs = Client::factory()->create(['name' => 'عميل لغيري', 'sales_user_id' => $users[1]->getKey()]);
    netIncome('smm', '5000', '2026-12-05', $myClient);
    netIncome('smm', '7000', '2026-12-05', $theirs);

    Livewire::actingAs($users[0])
        ->test(MySales::class)
        ->set('seller', (string) $other->getKey())
        ->assertSee('عميل ليا')
        ->assertDontSee('عميل لغيري')
        ->assertViewHas('commission', Format::money('500'));
});

test('an account tied to no employee is told so', function () {
    Livewire::actingAs(User::factory()->sales()->create())
        ->test(MySales::class)
        ->assertSee(__('my_sales.unlinked'));
});

test('the owners\' reports are the general manager\'s alone', function () {
    Livewire::test(Builder::class)->set('type', 'net_position')->assertViewHas('report', ReportType::NetPosition);

    Livewire::actingAs(User::factory()->officeManager()->create())
        ->test(Builder::class)
        ->assertDontSee(ReportType::NetPosition->label())
        ->set('type', 'net_position')
        ->assertViewHas('report', ReportType::Expenses);
});

test('every one of them comes out as a file', function (string $format) {
    netIncome('smm', '5000', '2026-12-05');
    branchSpend('salaries', 'programming', '1000', '2026-12-05');

    foreach (ReportType::cases() as $report) {
        expect(Dataset::tryFrom($report->value) !== null || $report->builder(november(), Grouping::Month) !== null)->toBeTrue();

        Livewire::test(Builder::class)->set('type', $report->value)->call('export', $format)->assertHasNoErrors();
    }
})->with(['xlsx', 'csv']);
