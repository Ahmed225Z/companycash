<?php

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Organization\Actions\DeleteEmployee;
use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Livewire\Expenses\Form;
use App\Models\User;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P14.3 — an expense in the salaries and the advances names a person
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    $this->seed(ExpenseCategorySeeder::class);
    $this->actingAs(User::factory()->manager()->create());

    $this->department = Department::query()->where('slug', 'programming')->sole();
    $this->employee = Employee::factory()->on($this->department)->create(['name' => 'سارة علي']);
});

function branchId(string $slug): int
{
    return ExpenseCategory::query()->where('slug', $slug)->sole()->getKey();
}

test('the person is asked for in those two branches and nowhere else', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->call('pickCategory', branchId('salaries'))
        ->assertSee(__('expenses.hints.employee'))
        ->call('pickCategory', branchId('company-marketing'))
        ->assertDontSee(__('expenses.hints.employee'));
});

test('choosing the person fills in their name and their team, and an advance comes off the month', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->call('pickCategory', branchId('advances'))
        ->set('employee_id', (string) $this->employee->getKey())
        ->assertSet('beneficiary', 'سارة علي')
        ->assertSet('department_id', (string) $this->department->getKey())
        ->set('amount', '1500')
        ->set('spent_at', '2026-12-10')
        ->call('save')
        ->assertHasNoErrors();

    $expense = Expense::query()->sole();

    expect($expense->employee_id)->toBe($this->employee->getKey())
        ->and($expense->advance_month->toDateString())->toBe('2026-12-01');
});

test('an expense moved out of the advances is nobody\'s advance any more', function () {
    $expense = Expense::factory()->create([
        'expense_category_id' => branchId('advances'),
        'employee_id' => $this->employee->getKey(),
        'advance_month' => '2026-12-01',
        'spent_at' => '2026-12-10',
    ]);

    Livewire::test(Form::class)
        ->call('edit', $expense->getKey())
        ->call('pickCategory', branchId('company-marketing'))
        ->call('save')
        ->assertHasNoErrors();

    expect($expense->refresh()->employee_id)->toBeNull()
        ->and($expense->advance_month)->toBeNull();
});

test('somebody with money behind them is not deleted', function () {
    Expense::factory()->create(['expense_category_id' => branchId('salaries'), 'employee_id' => $this->employee->getKey()]);

    expect(fn () => app(DeleteEmployee::class)->handle($this->employee))->toThrow(EmployeeException::class)
        ->and(Employee::query()->count())->toBe(1);
});
