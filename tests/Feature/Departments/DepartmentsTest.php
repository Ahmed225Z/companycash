<?php

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Actions\UpdateExpense;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Queries\ExpenseQuery;
use App\Domain\Organization\Models\Department;
use App\Exports\Sheets\GroupedSheet;
use App\Livewire\Expenses\Form;
use App\Livewire\Expenses\Table;
use App\Models\User;
use App\Reports\Grouping;
use App\Support\Money;
use Database\Seeders\DemoExpenseSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P12.3 — the department on every expense.
|
| The acceptance criterion is one sentence — every expense has a
| department, so a profit per department is possible — and it is a
| sentence about rows rather than about a screen. So the first tests here
| are about what cannot happen: an expense with no department, and a
| category whose silence leaves one undecided.
|
| The rest is the rule that makes it true without anybody being asked:
| the category suggests, the movement decides, and the shared department
| answers when neither has.
*/

function department(string $slug): Department
{
    return Department::query()->where('slug', $slug)->sole();
}

test('the nine departments arrive with the schema, and one of them is the shared one', function () {
    /*
     * They are written by the migration rather than by a seeder: the
     * column on the expense points at them, and a seeder is something an
     * installation may or may not have run.
     */
    expect(Department::count())->toBe(9)
        ->and(Department::query()->pluck('slug')->all())->toContain(
            'programming', 'social-media', 'google-ads', 'hosting', 'branding',
            'photography', 'sales-marketing', 'administration', 'shared',
        )
        ->and(Department::query()->where('is_shared', true)->count())->toBe(1)
        ->and(Department::shared()->slug)->toBe('shared');
});

test('the table refuses an expense with no department', function () {
    /*
     * The criterion in the schema rather than in a form: an import, a
     * restore and a seeder all write expenses, and none of them should
     * have to be trusted to remember.
     */
    $category = insertCategory();

    expect(fn () => DB::table('expenses')->insert([
        'expense_category_id' => $category,
        'amount' => 500,
        'spent_at' => today()->toDateString(),
    ]))->toThrow(QueryException::class);
});

test('an expense takes the department its category suggests', function () {
    $hosting = department('hosting');

    $category = ExpenseCategory::factory()->create(['default_department_id' => $hosting->getKey()]);

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'amount' => '1200.00',
        'spent_at' => today()->toDateString(),
    ]);

    expect($result->expense->department_id)->toBe($hosting->getKey());
});

test('an expense under a category that suggests nothing is shared', function () {
    // Which is the honest answer rather than a gap: nobody has said who
    // this was for, and "everybody" is what the company does with that.
    $category = ExpenseCategory::factory()->create(['default_department_id' => null]);

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'amount' => '300.00',
        'spent_at' => today()->toDateString(),
    ]);

    expect($result->expense->department)->not->toBeNull()
        ->and($result->expense->department->is_shared)->toBeTrue();
});

test('the department named on the movement wins over the one the category suggests', function () {
    $category = ExpenseCategory::factory()->create([
        'default_department_id' => department('programming')->getKey(),
    ]);

    // A laptop bought out of the subscriptions budget, for the
    // photographer: the category cannot say this and the person recording
    // it can.
    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'department_id' => department('photography')->getKey(),
        'amount' => '18000.00',
        'spent_at' => today()->toDateString(),
    ]);

    expect($result->expense->department->slug)->toBe('photography');
});

test('an edit keeps the department it was given, and an empty one goes back to the category', function () {
    $category = ExpenseCategory::factory()->create([
        'default_department_id' => department('programming')->getKey(),
    ]);

    $expense = Expense::factory()
        ->for_($category)
        ->inDepartment(department('photography'))
        ->create();

    $update = app(UpdateExpense::class);

    // The title changes and the department is not mentioned: an override
    // somebody chose is not re-decided by every later edit.
    $update->handle($expense, ['title' => 'عدسة']);

    expect($expense->fresh()->department->slug)->toBe('photography');

    // Handed an empty one, it reads the category again — the only way
    // back from an override.
    $update->handle($expense, ['department_id' => null]);

    expect($expense->fresh()->department->slug)->toBe('programming');
});

test('the filter narrows the table to one team, and the file it hands you with it', function () {
    $this->actingAs(User::factory()->create());

    $hosting = department('hosting');
    $branding = department('branding');

    $category = ExpenseCategory::factory()->named('الاشتراكات', 'Subscriptions')->create();

    Expense::factory()->for_($category)->inDepartment($hosting)->of(900)->on(today())->create();
    Expense::factory()->for_($category)->inDepartment($hosting)->of(100)->on(today())->create();
    Expense::factory()->for_($category)->inDepartment($branding)->of(4_000)->on(today())->create();

    $table = Livewire::test(Table::class)->set('department', (string) $hosting->getKey());

    expect($table->instance()->query()->count())->toBe(2)
        // The total under the table is the filtered result, and the
        // export reads the same filters off the same object.
        ->and($table->instance()->query()->total())->toBe(Money::of(1_000))
        ->and($table->instance()->filtering())->toBeTrue();

    // And a department nobody picked leaves the table whole.
    expect(Livewire::test(Table::class)->instance()->query()->count())->toBe(3);
});

test('a department nobody offered is read as no filter at all', function () {
    // The value arrives from a query string anybody can type into.
    $query = ExpenseQuery::read(['department' => 'all-of-them']);

    expect($query->departmentId)->toBeNull()
        ->and($query->narrowed())->toBeFalse();
});

test('the report grouped by department has a row per team and adds up to the period', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->inDepartment(department('hosting'))->of(1_500)->on(today())->create();
    Expense::factory()->for_($category)->inDepartment(department('google-ads'))->of(2_500)->on(today())->create();
    Expense::factory()->for_($category)->inDepartment(department('google-ads'))->of(500)->on(today())->create();

    $sheet = (new GroupedSheet(DateRange::unbounded(), Grouping::Department))->sheet();

    expect($sheet->count())->toBe(2)
        // Biggest first, like every other grouping.
        ->and($sheet->rows[0][0])->toBe(department('google-ads')->name)
        ->and($sheet->rows[0][1])->toBe(2)
        ->and($sheet->rows[0][2])->toBe(Money::of(3_000))
        // Every expense carries a department, so the rows come to the
        // period's own total — which is what makes a profit per
        // department possible at all.
        ->and(Money::sum(array_column($sheet->rows, 2)))->toBe(Money::of(4_500));
});

test('the form fills the department in from the category, and leaves it open', function () {
    $this->actingAs(User::factory()->create());

    $category = ExpenseCategory::factory()->create([
        'default_department_id' => department('social-media')->getKey(),
    ]);

    $form = Livewire::test(Form::class)
        ->call('create')
        ->call('pickCategory', $category->getKey());

    $form->assertSet('department_id', (string) department('social-media')->getKey());

    // Changed by hand, and that is what is written.
    $form->set('department_id', (string) department('branding')->getKey())
        ->set('amount', '750')
        ->set('spent_at', today()->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    expect(Expense::query()->sole()->department->slug)->toBe('branding');
});

test('every expense in the seeded ledger has a department, and not all the same one', function () {
    /*
     * The acceptance criterion read against the data the system actually
     * ships with — the eighteen months the demo seeder writes, which go
     * in behind the action and so keep the rule by hand.
     */
    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(DemoExpenseSeeder::class);

    expect(Expense::query()->whereNull('department_id')->count())->toBe(0)
        ->and(Expense::query()->distinct()->count('department_id'))->toBeGreaterThan(3);
});

test('a branch inherits the department of the branch above it', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $servers = ExpenseCategory::query()->where('slug', 'servers-hosting-servers')->sole();
    $electricity = ExpenseCategory::query()->where('slug', 'place-cost-electricity')->sole();
    $engineering = ExpenseCategory::query()->where('slug', 'salaries-engineering')->sole();

    // Named nowhere itself, so it reads its band: Appendix B puts
    // "(استضافة)" beside the servers band and nothing beside its lines.
    expect($servers->defaultDepartment->slug)->toBe('hosting')
        ->and($electricity->defaultDepartment->slug)->toBe('shared')
        // Except where a line names its own, which the salaries do: the
        // band is filed by employee and names none at all.
        ->and($engineering->defaultDepartment->slug)->toBe('programming')
        ->and($engineering->parent->default_department_id)->toBeNull();
});
