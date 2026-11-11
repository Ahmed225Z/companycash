<?php

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Dashboard\Period;
use App\Livewire\Dashboard\Snapshot;
use App\Models\User;
use App\Support\Format;
use Livewire\Livewire;

/*
| P7.1 — the one period the whole dashboard is read over.
|
| The task's own test is a link: copy the dashboard's address with a period
| chosen, open it in another tab, and see the same thing. That is the first
| group of tests here, and it is the reason the filter owns the query
| string by itself — a widget that wrote the period too would be a second
| component arguing about what the address bar says.
|
| The acceptance criterion is the other half: changing the period updates
| every widget without the page reloading. The filter announces, the
| widgets listen, and the test for that dispatches the announcement at a
| widget and reads its figures afterwards.
|
| And because a URL is something anybody can type into, the third group is
| about refusing to trust it: a preset that is not on offer, a date nobody
| can parse, a custom period with nothing in it.
*/

beforeEach(function () {
    app()->setLocale('ar');
});

/**
 * One expense today and one last month, far enough apart that every
 * period in these tests sees a different total.
 */
function dashboardSpending(): void
{
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    Expense::factory()->for_($category)->of(500)->on(today())->create();

    Expense::factory()->for_($category)->of(1200)
        ->on(today()->subMonthNoOverflow()->startOfMonth())
        ->create();
}

test('the dashboard opens on this month', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(Period::class)
        ->assertSet('preset', DatePreset::ThisMonth->value)
        ->assertSet('from', '')
        ->assertSet('to', '');
});

test('a link carrying a period opens on that period', function () {
    dashboardSpending();

    $user = User::factory()->create();

    // The filter lights the chip the link asked for…
    Livewire::actingAs($user)
        ->withQueryParams(['period' => DatePreset::LastMonth->value])
        ->test(Period::class)
        ->assertSet('preset', DatePreset::LastMonth->value);

    // …and the widget beside it is already reading that period, rather
    // than showing this month's figure for a frame first.
    Livewire::actingAs($user)
        ->withQueryParams(['period' => DatePreset::LastMonth->value])
        ->test(Snapshot::class)
        ->assertSee(Format::moneyCompact('1200.00'));
});

test('a custom range in the link is the period the widget reads', function () {
    dashboardSpending();

    $day = today()->subMonthNoOverflow()->startOfMonth()->toDateString();

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => 'custom', 'from' => $day, 'to' => $day])
        ->test(Snapshot::class)
        ->assertSee(Format::moneyCompact('1200.00'));
});

test('changing the period announces it instead of reloading', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(Period::class)
        ->call('choose', DatePreset::Today->value)
        ->assertSet('preset', DatePreset::Today->value)
        ->assertDispatched(Period::EVENT);
});

test('a widget follows the announcement', function () {
    dashboardSpending();

    Livewire::actingAs(User::factory()->create())
        ->test(Snapshot::class)
        // This month: today's 500 and nothing else.
        ->assertSee(Format::moneyCompact('500.00'))
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertSee(Format::moneyCompact('1200.00'));
});

test('typing a date makes the period a custom one', function () {
    $from = today()->subDays(3)->toDateString();

    Livewire::actingAs(User::factory()->create())
        ->test(Period::class)
        ->set('from', $from)
        ->assertSet('preset', DatePreset::Custom->value)
        ->assertSet('from', $from)
        ->assertDispatched(Period::EVENT);
});

test('leaving a custom range behind is not possible', function () {
    $day = today()->toDateString();

    Livewire::actingAs(User::factory()->create())
        ->test(Period::class)
        ->set('from', $day)
        ->set('to', $day)
        ->call('choose', DatePreset::ThisYear->value)
        ->assertSet('preset', DatePreset::ThisYear->value)
        ->assertSet('from', '')
        ->assertSet('to', '');
});

test('the filter offers exactly the eight periods the specification names', function () {
    expect(array_map(fn (DatePreset $preset) => $preset->value, DatePreset::filters()))
        ->toBe([
            'today',
            'yesterday',
            'this_week',
            'this_month',
            'last_month',
            'last_6_months',
            'this_year',
            'custom',
        ]);
});

/*
| What a URL is allowed to ask for.
*/

test('a preset that is not on offer falls back to this month', function (string $period) {
    $range = DateRange::fromQuery($period);

    expect($range->preset)->toBe(DatePreset::ThisMonth);

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => $period])
        ->test(Period::class)
        ->assertSet('preset', DatePreset::ThisMonth->value);
})->with([
    // A real preset, but not one this screen offers: reading everything
    // ever recorded is not something a URL gets to ask for here.
    'all_time',
    'last_12_months',
    'nonsense',
    '',
]);

test('a date nobody can read is treated as a date nobody gave', function () {
    $range = DateRange::fromQuery('custom', 'the fourteenth', '');

    expect($range->preset)->toBe(DatePreset::ThisMonth);
});

test('a custom period with neither end is not a custom period', function () {
    expect(DateRange::fromQuery('custom', '', '')->preset)->toBe(DatePreset::ThisMonth);
});

test('a custom period with one end is open at the other', function () {
    $range = DateRange::fromQuery('custom', '2026-03-01', '');

    expect($range->preset)->toBe(DatePreset::Custom)
        ->and($range->start->toDateString())->toBe('2026-03-01')
        ->and($range->end)->toBeNull()
        ->and($range->isUnbounded())->toBeTrue()
        // Nothing before an open end, so nothing to compare against.
        ->and($range->previous())->toBeNull();
});

test('a range handed over backwards is read the right way round', function () {
    $range = DateRange::fromQuery('custom', '2026-03-31', '2026-03-01');

    expect($range->start->toDateString())->toBe('2026-03-01')
        ->and($range->end->toDateString())->toBe('2026-03-31');
});

/*
| The screen itself.
*/

test('the dashboard carries the filter and the widgets that follow it', function () {
    dashboardSpending();

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(__('dashboard.title'))
        ->assertSee(__('dashboard.range.label'))
        ->assertSee(__('analytics.presets.last_6_months'))
        ->assertSee(__('dashboard.snapshot.title'));
});

test('the dashboard is behind the login', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});
