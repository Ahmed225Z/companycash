<?php

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Trash\Bin;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

/*
| P12.1 — row 2 of the matrix, which is the one cell that depends on the
| movement in front of you: "edit or delete a movement ✓ / ✓ (movements of
| the last 30 days) / ✗".
|
| The window is measured against the day the money moved, not the day the
| row was typed in — a receipt entered today for last March is last
| March's movement, and March is what the reports have already said.
*/

function expenseOn(string $date): Expense
{
    $category = ExpenseCategory::factory()->create();

    return Expense::factory()->create([
        'expense_category_id' => $category->getKey(),
        'spent_at' => $date,
        'amount' => '1200.00',
    ]);
}

test('the office manager edits a movement inside the window', function () {
    $officeManager = User::factory()->officeManager()->create();
    $expense = expenseOn(today()->subDays(29)->toDateString());

    expect(Gate::forUser($officeManager)->allows('update', $expense))->toBeTrue()
        ->and(Gate::forUser($officeManager)->allows('delete', $expense))->toBeTrue();
});

test('the office manager does not edit a movement older than the window', function () {
    $officeManager = User::factory()->officeManager()->create();
    $expense = expenseOn(today()->subDays(31)->toDateString());

    expect(Gate::forUser($officeManager)->allows('update', $expense))->toBeFalse()
        ->and(Gate::forUser($officeManager)->allows('delete', $expense))->toBeFalse();
});

test('the edge of the window is the thirtieth day and it is inside', function () {
    $officeManager = User::factory()->officeManager()->create();

    expect(Gate::forUser($officeManager)->allows('update', expenseOn(today()->subDays(30)->toDateString())))
        ->toBeTrue();
});

test('the manager edits a movement of any age', function () {
    $manager = User::factory()->manager()->create();
    $expense = expenseOn(today()->subYears(3)->toDateString());

    expect(Gate::forUser($manager)->allows('update', $expense))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('delete', $expense))->toBeTrue();
});

test('the salesperson edits nothing, however new', function () {
    $sales = User::factory()->sales()->create();
    $expense = expenseOn(today()->toDateString());

    expect(Gate::forUser($sales)->allows('update', $expense))->toBeFalse()
        ->and(Gate::forUser($sales)->allows('create', Expense::class))->toBeFalse();
});

test('erasing a movement for good is the manager’s alone', function () {
    $expense = expenseOn(today()->toDateString());

    expect(Gate::forUser(User::factory()->manager()->create())->allows('forceDelete', $expense))->toBeTrue()
        // Inside their window, and still not theirs to end: the trash is
        // a way back from a mistake, and emptying it is not an edit.
        ->and(Gate::forUser(User::factory()->officeManager()->create())->allows('forceDelete', $expense))->toBeFalse();
});

test('a movement outside the window has no edit button rather than a refusal', function () {
    $this->actingAs(User::factory()->officeManager()->create());

    $recent = expenseOn(today()->subDays(2)->toDateString());
    $old = expenseOn(today()->subDays(90)->toDateString());

    $page = $this->get(route('expenses.index'))->assertOk();

    $page->assertSee("'expense-edit', { expense: {$recent->id} }", false)
        ->assertDontSee("'expense-edit', { expense: {$old->id} }", false)
        ->assertDontSee("'expense-delete', { expense: {$old->id} }", false);
});

test('the trash answers an old movement with a sentence, not an error page', function () {
    $officeManager = User::factory()->officeManager()->create();

    $expense = expenseOn(today()->subDays(120)->toDateString());
    $expense->delete();

    $this->actingAs($officeManager);

    Livewire::test(Bin::class)
        ->call('restore', $expense->getKey())
        ->assertDispatched('toast');

    expect(Expense::withTrashed()->find($expense->getKey())->trashed())->toBeTrue();
});

test('the trash puts back a movement inside the window', function () {
    $officeManager = User::factory()->officeManager()->create();

    $expense = expenseOn(today()->subDays(5)->toDateString());
    $expense->delete();

    $this->actingAs($officeManager);

    Livewire::test(Bin::class)->call('restore', $expense->getKey());

    expect(Expense::find($expense->getKey()))->not->toBeNull();
});
