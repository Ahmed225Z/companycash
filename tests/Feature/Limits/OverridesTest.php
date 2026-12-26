<?php

use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Limits\Overrides;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P11.3 — the screen the exceptional limits were waiting for.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    app()->setLocale('ar');
    $this->actingAs(User::factory()->manager()->create());
    $this->power = ExpenseCategory::factory()->withLimits(null, 5_000)->create();
});

afterEach(fn () => Carbon::setTestNow());

test('an exceptional limit takes the category off the list and leaves a line on the trail', function () {
    Expense::factory()->for_($this->power)->on('2026-12-05')->of(7_000)->create();
    $over = fn () => app(AnalyticsService::class)->categories()->limitStates()['exceeded']->count();

    expect($over())->toBe(1);

    Livewire::test(Overrides::class)
        ->call('create')
        ->set('expense_category_id', (string) $this->power->getKey())
        ->set('max_limit', '9000')
        ->set('reason', 'الصيف')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee(__('limits.override.active_now'));

    app()->forgetScopedInstances();

    expect($over())->toBe(0)
        ->and((string) CategoryLimitOverride::query()->sole()->max_limit)->toBe('9000.00')
        ->and(DB::table('activity_logs')->where('subject_type', 'category_limit_override')->where('action', 'created')->count())->toBe(1);
});

test('two exceptional limits do not share a day, and one with no figure is refused', function () {
    $standing = CategoryLimitOverride::factory()->for_($this->power)
        ->covering('2026-12-01', '2026-12-31')->withLimits(null, 9_000)->create();

    Livewire::test(Overrides::class)
        ->call('create')
        ->set('expense_category_id', (string) $this->power->getKey())
        ->call('save')
        ->assertHasErrors('max_limit')
        ->set('max_limit', '8000')
        ->call('save')
        ->assertHasErrors('period_start')
        // The one being corrected does not clash with itself.
        ->call('edit', $standing->getKey())
        ->set('max_limit', '8000')
        ->call('save')
        ->assertHasNoErrors()
        ->call('remove', $standing->getKey());

    expect(CategoryLimitOverride::query()->count())->toBe(0);
});

test('the office manager reads them and cannot write one', function () {
    $standing = CategoryLimitOverride::factory()->for_($this->power)->withLimits(null, 9_000)->create();
    $this->actingAs(User::factory()->officeManager()->create());

    Livewire::test(Overrides::class)
        ->assertSee($this->power->name)
        ->assertDontSee(__('limits.override.create'))
        ->call('remove', $standing->getKey())
        ->assertForbidden();

    expect(CategoryLimitOverride::query()->count())->toBe(1);
});
