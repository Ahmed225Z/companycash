<?php

use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\LimitChecker;
use App\Livewire\Categories\Form;
use App\Livewire\Limits\Overview;
use App\Livewire\Limits\Warnings;
use App\Models\User;
use App\Support\Format;
use App\Support\Money;
use Livewire\Livewire;

/*
| P7.3 — the overrun at a glance, and then in full.
|
| The banners themselves were built in P6.6 and are tested there; this file
| is about the dashboard's second row and the page behind it, which is what
| P7.3 asks for: a red banner that appears only when a limit has actually
| been passed, an amber one for the categories closing on theirs, and a
| details page listing the ones named with the figures each is measured by.
|
| Three things are worth a test of their own here.
|
| The task's own test is a limit edit rather than an expense: lowering a
| ceiling under what a category has already spent puts it over the line
| without a single expense changing, and raising the ceiling again clears
| it — both without a reload, which is the "immediately" in the acceptance
| criterion.
|
| The second is the acceptance criterion itself, "the figures match
| LimitChecker": the banner's total is compared with the overspend summed
| from the checker's own reports, so a screen that adds up its own figures
| cannot agree with it by accident.
|
| The third is where "view details" lands. A banner says how many
| categories and by how much; the question it leaves is which ones, so the
| link carries its state and the page answers that one (D-040).
*/

beforeEach(function () {
    app()->setLocale('ar');
});

/**
 * A category with a ceiling and part of it spent — the shape every test
 * here starts from, since a limit with nothing against it is never a
 * warning.
 */
function budgeted(float $max, float $spent, string $ar = 'الكهرباء', string $en = 'Electricity'): ExpenseCategory
{
    $category = ExpenseCategory::factory()->named($ar, $en)->withLimits(null, $max)->create();

    Expense::factory()->for_($category)->of($spent)->on(today())->create();

    return $category;
}

/**
 * What the screen says about one category, built from the domain's own
 * report of it.
 *
 * The figures come from LimitChecker and the wording from the language
 * files, so these helpers assert the one thing the test is about: that
 * what is on the screen is what the checker said.
 */
function limitSentence(ExpenseCategory $category, string $state): string
{
    $report = app(LimitChecker::class)->check($category->fresh());

    return __('limits.warnings.'.$state, [
        'name' => $category->name,
        'spent' => money($report->spent),
        'max' => $report->max === null ? __('limits.no_limit') : money($report->max),
        'min' => $report->min === null ? __('limits.no_limit') : money($report->min),
        'over' => money($report->overAmount),
        'percent' => Format::number($report->percentUsed),
    ]);
}

test('a dashboard with nothing over a limit carries no banner, and no gap where one would be', function () {
    budgeted(max: 10000, spent: 1000);

    Livewire::test(Warnings::class)
        ->assertDontSee(__('limits.not_blocking'))
        ->assertDontSee(__('limits.actions.details'))
        // The component still renders a root element — it has to — so the
        // row it sits in is collapsed off this class rather than left
        // standing empty between the cards and the detail.
        ->assertSeeHtml('class="space-y-3 hidden"');
});

test('lowering a limit under what is already spent raises the banner at once, and raising it clears it', function () {
    /*
    | The task's test, written out. Nothing is spent in here at all: the
    | 4,000 was recorded under a ceiling of 10,000 and stayed where it was.
    | What moved is the ceiling.
    */
    $electricity = budgeted(max: 10000, spent: 4000);

    // On the screen before the edit, and still on it afterwards: the same
    // component instance, updated by the event rather than by a reload.
    $warnings = Livewire::test(Warnings::class)
        ->assertDontSee(__('limits.actions.details'));

    $lower = fn (string $max) => Livewire::test(Form::class)
        ->call('edit', $electricity->id)
        ->set('max_limit', $max)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('categories-changed');

    $lower('3000');

    $warnings->dispatch('categories-changed')
        ->assertSee(limitSentence($electricity, 'exceeded'))
        // 4,000 against 3,000: over by 1,000, and a third of the way past.
        ->assertSee(money(1000))
        ->assertSee(Format::number(133.33));

    $lower('9000');

    $warnings->dispatch('categories-changed')
        ->assertDontSee(__('limits.actions.details'))
        ->assertSeeHtml('class="space-y-3 hidden"');
});

test('the banner totals what LimitChecker reports, and nothing it worked out itself', function () {
    budgeted(max: 1000, spent: 1750);
    budgeted(max: 2000, spent: 2500, ar: 'الإيجار', en: 'Rent');

    $exceeded = app(LimitChecker::class)->checkAll()
        ->filter(fn (LimitReport $report) => $report->status === LimitStatus::Exceeded);

    $overspend = Money::sum($exceeded->map(fn (LimitReport $report) => $report->overAmount));

    // 750 and 500: the figures the checker reports, read here before the
    // screen is asked for them.
    expect($exceeded)->toHaveCount(2)
        ->and((float) $overspend)->toBe(1250.0);

    Livewire::test(Warnings::class)->assertSee(trans_choice('limits.banner.exceeded', $exceeded->count(), [
        'count' => Format::number($exceeded->count()),
        'total' => money($overspend),
    ]));
});

test('the dashboard carries the red banner and the amber one, each leading to its own list', function () {
    $electricity = budgeted(max: 1000, spent: 1200);
    $marketing = budgeted(max: 2000, spent: 1800, ar: 'التسويق', en: 'Marketing');

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(limitSentence($electricity, 'exceeded'), false)
        ->assertSee(limitSentence($marketing, 'near_max'), false)
        ->assertSee(route('limits.index', ['state' => 'exceeded']), false)
        ->assertSee(route('limits.index', ['state' => 'near_max']), false);
});

test('view details opens the list the banner was about, with the way back to the others', function () {
    budgeted(max: 1000, spent: 1200);
    budgeted(max: 2000, spent: 1800, ar: 'التسويق', en: 'Marketing');

    Livewire::test(Overview::class, ['state' => 'exceeded'])
        ->assertSee(__('limits.sections.exceeded'))
        ->assertSee('الكهرباء')
        // The columns the task names, and the bar that reads them at a
        // glance: 1,200 of 1,000, over by 200, 120%.
        ->assertSee(__('limits.fields.max'))
        ->assertSee(__('limits.fields.spent'))
        ->assertSee(__('limits.fields.over_amount'))
        ->assertSee(__('limits.fields.percent_used'))
        ->assertSee(__('limits.fields.period'))
        ->assertSee(money(200))
        ->assertSee(Format::percent(120, 0))
        // One state, so nothing about the other two — not their rows, and
        // not their headings either.
        ->assertDontSee(__('limits.sections.near_max'))
        ->assertDontSee('التسويق')
        ->assertSee(__('limits.actions.all_states'));

    // Reached from the sidebar it is the whole page again, and then there
    // is nowhere to go back to.
    Livewire::test(Overview::class)
        ->assertSee(__('limits.sections.exceeded'))
        ->assertSee(__('limits.sections.near_max'))
        ->assertSee('التسويق')
        ->assertDontSee(__('limits.actions.all_states'));
});

test('a state nobody wrote a section for is not a state', function () {
    // The same rule as every other value that arrives from the query
    // string (D-021): read against the closed list, and a miss falls back
    // to the whole page rather than to an empty one.
    budgeted(max: 1000, spent: 1200);

    Livewire::test(Overview::class, ['state' => 'everything'])
        ->assertSee(__('limits.sections.exceeded'))
        ->assertSee(__('limits.sections.near_max'))
        ->assertSee(__('limits.sections.under_min'));
});
