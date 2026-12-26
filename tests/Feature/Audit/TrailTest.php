<?php

use App\Domain\Access\Actions\CreateUser;
use App\Domain\Access\Actions\UpdateUser;
use App\Domain\Access\Enums\Role;
use App\Domain\Audit\Services\Trail;
use App\Domain\Expenses\Actions\CreateCategory;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Actions\UpdateCategory;
use App\Domain\Expenses\Actions\UpdateExpense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Audit\Table;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/*
| P12.2 — the trail, and the one claim the specification makes about it:
| every addition, edit and deletion in any module leaves a line with two
| values on it (§3-1).
|
| That claim is what the first two tests here are. They are written
| against the columns rather than against a screen, because the trail is
| read by things that are not screens — the report, the export, and
| whoever is asked a year from now what this figure used to be.
|
| The second half of the acceptance criterion — that an edit to a closed
| month must give a reason — is PeriodsTest's (P12.11). What is tested here
| is that a reason travels with the change and is kept, which is the half
| that belongs to the trail.
*/

beforeEach(function () {
    $this->manager = User::factory()->manager()->create();

    $this->actingAs($this->manager);
});

/**
 * Every line the trail holds, oldest first.
 *
 * @return Collection<int, object>
 */
function trailLines(?string $module = null)
{
    $query = DB::table('activity_logs')->orderBy('id');

    if ($module !== null) {
        $query->where('subject_type', $module);
    }

    return $query->get();
}

test('every module leaves a line with the value before and the value after', function () {
    $category = app(CreateCategory::class)->handle(['name_ar' => 'الكهرباء', 'name_en' => 'Electricity']);

    app(UpdateCategory::class)->handle($category, ['max_limit' => 12000]);

    $expense = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'amount' => 300,
        'spent_at' => '2026-11-10',
    ])->expense;

    app(UpdateExpense::class)->handle($expense, ['amount' => 450]);
    app(DeleteExpense::class)->handle($expense);

    $person = app(CreateUser::class)->handle([
        'name' => 'Mona Saleh',
        'email' => 'mona@xtreme.local',
        'role' => Role::OfficeManager,
        'password' => 'Sup3r!Secret',
    ]);

    app(UpdateUser::class)->handle($person, ['name' => 'Mona S. Saleh']);

    // The settings are the one module with no rows of its own, so they
    // are the one that could have been forgotten — and was, until now.
    Settings::set('warn_threshold_percent', 75);

    // Each module that has written anything, and every line it wrote.
    $modules = trailLines()->groupBy('subject_type');

    expect($modules->keys()->sort()->values()->all())
        ->toBe(['expense', 'expense_category', 'setting', 'user']);

    foreach (trailLines() as $line) {
        $old = json_decode((string) $line->old_values, true);
        $new = json_decode((string) $line->new_values, true);

        $where = $line->subject_type.' '.$line->action;

        expect($old)->toBeArray($where)
            ->and($new)->toBeArray($where)
            ->and($old)->not->toBe([], $where)
            // Both sides carry the same fields: a pair written as one
            // list cannot come apart (D-074).
            ->and(array_keys($old))->toBe(array_keys($new), $where);
    }
});

test('a line records the whole record, and never a secret', function () {
    $person = app(CreateUser::class)->handle([
        'name' => 'Mona Saleh',
        'email' => 'mona@xtreme.local',
        'role' => Role::OfficeManager,
        'password' => 'Sup3r!Secret',
    ]);

    $line = trailLines('user')->first();

    $values = json_decode((string) $line->new_values, true);

    expect($line->action)->toBe('created')
        ->and($values)->toHaveKeys(['name', 'email', 'role', 'is_active'])
        ->and($values['role'])->toBe(Role::OfficeManager->value)
        // A flag reads as a flag, not as 1 — the values go through the
        // model's casts on the way in.
        ->and($values['is_active'])->toBeTrue()
        // And the trail holds no secret of any kind, whatever was saved.
        ->and($values)->not->toHaveKey('password')
        ->and($values)->not->toHaveKey('remember_token')
        ->and((string) $line->new_values)->not->toContain($person->password);
});

test('a reason travels with the change and is kept on the line', function () {
    $category = ExpenseCategory::factory()->create();

    $expense = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'amount' => 300,
        'spent_at' => '2026-11-10',
    ])->expense;

    app(UpdateExpense::class)->handle($expense, ['amount' => 450], 'اتغيّرت الفاتورة من المورّد');
    app(DeleteExpense::class)->handle($expense, 'مصروف مكرر');

    $lines = trailLines('expense');

    expect($lines->pluck('action')->all())->toBe(['created', 'updated', 'deleted'])
        // Only a closed month asks for one, so an ordinary save leaves it
        // empty rather than inventing a sentence.
        ->and($lines[0]->reason)->toBeNull()
        ->and($lines[1]->reason)->toBe('اتغيّرت الفاتورة من المورّد')
        ->and($lines[2]->reason)->toBe('مصروف مكرر');
});

test('the screen says who, when, from which value to which, and why', function () {
    $category = ExpenseCategory::factory()->create();

    $expense = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'amount' => 300,
        'spent_at' => '2026-11-10',
    ])->expense;

    app(UpdateExpense::class)->handle($expense, ['amount' => 450], 'فاتورة معدّلة');

    Livewire::test(Table::class)
        ->assertOk()
        ->assertSee($this->manager->name)
        ->assertSee(__('audit.modules.expense'))
        ->assertSee(__('audit.actions.updated'))
        // The field as the column is named, and both sides of it.
        ->assertSee('amount')
        ->assertSee('300.00')
        ->assertSee('450.00')
        ->assertSee('فاتورة معدّلة')
        // A key that does not exist renders as the key itself.
        ->assertDontSee('audit.columns');
});

test('each filter narrows the trail down, and the four of them are one question', function () {
    $other = User::factory()->manager()->create(['name' => 'Hany Fathy']);

    $category = ExpenseCategory::factory()->create();

    $expense = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'amount' => 300,
        'spent_at' => '2026-11-10',
    ])->expense;

    // A second hand on the same system, and a line about something else.
    $this->actingAs($other);
    Settings::set('warn_threshold_percent', 75);
    $this->actingAs($this->manager);

    app(DeleteExpense::class)->handle($expense);

    $trail = app(Trail::class);

    expect($trail->count())->toBe(3)
        ->and($trail->count(user: $other->getKey()))->toBe(1)
        ->and($trail->count(module: ActivityLogger::SETTINGS))->toBe(1)
        ->and($trail->count(action: 'deleted'))->toBe(1)
        // Across filters it is one question with four parts: the other
        // manager deleted nothing.
        ->and($trail->count(user: $other->getKey(), action: 'deleted'))->toBe(0);

    /*
     * And the same answers through the screen, which is where a reader
     * actually asks them. Held against what is in the rows and not
     * against the labels: every label is also an option in one of the
     * four selects, so "the screen does not say deleted" is never true
     * of a screen that offers to filter by deletions.
     */
    Livewire::test(Table::class)
        ->set('person', (string) $other->getKey())
        // That hand changed a setting and nothing else.
        ->assertSee('warn_threshold_percent')
        ->assertDontSee('300.00')
        ->set('person', '')
        ->set('action', 'deleted')
        ->assertSee('300.00')
        ->assertDontSee('warn_threshold_percent')
        // A period with nothing in it says so rather than showing
        // everything.
        ->set('action', '')
        ->set('period', 'custom')
        ->set('from', '2020-01-01')
        ->set('to', '2020-01-31')
        ->assertSee(__('audit.empty.no_matches'));
});

test('the filters are in the link, so a line somebody found can be handed over', function () {
    Livewire::withQueryParams(['module' => ActivityLogger::SETTINGS, 'action' => 'updated'])
        ->test(Table::class)
        ->assertSet('module', ActivityLogger::SETTINGS)
        ->assertSet('action', 'updated');
});

test('every action in the domain writes to the trail', function () {
    /*
    | The claim is "every addition, edit and deletion in any module", and
    | the actions are the only way into any table — so the list of actions
    | is the list of things that have to leave a line. Written as a sweep
    | rather than as one test per action: a module added by a later phase
    | brings its own actions, and this is what notices the one that
    | forgot (P12.2).
    */
    $silent = [];

    // These two write no row of their own: each hands its row to an
    // action that is on this list and leaves the line there.
    $throughAnother = [
        'GiveAdvance.php' => ['CreateExpense'],
        'RunRecurring.php' => ['CreateExpense', 'SaveReceivable'],
    ];

    foreach (File::glob(app_path('Domain/*/Actions/*.php')) as $path) {
        $source = File::get($path);

        foreach ($throughAnother[basename($path)] ?? [] as $action) {
            expect($source)->toContain('private readonly '.$action);
        }

        if (isset($throughAnother[basename($path)])) {
            continue;
        }

        if (! str_contains($source, '->record(') && ! str_contains($source, '->recordOn(')) {
            $silent[] = basename($path);
        }
    }

    expect($silent)->toBe([]);
});
