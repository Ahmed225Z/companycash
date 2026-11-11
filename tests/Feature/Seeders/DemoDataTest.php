<?php

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use Database\Seeders\DemoExpenseSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

test('the tree is wide enough and no deeper than three levels', function () {
    $this->seed(ExpenseCategorySeeder::class);

    expect(ExpenseCategory::query()->roots()->count())->toBeGreaterThanOrEqual(12)
        ->and(ExpenseCategory::query()->where('depth', '>', 0)->count())->toBeGreaterThanOrEqual(20)
        ->and(ExpenseCategory::query()->max('depth'))->toBe(ExpenseCategory::MAX_DEPTH);
});

test('advances are broken down per person', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $advances = ExpenseCategory::query()->where('slug', 'advances')->firstOrFail();

    expect($advances->type)->toBe(ExpenseType::Advance)
        ->and($advances->children->pluck('name_ar')->all())
        ->toBe(['أحمد أشرف', 'حسام', 'منة', 'كريم', 'شريف']);
});

test('the Claude subscription sits three levels down', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $claude = ExpenseCategory::query()->where('name_en', 'Claude')->firstOrFail();

    expect($claude->depth)->toBe(2)
        ->and($claude->parent->name_en)->toBe('AI tools')
        ->and($claude->parent->parent->name_en)->toBe('Subscriptions')
        ->and($claude->type)->toBe(ExpenseType::Subscription);
});

test('every category has its own slug and its tree columns filled in', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $categories = ExpenseCategory::all();

    expect($categories->pluck('slug')->duplicates())->toBeEmpty();

    foreach ($categories as $category) {
        $expectedPath = $category->parent === null ? '' : $category->parent->branch_path;

        expect($category->path)->toBe($expectedPath)
            ->and($category->depth)->toBe($category->parent === null ? 0 : $category->parent->depth + 1);
    }
});

test('the demo history covers eighteen months and never the future', function () {
    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(DemoExpenseSeeder::class);

    $months = Expense::query()
        ->selectRaw('COUNT(DISTINCT substr(spent_at, 1, 7)) as months')
        ->value('months');

    expect(Expense::query()->count())->toBeGreaterThanOrEqual(400)
        ->and((int) $months)->toBe(DemoExpenseSeeder::MONTHS)
        ->and(Expense::query()->where('spent_at', '>', today())->count())->toBe(0);
});

test('spending is filed on leaves, so parents only ever show rollups', function () {
    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(DemoExpenseSeeder::class);

    $parentIds = ExpenseCategory::query()->whereNotNull('parent_id')->pluck('parent_id')->unique();

    expect(Expense::query()->whereIn('expense_category_id', $parentIds)->count())->toBe(0);
});

test('the seeded month shows every limit state at once', function () {
    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(DemoExpenseSeeder::class);

    $start = today()->startOfMonth();
    $end = today()->endOfMonth();

    $states = collect(DemoExpenseSeeder::CALIBRATION)
        ->map(function (string $expected, string $slug) use ($start, $end) {
            $category = ExpenseCategory::query()->where('slug', $slug)->firstOrFail();

            $spent = (float) Expense::query()
                ->forCategoryTree($category)
                ->between($start, $end)
                ->sum('amount');

            $max = $category->max_limit === null ? null : (float) $category->max_limit;
            $min = $category->min_limit === null ? null : (float) $category->min_limit;

            return match (true) {
                $max !== null && $spent > $max => 'exceeded',
                $max !== null && $spent >= $max * 0.8 => 'near',
                $min !== null && $spent < $min => 'under_min',
                default => 'normal',
            };
        });

    expect($states->filter(fn (string $state) => $state === 'exceeded'))->toHaveCount(3)
        ->and($states->filter(fn (string $state) => $state === 'near'))->toHaveCount(2)
        ->and($states->filter(fn (string $state) => $state === 'under_min'))->toHaveCount(1);

    // Each category landed in the state the seeder set out to produce.
    expect($states->all())->toBe(DemoExpenseSeeder::CALIBRATION);
});

test('the demo data gives the dashboard something to show', function () {
    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(DemoExpenseSeeder::class);

    $thisMonth = (float) Expense::query()->thisMonth()->sum('amount');

    expect($thisMonth)->toBeGreaterThan(0)
        ->and((float) setting('global_monthly_max'))->toBeGreaterThan($thisMonth)
        ->and(Expense::query()->whereNotNull('beneficiary')->distinct()->count('beneficiary'))
        ->toBeGreaterThanOrEqual(5);
});

test('running the seeder again fills in the months that are missing and touches nothing else', function () {
    /*
     * The history is written relative to "today", so a database seeded in
     * October is a database that stops in October. Catching it up is the
     * same command again — and the months it already has have to come out
     * of it exactly as they went in, rather than twice.
     */
    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(DemoExpenseSeeder::class);

    $byMonth = fn (): array => Expense::query()
        ->selectRaw('substr(spent_at, 1, 7) as month, COUNT(*) as rows, SUM(amount) as total')
        ->groupByRaw('substr(spent_at, 1, 7)')
        ->get()
        ->mapWithKeys(fn ($row) => [$row->month => $row->rows.'/'.$row->total])
        ->all();

    $before = $byMonth();

    // A database that was last seeded before this month began.
    Expense::query()->thisMonth()->forceDelete();

    expect($byMonth())->toHaveCount(DemoExpenseSeeder::MONTHS - 1);

    $this->seed(DemoExpenseSeeder::class);

    $after = $byMonth();
    $thisMonth = today()->format('Y-m');

    expect($after)->toHaveCount(DemoExpenseSeeder::MONTHS)
        ->and(Arr::except($after, $thisMonth))->toBe(Arr::except($before, $thisMonth))
        ->and(Expense::query()->thisMonth()->count())->toBeGreaterThan(0);
});

test('a month that is still running carries only the days that have passed', function () {
    /*
     * Ten days of spending has to look like ten days. A month seeded on
     * its tenth day with a whole month of payments reads as a company
     * spending three times what it spends — and the pace, the projection
     * and the comparison with last month all read it.
     */
    $this->travelTo(Carbon::parse('2026-11-10'));

    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(DemoExpenseSeeder::class);

    $month = fn (string $from, string $to): float => (float) Expense::query()
        ->between($from, $to)
        ->sum('amount');

    $october = $month('2026-10-01', '2026-10-31');
    $november = $month('2026-11-01', '2026-11-30');

    // A third of the month, plus the bills that are paid whole on the fifth.
    expect($november)->toBeGreaterThan(0)
        ->and($november)->toBeLessThan($october * 0.75)
        ->and(Expense::query()->where('spent_at', '>', today())->count())->toBe(0);
});
