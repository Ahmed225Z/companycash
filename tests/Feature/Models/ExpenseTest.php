<?php

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Treasury\Models\Account;
use App\Models\User;
use App\Support\AnalyticsCache;
use Illuminate\Support\Carbon;

test('an expense knows its category and who touched it', function () {
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
    $author = User::factory()->create();
    $editor = User::factory()->create();

    $expense = Expense::factory()->for_($category)->create([
        'created_by' => $author->id,
        'updated_by' => $editor->id,
    ]);

    expect($expense->category->is($category))->toBeTrue()
        ->and($expense->creator->is($author))->toBeTrue()
        ->and($expense->updater->is($editor))->toBeTrue();
});

test('values come back in the type they were saved as', function () {
    $bank = Account::query()->where('slug', 'bank')->firstOrFail();

    $expense = Expense::factory()->create([
        'amount' => 1250.5,
        'spent_at' => '2026-10-05',
        'account_id' => $bank->getKey(),
    ]);

    $expense->refresh();

    expect($expense->amount)->toBe('1250.50')
        ->and($expense->spent_at)->toBeInstanceOf(Carbon::class)
        ->and($expense->spent_at->toDateString())->toBe('2026-10-05')
        // A relation now, where it used to be an enum on the row (P12.5).
        ->and($expense->account->is($bank))->toBeTrue();
});

test('a period covers both of its end days', function () {
    Expense::factory()->on('2026-09-30')->of(100)->create();
    Expense::factory()->on('2026-10-01')->of(200)->create();
    Expense::factory()->on('2026-10-31')->of(300)->create();
    Expense::factory()->on('2026-11-01')->of(400)->create();

    expect((float) Expense::query()->between('2026-10-01', '2026-10-31')->sum('amount'))->toBe(500.00);
});

test('a period accepts dates as well as strings', function () {
    Expense::factory()->on('2026-10-10')->of(750)->create();

    $total = Expense::query()
        ->between(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'))
        ->sum('amount');

    expect((float) $total)->toBe(750.00);
});

test('spending can be read for one category or for its whole branch', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();
    $hossam = ExpenseCategory::factory()->named('حسام', 'Hossam')->childOf($advances)->create();

    Expense::factory()->for_($advances)->of(1000)->create();
    Expense::factory()->for_($ahmed)->of(2500)->create();
    Expense::factory()->for_($hossam)->of(700)->create();

    expect((float) Expense::query()->forCategory($advances)->sum('amount'))->toBe(1000.00)
        ->and((float) Expense::query()->forCategoryTree($advances)->sum('amount'))->toBe(4200.00)
        ->and((float) Expense::query()->forCategoryTree($ahmed)->sum('amount'))->toBe(2500.00);
});

test('today and this month read off the spending date', function () {
    Carbon::setTestNow('2026-10-18 09:00:00');

    Expense::factory()->on(today())->of(300)->create();
    Expense::factory()->on('2026-10-02')->of(1200)->create();
    Expense::factory()->on('2026-09-28')->of(900)->create();

    expect((float) Expense::query()->today()->sum('amount'))->toBe(300.00)
        ->and((float) Expense::query()->thisMonth()->sum('amount'))->toBe(1500.00);

    Carbon::setTestNow();
});

test('advances can be totalled per person', function () {
    Expense::factory()->paidTo('أحمد أشرف')->of(2500)->create();
    Expense::factory()->paidTo('أحمد أشرف')->of(1000)->create();
    Expense::factory()->paidTo('حسام')->of(700)->create();

    expect((float) Expense::query()->forBeneficiary('أحمد أشرف')->sum('amount'))->toBe(3500.00);
});

test('a deleted expense leaves the totals', function () {
    $expense = Expense::factory()->of(500)->create();
    Expense::factory()->of(200)->create();

    $expense->delete();

    expect((float) Expense::query()->sum('amount'))->toBe(200.00)
        ->and((float) Expense::withTrashed()->sum('amount'))->toBe(700.00);
});

test('saving an expense retires the cached statistics', function () {
    $before = AnalyticsCache::version();

    $expense = Expense::factory()->create();
    expect(AnalyticsCache::version())->toBeGreaterThan($before);

    $afterCreate = AnalyticsCache::version();
    $expense->update(['amount' => 99]);
    expect(AnalyticsCache::version())->toBeGreaterThan($afterCreate);

    $afterUpdate = AnalyticsCache::version();
    $expense->delete();
    expect(AnalyticsCache::version())->toBeGreaterThan($afterUpdate);
});

test('changing a category retires the cached statistics too', function () {
    $before = AnalyticsCache::version();

    ExpenseCategory::factory()->create();

    expect(AnalyticsCache::version())->toBeGreaterThan($before);
});

test('a cache key carries the current generation and the language it was read in', function () {
    $key = AnalyticsCache::key('monthly-total');

    expect($key)->toBe('analytics.v'.AnalyticsCache::version().'.'.app()->getLocale().'.monthly-total');

    AnalyticsCache::bump();

    expect(AnalyticsCache::key('monthly-total'))->not->toBe($key);

    // A cached figure carries its own label — a month name, a category
    // name — so the language is part of what the key identifies (D-042).
    app()->setLocale('ar');

    $arabic = AnalyticsCache::key('monthly-total');

    app()->setLocale('en');

    expect(AnalyticsCache::key('monthly-total'))->not->toBe($arabic);
});

test('the spending date is stored as a plain date on every driver', function () {
    $expense = Expense::factory()->on(Carbon::parse('2026-10-31 23:45:00'))->create();

    $raw = DB::table('expenses')->where('id', $expense->id)->value('spent_at');

    expect($raw)->toBe('2026-10-31')
        ->and($expense->fresh()->spent_at->toDateString())->toBe('2026-10-31');
});
