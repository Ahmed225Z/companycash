<?php

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use Database\Seeders\DemoExpenseSeeder;
use Database\Seeders\ExpenseCategorySeeder;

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
