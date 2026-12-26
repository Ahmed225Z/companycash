<?php

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Dashboard\Compare;
use App\Livewire\Dashboard\Cumulative;
use App\Livewire\Dashboard\Figures;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| P11.3 — the indicators of §8 the engine worked out and no screen showed.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-20 10:00:00');
    app()->setLocale('ar');
    $this->actingAs(User::factory()->manager()->create());

    $this->rent = ExpenseCategory::factory()->create();
    $this->power = ExpenseCategory::factory()->create();
    $this->ads = ExpenseCategory::factory()->create();

    foreach ([[$this->rent, '2026-12-19', 4000], [$this->power, '2026-12-05', 1000], [$this->ads, '2026-11-10', 3000], [$this->ads, '2026-11-28', 500], [$this->power, '2026-12-10', 1000]] as [$category, $day, $amount]) {
        Expense::factory()->for_($category)->on($day)->of($amount)->create();
    }
});

afterEach(fn () => Carbon::setTestNow());

test('the averages, yesterday, what is left of the month and of the ceiling', function () {
    Settings::set('global_monthly_max', 10_000);

    $figures = collect(Livewire::test(Figures::class)->viewData('figures'))->pluck('value', 'key');

    expect($figures['yesterday'])->toBe(money(4000))
        ->and($figures['all_time'])->toBe(money(9500))
        // Six thousand over twenty days, and over three payments.
        ->and($figures['daily_average'])->toBe(money(300))
        ->and($figures['average_transaction'])->toBe(money(2000))
        ->and($figures['days_remaining'])->toBe('11')
        ->and($figures['allowance'])->toBe(money(4000));
});

test('the smallest categories come first in their own list', function () {
    $smallest = Livewire::test(Figures::class)->viewData('smallest');

    expect(array_column($smallest, 'label'))->toBe([$this->power->name, $this->rent->name]);
});

test('the month builds up to today and is read against the same day of the month before', function () {
    $chart = Livewire::test(Cumulative::class);
    [$current, $previous] = $chart->viewData('series');

    expect($chart->viewData('reached'))->toBe(money(6000))
        // The five hundred of the twenty-eighth had not left yet.
        ->and($chart->viewData('against'))->toBe(money(3000))
        ->and($current['data'][19])->toBe(6000.0)
        ->and($current['data'][20])->toBeNull()
        ->and($previous['data'][29])->toBe(3500.0);
});

test('the comparison opens on the two biggest, takes a third, and never drops under two', function () {
    $names = fn ($chart) => collect($chart->viewData('series'))->pluck('name')->sort()->values()->all();
    $sorted = fn (ExpenseCategory ...$categories) => collect($categories)->pluck('name')->sort()->values()->all();

    $chart = Livewire::test(Compare::class);
    expect($names($chart))->toBe($sorted($this->rent, $this->ads));

    $chart->call('toggle', $this->power->getKey());
    expect($names($chart))->toBe($sorted($this->rent, $this->ads, $this->power));

    $chart->call('toggle', $this->power->getKey())->call('toggle', $this->rent->getKey());
    expect($names($chart))->toBe($sorted($this->rent, $this->ads));

    // Nor does an id that is not on the list.
    $chart->call('toggle', 99999);
    expect($names($chart))->toBe($sorted($this->rent, $this->ads));
});
