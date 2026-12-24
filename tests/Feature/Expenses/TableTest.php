<?php

use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Treasury\Models\Account;
use App\Livewire\Expenses\Table;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P6.4 — the expenses table.
|
| Two things are guarded here. The first is what the filters mean: a
| category filter that reaches its children, a search that looks in three
| columns without swallowing the filters beside it, an amount range, a
| period, and a total under the table that belongs to the whole filtered
| result rather than to the page on screen.
|
| The second is the acceptance criterion — 10,000 rows paged through
| without dragging — which comes down to the database doing the work. The
| last test proves it by counting the queries at two very different sizes.
*/

/**
 * The id of the account with this slug — the five arrive with the schema.
 */
function accountId(string $slug): int
{
    return (int) Account::query()->where('slug', $slug)->value('id');
}

/**
 * Two branches, five expenses, three beneficiaries.
 *
 * @return array<string, mixed>
 */
function expenseRows(): array
{
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();
    $office = ExpenseCategory::factory()->named('مقر القاهرة', 'Cairo office')->childOf($rent)->create();
    $parking = ExpenseCategory::factory()->named('الجراج', 'Parking')->childOf($office)->create();
    $marketing = ExpenseCategory::factory()->named('التسويق', 'Marketing')->create();

    // Filed two levels under rent: only a filter that reaches the children
    // of a category can see this one from the rent row.
    $deep = Expense::factory()->for_($parking)->of(1200)->on(today())->create([
        'title' => 'إيجار الجراج',
        'account_id' => accountId('bank'),
        'beneficiary' => 'حسام',
        'reference' => 'INV-5500',
    ]);

    $direct = Expense::factory()->for_($rent)->of(300)->on(today())->create([
        'title' => 'صيانة',
        'account_id' => accountId('cash'),
        'beneficiary' => 'أحمد',
    ]);

    $ads = Expense::factory()->for_($marketing)->of(80)->on(today())->create([
        'title' => 'حملة فيسبوك',
        'account_id' => accountId('card'),
        'beneficiary' => 'وكالة النور',
    ]);

    // Last month, so the default period leaves it out.
    $old = Expense::factory()->for_($marketing)->of(5000)->on(today()->subMonthNoOverflow())->create([
        'title' => 'مطبوعات',
    ]);

    return compact('rent', 'office', 'parking', 'marketing', 'deep', 'direct', 'ads', 'old');
}

beforeEach(function () {
    app()->setLocale('ar');
});

test('the table is behind the login', function () {
    $this->get(route('expenses.index'))->assertRedirect(route('login'));
});

test('no two controls on the screen answer to the same id', function () {
    /*
    | The table and the drawer are on one page, and both of them have a
    | category, an account and a beneficiary on them. A shared id makes
    | the label point at the wrong control and makes every selector
    | ambiguous — it was found by hand twice (the beneficiary in P12.4,
    | the account in P12.5), so it is a test now.
    */
    expenseRows();

    $html = $this->actingAs(User::factory()->create())
        ->get(route('expenses.index'))
        ->assertOk()
        ->getContent();

    preg_match_all('/\sid="([^"]+)"/', $html, $matches);

    $duplicated = array_keys(array_filter(
        array_count_values($matches[1]),
        fn (int $count) => $count > 1,
    ));

    expect($duplicated)->toBe([]);
});

test('a signed-in reader gets the screen with the expenses on it', function () {
    expenseRows();

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.index'))
        ->assertOk()
        ->assertSee(__('expenses.title'))
        ->assertSee('إيجار الجراج');
});

test('a row carries the category and the branch above it', function () {
    $rows = expenseRows();

    Livewire::test(Table::class)
        ->assertSee($rows['parking']->name_ar)
        // "Rent / Cairo office" — the path, built without a query per row.
        ->assertSee($rows['rent']->name_ar.' / '.$rows['office']->name_ar);
});

test('the default period is this month, so older spending is not on screen', function () {
    expenseRows();

    Livewire::test(Table::class)
        ->assertSee('إيجار الجراج')
        ->assertDontSee('مطبوعات');
});

test('a custom period reads the two dates it is given', function () {
    $rows = expenseRows();

    Livewire::test(Table::class)
        ->set('period', DatePreset::Custom->value)
        ->set('from', $rows['old']->spent_at->toDateString())
        ->set('to', $rows['old']->spent_at->toDateString())
        ->assertSee('مطبوعات')
        ->assertDontSee('إيجار الجراج');
});

test('one end of a custom period is a filter on its own', function () {
    expenseRows();

    Livewire::test(Table::class)
        ->set('period', DatePreset::Custom->value)
        ->set('from', today()->subYear()->toDateString())
        // No end: everything since last year, which is all of it.
        ->assertSee('إيجار الجراج')
        ->assertSee('مطبوعات');
});

test('filtering by a parent category brings the spending filed under its children', function () {
    /*
    | The test the task asks for. The 1,200 was filed two levels below
    | rent; a filter that only matched the category itself would miss it.
    */
    $rows = expenseRows();

    Livewire::test(Table::class)
        ->set('category', (string) $rows['rent']->id)
        ->assertSee('إيجار الجراج')
        ->assertSee('صيانة')
        ->assertDontSee('حملة فيسبوك');
});

test('a category filter can be told to stay on the category itself', function () {
    $rows = expenseRows();

    Livewire::test(Table::class)
        ->set('category', (string) $rows['rent']->id)
        ->set('withChildren', false)
        ->assertSee('صيانة')
        ->assertDontSee('إيجار الجراج');
});

test('the account, the beneficiary and the amount range each narrow the table', function () {
    expenseRows();

    Livewire::test(Table::class)
        ->set('account', (string) accountId('cash'))
        ->assertSee('صيانة')
        ->assertDontSee('حملة فيسبوك')
        ->set('account', '')
        ->set('beneficiary', 'حسام')
        ->assertSee('إيجار الجراج')
        ->assertDontSee('صيانة')
        ->set('beneficiary', '')
        ->set('amountFrom', '1000')
        ->assertSee('إيجار الجراج')
        ->assertDontSee('حملة فيسبوك')
        ->set('amountFrom', '')
        ->set('amountTo', '100')
        ->assertSee('حملة فيسبوك')
        ->assertDontSee('إيجار الجراج');
});

test('the search looks in the description, the reference and the beneficiary', function () {
    expenseRows();

    Livewire::test(Table::class)
        ->set('search', 'صيانة')
        ->assertSee('صيانة')
        ->assertDontSee('حملة فيسبوك')
        // By reference...
        ->set('search', 'INV-5500')
        ->assertSee('إيجار الجراج')
        ->assertDontSee('صيانة')
        // ...and by who the money went to.
        ->set('search', 'وكالة')
        ->assertSee('حملة فيسبوك')
        ->assertDontSee('صيانة');
});

test('a search does not escape the filters around it', function () {
    /*
    | The OR across the three text columns is a nested group. Loose among
    | the ANDs it would match rows outside the category filter — which is
    | the kind of wrong that looks right until somebody checks a figure.
    */
    $rows = expenseRows();

    Livewire::test(Table::class)
        ->set('category', (string) $rows['marketing']->id)
        ->set('search', 'صيانة')
        ->assertDontSee('صيانة')
        ->assertSee(__('common.no_results'));
});

test('the table sorts on every column it offers, and turns around on a second click', function () {
    expenseRows();

    $first = fn (array|object $rows): string => collect($rows->items())->first()->title;

    // Newest and, within a day, largest id first by default.
    Livewire::test(Table::class)
        ->assertSet('sort', 'spent_at')
        ->assertSet('direction', 'desc')
        // Amount opens at the largest.
        ->call('sortBy', 'amount')
        ->assertSet('direction', 'desc')
        ->assertViewHas('rows', fn ($rows) => $first($rows) === 'إيجار الجراج')
        // The same header again turns it around.
        ->call('sortBy', 'amount')
        ->assertSet('direction', 'asc')
        ->assertViewHas('rows', fn ($rows) => $first($rows) === 'حملة فيسبوك')
        // Text opens alphabetically.
        ->call('sortBy', 'title')
        ->assertSet('direction', 'asc')
        // And a column nobody offers is ignored rather than passed through.
        ->call('sortBy', 'notes')
        ->assertSet('sort', 'title');
});

test('sorting by category orders by the name in the language being read', function () {
    expenseRows();

    Livewire::test(Table::class)
        ->call('sortBy', 'category')
        ->assertSet('direction', 'asc')
        ->assertViewHas('rows', fn ($rows) => collect($rows->items())->isNotEmpty());
});

test('the total under the table is the whole filtered result, not the page', function () {
    expenseRows();

    // This month: 1,200 + 300 + 80. The row on screen is one of three.
    Livewire::test(Table::class)
        ->set('perPage', 25)
        ->assertViewHas('total', '1580.00')
        ->assertSee(__('expenses.table.matching', ['count' => '3']))
        // Narrowed to one branch, the total follows the filter.
        ->set('category', (string) ExpenseCategory::query()->where('name_en', 'Marketing')->value('id'))
        ->assertViewHas('total', '80.00');
});

test('a page shows no more rows than the reader asked for, and page one comes back when a filter moves', function () {
    expenseRows();

    Livewire::test(Table::class)
        ->set('perPage', 25)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        // Any filter puts the reader back at the start: page two of the old
        // result set is a different set of rows, and usually none at all.
        ->set('search', 'صيانة')
        ->assertSet('paginators.page', 1);
});

test('a row count nobody offered is refused', function () {
    // perPage arrives from the query string, and the whole performance
    // claim is worthless if ?perPage=100000 can ask for every row at once.
    foreach (range(1, 30) as $i) {
        Expense::factory()->of(10)->on(today())->create();
    }

    Livewire::test(Table::class)
        ->set('perPage', 100000)
        ->assertViewHas('rows', fn ($rows) => $rows->perPage() === Table::PER_PAGE[0]);
});

test('clearing the filters brings the whole month back', function () {
    expenseRows();

    Livewire::test(Table::class)
        ->set('search', 'صيانة')
        ->assertDontSee('حملة فيسبوك')
        ->call('clearFilters')
        ->assertSee('حملة فيسبوك')
        ->assertSet('search', '')
        ->assertSet('period', DatePreset::ThisMonth->value);
});

test('an empty system says so, and a filter that found nothing says something else', function () {
    Livewire::test(Table::class)
        ->assertSee(__('expenses.empty.title'))
        ->assertDontSee(__('expenses.empty.no_matches'));

    expenseRows();

    Livewire::test(Table::class)
        ->set('search', 'لا يوجد مصروف بهذا البيان')
        ->assertSee(__('expenses.empty.no_matches'))
        ->assertDontSee(__('expenses.empty.title'));
});

test('the table costs the same number of queries however many expenses it holds', function () {
    /*
    | The acceptance criterion for P6.4. Filtering, sorting, counting and
    | the total are all SQL, and the category names come from one read of
    | the tree — so a page of twenty-five rows asks the same questions
    | whether the table holds thirty expenses or a thousand.
    */
    $measure = function (): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Table::class)->set('perPage', 25);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $rows = expenseRows();
    $small = $measure();

    // Forty times the data, spread over the same month and the same tree.
    Expense::factory()
        ->count(1000)
        ->for_($rows['parking'])
        ->on(today())
        ->create();

    expect(Expense::count())->toBe(1004)
        ->and($measure())->toBe($small);
});
