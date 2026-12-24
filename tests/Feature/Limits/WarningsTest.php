<?php

use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Expenses\Form;
use App\Livewire\Expenses\QuickAdd;
use App\Livewire\Expenses\Table;
use App\Livewire\Limits\Bell;
use App\Livewire\Limits\Overview;
use App\Livewire\Limits\Warnings;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P6.6 — the overspend warning: lasting, and never in the way.
|
| The rule this phase exists for is a negative one, and it is the most
| important rule in the system: going over a limit never stops a save and
| never comes back as a validation error. So the first two tests record an
| expense that passes a ceiling and insist that the expense is there
| afterwards with no error against any field.
|
| The rest is about the other half of the promise: having let the money
| through, the system has to keep saying so. The warning is read from the
| state rather than remembered from the event, which is what makes it
| lasting — it survives a reload, it is on every screen, and a second
| expense against the same category does not add a second warning, it
| moves the figure in the one already there. The test for that spends
| 1,200 against a limit of 1,000 and then 300 more, and reads the sentence
| both times.
*/

beforeEach(function () {
    app()->setLocale('ar');

    // The two tests here that save through the expense form need the
    // permission to record one (P12.1).
    $this->actingAs(User::factory()->create());
});

/**
 * One category with a ceiling and nothing spent against it yet.
 */
function ceiling(float $max = 1000, string $ar = 'الكهرباء', string $en = 'Electricity'): ExpenseCategory
{
    return ExpenseCategory::factory()->named($ar, $en)->withLimits(null, $max)->create();
}

/**
 * The sentence the system is judged on, built the way the screen builds
 * it — so the wording lives in one place and the test reads the figures.
 */
function overspendSentence(ExpenseCategory $category, float $max, float $spent): string
{
    return __('limits.warnings.exceeded', [
        'name' => $category->name,
        'max' => money($max),
        'spent' => money($spent),
        'over' => money($spent - $max),
        'percent' => Format::number($spent / $max * 100),
    ]);
}

test('an expense over the limit is saved, and the warning says by how much', function () {
    /*
    | The acceptance test, written out: a limit of 1,000 and 1,200 spent
    | against it leaves the expense recorded and the warning reading "over
    | by 200 (120%)". Then 300 more, and the same warning reads 500 (150%)
    | — one warning, kept up to date, rather than two.
    */
    $electricity = ceiling(1000);

    Livewire::test(QuickAdd::class)
        ->set('expense_category_id', $electricity->id)
        ->set('amount', '1200')
        ->set('spent_at', today()->toDateString())
        ->call('add')
        ->assertHasNoErrors();

    expect(Expense::count())->toBe(1);

    Livewire::test(Warnings::class)
        ->assertSee(overspendSentence($electricity, 1000, 1200))
        ->assertSee(__('limits.not_blocking'));

    Expense::factory()->for_($electricity)->of(300)->on(today())->create();

    Livewire::test(Warnings::class)
        ->assertSee(overspendSentence($electricity, 1000, 1500))
        ->assertDontSee(overspendSentence($electricity, 1000, 1200));
});

test('the limit is never a validation error, in the drawer or in the quick row', function () {
    $electricity = ceiling(1000);

    Livewire::test(Form::class)
        ->call('create')
        ->call('pickCategory', $electricity->id)
        ->set('amount', '9000')
        ->set('spent_at', today()->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test(QuickAdd::class)
        ->set('expense_category_id', $electricity->id)
        ->set('amount', '9000')
        ->set('spent_at', today()->toDateString())
        ->call('add')
        ->assertHasNoErrors();

    expect(Expense::count())->toBe(2)
        ->and((float) Expense::sum('amount'))->toBe(18000.0);
});

test('the warning is part of the page, so it is still there after a reload', function () {
    $electricity = ceiling(1000);
    Expense::factory()->for_($electricity)->of(1200)->on(today())->create();

    // Nothing was dispatched and nothing is remembered: this is a fresh
    // request reading the state, which is the difference between a banner
    // and a toast.
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(overspendSentence($electricity, 1000, 1200), false);
});

test('the early warning arrives before the limit does', function () {
    $electricity = ceiling(1000);
    Expense::factory()->for_($electricity)->of(850)->on(today())->create();

    Livewire::test(Warnings::class)
        ->assertSee(__('limits.warnings.near_max', [
            'name' => $electricity->name,
            'spent' => money(850),
            'max' => money(1000),
            'percent' => Format::number(85),
        ]))
        // The reassurance belongs to the red banner: nothing has been
        // passed here, so there is nothing to reassure anybody about.
        ->assertDontSee(__('limits.not_blocking'));
});

test('an unmet minimum waits until the period is nearly over', function () {
    $travel = ExpenseCategory::factory()
        ->named('السفر', 'Travel')
        ->withLimits(5000, null, LimitPeriod::Monthly)
        ->create();

    $this->travelTo('2026-10-02');
    Expense::factory()->for_($travel)->of(1000)->on('2026-10-01')->create();

    $sentence = __('limits.warnings.under_min', [
        'name' => $travel->name,
        'spent' => money(1000),
        'min' => money(5000),
    ]);

    // On the second of the month every minimum is unmet; saying so then is
    // noise rather than information.
    Livewire::test(Warnings::class)->assertDontSee($sentence);

    $this->travelTo('2026-10-29');

    Livewire::test(Warnings::class)->assertSee($sentence);
});

test('the screens that are worked in carry the red banner alone', function () {
    $electricity = ceiling(1000);
    Expense::factory()->for_($electricity)->of(1200)->on(today())->create();

    $marketing = ceiling(2000, 'التسويق', 'Marketing');
    Expense::factory()->for_($marketing)->of(1800)->on(today())->create();

    $nearly = __('limits.warnings.near_max', [
        'name' => $marketing->name,
        'spent' => money(1800),
        'max' => money(2000),
        'percent' => Format::number(90),
    ]);

    // The dashboard reads the three states together.
    Livewire::test(Warnings::class)
        ->assertSee(overspendSentence($electricity, 1000, 1200))
        ->assertSee($nearly);

    // Above a table there is room for the one that cannot wait.
    Livewire::test(Warnings::class, ['exceededOnly' => true])
        ->assertSee(overspendSentence($electricity, 1000, 1200))
        ->assertDontSee($nearly);
});

test('the bell carries the number of categories over their limit', function () {
    Livewire::test(Bell::class)->assertSee(__('limits.bell.clear'));

    $electricity = ceiling(1000);
    $rent = ceiling(2000, 'الإيجار', 'Rent');

    Expense::factory()->for_($electricity)->of(1200)->on(today())->create();
    Expense::factory()->for_($rent)->of(2500)->on(today())->create();

    Livewire::test(Bell::class)
        ->assertSee(trans_choice('limits.bell.exceeded', 2, [
            'count' => Format::number(2),
            'total' => money(700),
        ]))
        ->assertSee(Format::number(2));
});

test('the limits page lists every category over its limit with the total overspend', function () {
    $electricity = ceiling(1000);
    $rent = ceiling(2000, 'الإيجار', 'Rent');

    Expense::factory()->for_($electricity)->of(1200)->on(today())->create();
    Expense::factory()->for_($rent)->of(2500)->on(today())->create();

    $this->actingAs(User::factory()->create())
        ->get(route('limits.index'))
        ->assertOk()
        ->assertSee(__('limits.title'));

    Livewire::test(Overview::class)
        ->assertSee(__('limits.sections.exceeded'))
        // Both of them, the overspend of each, and the sum of the two.
        ->assertSee('الكهرباء')
        ->assertSee('الإيجار')
        ->assertSee(money(200))
        ->assertSee(money(500))
        ->assertSee(trans_choice('limits.banner.exceeded', 2, [
            'count' => Format::number(2),
            'total' => money(700),
        ]))
        // And the states nothing is in say so rather than going missing.
        ->assertSee(__('limits.sections.near_max_empty'))
        ->assertSee(__('limits.sections.under_min_empty'));
});

test('a category over its limit is marked where the expenses are listed', function () {
    $electricity = ceiling(1000);
    Expense::factory()->for_($electricity)->of(1200)->on(today())->create();

    Livewire::test(Table::class)->assertSee(LimitStatus::Exceeded->label());

    // A category inside its limit is not marked at all: the badge is a
    // warning, not a column.
    $rent = ceiling(5000, 'الإيجار', 'Rent');
    Expense::factory()->for_($rent)->of(100)->on(today())->create();

    Livewire::test(Table::class)
        ->set('category', (string) $rent->id)
        ->assertDontSee(LimitStatus::Exceeded->label());
});

test('a parent is warned when its branch goes over, whoever the expense was filed under', function () {
    $advances = ExpenseCategory::factory()
        ->named('السلف', 'Advances')
        ->withLimits(null, 1000)
        ->create();

    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();

    Expense::factory()->for_($ahmed)->of(1200)->on(today())->create();

    Livewire::test(Warnings::class)->assertSee(overspendSentence($advances, 1000, 1200));
});

test('the warnings cost the same number of queries however many limits there are', function () {
    /*
    | The same guard the tree and the table carry. This warning is on every
    | screen, so whatever it costs is paid on every screen: the whole
    | reading is fetched in bulk, grouped by limit period, and these two
    | counts have to match.
    */
    $measure = function (): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Warnings::class);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $electricity = ceiling(1000);
    Expense::factory()->for_($electricity)->of(1200)->on(today())->create();

    $small = $measure();

    for ($i = 0; $i < 40; $i++) {
        $category = ExpenseCategory::factory()->withLimits(100, 500)->create(['sort_order' => $i]);

        Expense::factory()->for_($category)->of(600 + $i)->on(today())->create();
    }

    expect(ExpenseCategory::count())->toBe(41)
        ->and($measure())->toBe($small);
});
