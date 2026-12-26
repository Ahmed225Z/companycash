<?php

use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Actions\ApprovePayroll;
use App\Domain\Payroll\Actions\GiveAdvance;
use App\Domain\Payroll\Actions\ReopenPayroll;
use App\Domain\Payroll\Exceptions\PayrollException;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Payroll\Services\Advances;
use App\Domain\Payroll\Services\PayrollBuilder;
use App\Livewire\Payroll\Sheet;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| P14.1 to P14.3 — the sheet, the commission and the advances (§9, §15-6).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    app()->setLocale('ar');
    $this->seed(ExpenseCategorySeeder::class);
    $this->actingAs(User::factory()->manager()->create());
    $this->team = Department::query()->where('slug', 'programming')->firstOrFail();
});

function hire(Department $team, string $name, int $salary): Employee
{
    return Employee::factory()->on($team)->create(['name' => $name, 'salary' => $salary]);
}

function approveSheet(string $month): PayrollSheet
{
    return app(ApprovePayroll::class)->handle(app(PayrollBuilder::class)->open($month));
}

test('approving the sheet files a salary for everybody on it, on their own department', function () {
    hire($this->team, 'أحمد', 10000);
    hire(Department::query()->where('slug', 'social-media')->firstOrFail(), 'سارة', 8000);

    approveSheet('2026-11');

    $expenses = Expense::query()->with(['category', 'department'])->orderByDesc('amount')->get();

    expect($expenses)->toHaveCount(2)
        ->and($expenses[0]->spent_at->toDateString())->toBe('2026-11-30')
        ->and($expenses[0]->department->slug)->toBe('programming')
        ->and($expenses[0]->category->slug)->toBe('salaries-engineering')
        ->and($expenses[0]->beneficiary)->toBe('أحمد')
        ->and($expenses[1]->category->slug)->toBe('salaries-social-media');
});

test('an advance comes off the salary, and the two come to the salary and no more', function () {
    $ahmed = hire($this->team, 'أحمد', 10000);
    app(GiveAdvance::class)->handle($ahmed, '3000', '2026-11-10', '2026-11');

    approveSheet('2026-11');

    expect(Money::sum(Expense::query()->pluck('amount')))->toBe('10000.00')
        ->and((string) Expense::query()->where('system_source', 'payroll')->sole()->amount)->toBe('7000.00')
        ->and(Advances::outstanding()->count())->toBe(0);
});

test('an advance the payroll has taken is not edited or deleted from the expenses', function () {
    $ahmed = hire($this->team, 'أحمد', 10000);
    $advance = app(GiveAdvance::class)->handle($ahmed, '3000', '2026-11-10', '2026-11');
    approveSheet('2026-11');

    app(DeleteExpense::class)->handle($advance->refresh());
})->throws(ExpenseException::class);

test('the commission is the rate on what was collected in the month (§9)', function () {
    $sales = User::factory()->sales()->create();
    $seller = Employee::factory()
        ->of($sales)
        ->sales(5)
        ->create(['name' => 'منى', 'salary' => 4000]);

    foreach (['2026-11-05' => '20000', '2026-11-20' => '10000', '2026-12-01' => '99999'] as $day => $amount) {
        app(RecordIncome::class)->handle([
            'collected_at' => $day, 'client_id' => Client::factory()->create(['sales_user_id' => $sales->getKey()])->getKey(),
            'service_id' => Service::query()->where('code', 'development')->value('id'),
            'description' => 'موقع', 'amount' => $amount,
        ]);
    }

    $line = app(PayrollBuilder::class)->open('2026-11')->lines()->where('employee_id', $seller->getKey())->sole();

    expect((string) $line->commission)->toBe('1500.00')->and($line->net())->toBe('5500.00');
});

test('a sheet that would pay somebody less than nothing is refused, and files nothing', function () {
    $ahmed = hire($this->team, 'أحمد', 1000);
    hire($this->team, 'باسم', 5000);
    app(GiveAdvance::class)->handle($ahmed, '3000', '2026-11-10', '2026-11');

    expect(fn () => approveSheet('2026-11'))->toThrow(PayrollException::class)
        ->and(Expense::query()->where('system_source', 'payroll')->count())->toBe(0);
});

test('reopening takes the expenses back and the advance is owed again', function () {
    $ahmed = hire($this->team, 'أحمد', 10000);
    app(GiveAdvance::class)->handle($ahmed, '3000', '2026-11-10', '2026-11');
    $sheet = approveSheet('2026-11');

    app(ReopenPayroll::class)->handle($sheet);

    expect(Expense::query()->sole()->system_source)->toBeNull()
        ->and(Advances::outstanding()->count())->toBe(1);

    // And approved again it files once, not twice.
    approveSheet('2026-11');
    expect(Money::sum(Expense::query()->pluck('amount')))->toBe('10000.00');
});

test('a sheet is not approved twice', function () {
    hire($this->team, 'أحمد', 10000);
    approveSheet('2026-11');

    approveSheet('2026-11');
})->throws(PayrollException::class);

test('the screen keeps what is typed and approves the month', function () {
    $ahmed = hire($this->team, 'أحمد', 10000);
    $this->actingAs(User::factory()->officeManager()->create());

    $sheet = Livewire::test(Sheet::class)->set('month', '2026-11')->assertSee('أحمد');
    $line = PayrollSheet::of('2026-11')->lines()->sole();

    $sheet->set("lines.{$line->id}.bonus", '500')
        ->set("lines.{$line->id}.deduction", '200')
        ->assertHasNoErrors()
        ->call('approve')
        ->assertSee(__('payroll.status.approved'));

    expect((string) Expense::query()->sole()->amount)->toBe('10300.00')
        ->and(Expense::query()->sole()->employee_id)->toBe($ahmed->getKey());

    // Taking it back is the general manager's.
    $sheet->call('reopen')->assertForbidden();
});

test('the screen refuses a figure below zero and keeps the old one', function () {
    hire($this->team, 'أحمد', 10000);
    $sheet = Livewire::test(Sheet::class)->set('month', '2026-11');
    $line = PayrollSheet::of('2026-11')->lines()->sole();

    $sheet->set("lines.{$line->id}.salary", '-5')->assertHasErrors("lines.{$line->id}.salary");

    expect((string) $line->refresh()->salary)->toBe('10000.00');
});

test('an advance is given from the screen', function () {
    $ahmed = hire($this->team, 'أحمد', 10000);

    Livewire::test(Sheet::class)
        ->call('newAdvance')
        ->set('advance_employee', (string) $ahmed->getKey())
        ->set('advance_amount', '1500')
        ->call('giveAdvance')
        ->assertHasNoErrors()
        ->assertSee(money('1500'));

    expect(Expense::query()->sole()->category->type->value)->toBe('advance');
});
