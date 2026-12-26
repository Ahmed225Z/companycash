<?php

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\ExpenseCalculator;
use App\Domain\Organization\Models\Department;
use App\Domain\Treasury\Models\Account;
use App\Livewire\Dashboard\Subscriptions;
use App\Models\User;
use App\Support\AnalyticsCache;
use App\Support\Format;
use App\Support\Memo;
use App\Support\Settings;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P10.2 — what a screen costs to read, and the two ways that cost grows
| when nobody is watching.
|
| The first is the familiar one: a query per row. The answer is a grouped
| query, and the test for it is that the count does not move when the
| rows do — which is how the earlier phases already guarded their own
| screens, and how the subscriptions card is guarded here now that its
| four queries per subscription are three for the whole card (D-070).
|
| The second only shows up on the store this system actually runs on.
| CACHE_STORE is the database, so a cached figure is itself a query — and
| the display layer was asking for one per figure: every amount and date
| on a page goes through Format, Format asks Settings for the currency
| and the numerals, and Settings asked the cache table. A dashboard was
| spending close to two thousand queries that way, and not one of them
| was visible to a suite running on the array store. So every reading
| below switches the store over to the database first.
|
| The budgets are ceilings rather than exact numbers: a component added
| to a screen is allowed to cost a query. What the phase promises is
| 300ms of queries a page, and what keeps that promise true as the data
| grows is that the shape of the reading does not change.
*/

beforeEach(function () {
    config()->set('cache.default', 'database');
    Cache::clearResolvedInstances();

    $this->seed(ExpenseCategorySeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * Open a screen with nothing cached and report what it cost.
 *
 * @return array{queries: int, ms: float}
 */
function readingOf(string $url): array
{
    flushCaches();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $status = test()->get($url)->status();

    $log = DB::getRawQueryLog();
    DB::disableQueryLog();

    expect($status)->toBe(200);

    return [
        'queries' => count($log),
        'ms' => array_sum(array_column($log, 'time')),
    ];
}

/**
 * Expenses in bulk, straight through the query builder.
 */
function spending(int $count): void
{
    $categories = ExpenseCategory::query()
        ->whereDoesntHave('children')
        ->pluck('default_department_id', 'id')
        ->all();

    $ids = array_keys($categories);
    $shared = Department::shared()?->getKey();

    // The five the schema plants, so the spending spreads over all of
    // them the way the demo's does.
    $accounts = Account::query()->orderBy('id')->pluck('id')->all();

    $day = today()->subMonthsNoOverflow(17)->startOfMonth();
    $rows = [];

    for ($i = 0; $i < $count; $i++) {
        $category = $ids[$i % count($ids)];

        $rows[] = [
            'expense_category_id' => $category,
            // Behind the action, so the action's rule is kept by hand.
            'department_id' => $categories[$category] ?? $shared,
            'amount' => 100 + ($i % 9000),
            'currency' => 'EGP',
            'spent_at' => $day->copy()->addDays($i % 530)->toDateString(),
            'account_id' => $accounts[$i % count($accounts)],
            'beneficiary' => $i % 3 === 0 ? 'Vendor '.($i % 40) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (count($rows) === 500) {
            DB::table('expenses')->insert($rows);
            $rows = [];
        }
    }

    if ($rows !== []) {
        DB::table('expenses')->insert($rows);
    }

    // Inserted behind Eloquent's back, so no observer retired anything.
    AnalyticsCache::bump();
}

it('reads every screen inside its query budget', function () {
    $this->actingAs(User::factory()->create());

    spending(2000);

    $budgets = [
        // 140 until the last indicators of §8 got their cards (P11.3).
        '/dashboard' => 150,
        '/categories' => 40,
        '/expenses' => 40,
        '/limits' => 30,
        '/trash' => 30,
        '/reports' => 40,
        '/data' => 30,
        '/settings' => 30,
    ];

    foreach ($budgets as $url => $ceiling) {
        $reading = readingOf($url);

        expect($reading['queries'])
            ->toBeLessThanOrEqual($ceiling, $url.' cost '.$reading['queries'].' queries')
            ->and($reading['ms'])
            ->toBeLessThan(300.0, $url.' spent '.round($reading['ms']).'ms in queries');
    }
});

it('reads the dashboard inside its budget at ten thousand expenses', function () {
    $this->actingAs(User::factory()->create());

    spending(10000);

    expect(Expense::count())->toBe(10000);

    // Cold: every figure on the page worked out from the 10,000 rows.
    $cold = readingOf('/dashboard');

    // Warm: the figures are in the cache store, and reading them back is
    // itself queries — the reading that was 1,870 of them before this
    // phase, and a fraction of the cold one after it (D-070).
    Memo::flush();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get('/dashboard')->assertOk();

    $warm = DB::getRawQueryLog();
    DB::disableQueryLog();

    expect($cold['queries'])->toBeLessThanOrEqual(150)
        ->and($cold['ms'])->toBeLessThan(300.0, 'cold: '.round($cold['ms']).'ms in queries')
        ->and(count($warm))->toBeLessThan($cold['queries'])
        ->and(array_sum(array_column($warm, 'time')))->toBeLessThan(300.0);
});

it('costs the same number of queries however much has been spent', function () {
    /*
     * The N+1 test for a whole screen at once. Nothing on a page may ask
     * per row, so the reading at a hundred expenses and the reading at
     * five thousand are the same reading: the figures change, the number
     * of questions does not.
     */
    $this->actingAs(User::factory()->create());

    spending(100);
    $small = readingOf('/dashboard');

    spending(4900);
    $large = readingOf('/dashboard');

    expect(Expense::count())->toBe(5000)
        ->and($large['queries'])->toBe($small['queries']);
});

it('costs the same number of queries however many subscriptions there are', function () {
    /*
     * The card this phase rewrote. It used to ask four questions per
     * subscription — has it children, what did it spend, how many
     * payments were there, when was the last one — and asks three for
     * the whole card now.
     */
    $measure = function (): int {
        flushCaches();

        DB::flushQueryLog();
        DB::enableQueryLog();

        Livewire::test(Subscriptions::class);

        $queries = count(DB::getRawQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $first = ExpenseCategory::factory()->create(['type' => ExpenseType::Subscription]);
    Expense::factory()->for_($first)->of(400)->on(today())->create();

    $small = $measure();

    for ($i = 0; $i < 20; $i++) {
        $category = ExpenseCategory::factory()->create([
            'type' => ExpenseType::Subscription,
            'sort_order' => $i,
        ]);

        Expense::factory()->for_($category)->of(100 + $i)->on(today())->create();
        Expense::factory()->for_($category)->of(100 + $i)->on(today()->subMonthNoOverflow())->create();
    }

    expect($measure())->toBe($small);
});

it('reads the settings map once however many figures a page writes', function () {
    /*
     * The reading that was costing the most and showing the least.
     * Format asks Settings per amount and per date; every one of those
     * answers comes from the map the request read once.
     */
    flushCaches();

    Settings::all();

    DB::flushQueryLog();
    DB::enableQueryLog();

    for ($i = 0; $i < 200; $i++) {
        Format::money((string) (1000 + $i));
        Format::date(today());
    }

    $queries = count(DB::getRawQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(0);
});

it('stops answering from the request once the figures have changed', function () {
    /*
     * The other side of holding an answer for the length of a request: a
     * request that writes has to see what it wrote. Every memo key
     * carries the generation number the observers bump, so saving an
     * expense moves the next reader onto a new key rather than onto the
     * total from a moment ago.
     */
    $category = ExpenseCategory::query()->where('slug', 'place-cost-electricity')->firstOrFail();
    $calculator = app(ExpenseCalculator::class);

    Expense::factory()->for_($category)->of(1000)->on(today())->create();

    $before = $calculator->rollupMany(today()->startOfMonth(), today()->endOfMonth());

    Expense::factory()->for_($category)->of(500)->on(today())->create();

    $after = $calculator->rollupMany(today()->startOfMonth(), today()->endOfMonth());

    expect($before[$category->getKey()])->toBe('1000.00')
        ->and($after[$category->getKey()])->toBe('1500.00');
});
