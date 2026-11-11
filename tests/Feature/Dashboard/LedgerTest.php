<?php

use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Dashboard\Beneficiaries;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Livewire\Dashboard\Kpis;
use App\Livewire\Dashboard\Latest;
use App\Livewire\Dashboard\Period;
use App\Livewire\Dashboard\Subscriptions;
use App\Livewire\Expenses\QuickAdd;
use App\Models\User;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P7.7 — the last row of the dashboard: the ledger, who the money went to,
| and what gets paid again next month.
|
| The task's own test is the first one here, and it is about advances: a
| category total says "Advances: 5,000" and a beneficiary list says "Ahmed
| took 5,000 across two of them", which is the figure somebody actually
| has to chase. It is asserted against a grouped query on the expenses
| table rather than against the service that feeds the widget, because the
| two agreeing is the whole claim.
|
| The acceptance criterion is the second: an expense typed into the row at
| the top of the table appears in the rows underneath it and moves the
| cards at the top of the screen. That is one save and three components
| re-reading, so it is tested as three readings around one call rather
| than as a rendered page.
|
| The third is the decision behind the table (D-048). "Latest" is not a
| window, so the ten rows are the last ten recorded whatever period the
| rest of the screen is on — which is also what keeps the criterion above
| true when somebody is reading last quarter.
*/

beforeEach(function () {
    app()->setLocale('ar');

    /*
     * The clock is pinned here for the reason the analytics suites pin
     * theirs: every fixture in this file is written relative to today, and
     * these widgets read the month that today falls in. "Today minus two
     * days" is last month on the first of a month, so the first test spent
     * 1,500 outside the period it then asserted a total over — and a test
     * that holds for twenty-nine days a month is a test that fails on the
     * thirtieth. It failed on 2026-11-01.
     *
     * Mid-month, and the same instant the rest of the suite uses, so a
     * fixture reaching a few days or a few months either side of it stays
     * where the test put it.
     */
    Carbon::setTestNow('2026-10-18 09:30:00');

    $this->actingAs(User::factory()->create());
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * What one person took between two dates, summed by the database.
 *
 * @return array{total: string, count: int}
 */
function ledgerPaidTo(string $name, mixed $from, mixed $to): array
{
    $row = DB::table('expenses')
        ->whereNull('deleted_at')
        ->where('beneficiary', $name)
        ->whereBetween('spent_at', [
            Carbon::parse($from)->toDateString(),
            Carbon::parse($to)->toDateString(),
        ])
        ->selectRaw('SUM(amount) as total, COUNT(*) as payments')
        ->first();

    return [
        'total' => Money::of($row->total ?? 0),
        'count' => (int) ($row->payments ?? 0),
    ];
}

test('an advance to a person shows up in the beneficiaries list with what they took', function () {
    $loans = ExpenseCategory::factory()->named('السلف', 'Loans')->create();
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    // Two advances to the same person, and a bill to nobody — the bill is
    // the control: it is in the period's total and in no row of this list.
    Expense::factory()->for_($loans)->on(today())->of(3_500)->paidTo('أحمد أشرف')->create();
    Expense::factory()->for_($loans)->on(today()->copy()->subDays(2))->of(1_500)->paidTo('أحمد أشرف')->create();
    Expense::factory()->for_($loans)->on(today())->of(900)->paidTo('منى سعيد')->create();
    Expense::factory()->for_($power)->on(today())->of(7_000)->create();

    $ahmed = ledgerPaidTo('أحمد أشرف', today()->copy()->startOfMonth(), today()->copy()->endOfMonth());

    expect($ahmed['total'])->toBe(Money::of(5_000))
        ->and($ahmed['count'])->toBe(2);

    Livewire::test(Beneficiaries::class)
        ->assertSee('أحمد أشرف')
        ->assertSee(Format::money($ahmed['total']))
        // Two payments, and the last of them was today.
        ->assertSee(trans_choice('dashboard.charts.payments', 2, ['count' => Format::number(2)]))
        ->assertSee(__('dashboard.beneficiaries.last', ['date' => Format::date(today(), 'short')]))
        // Most first, and the bill nobody is named on is not a row.
        ->assertSeeInOrder(['أحمد أشرف', 'منى سعيد'])
        ->assertDontSee('الكهرباء');
});

test('a quick entry lands at the top of the table and moves the figures above it', function () {
    $category = ExpenseCategory::factory()->named('القرطاسية', 'Stationery')->create();

    Expense::factory()->for_($category)->on(today())->of(400)->create();

    // What the cards and the table say before anything is typed.
    Livewire::test(Kpis::class)->assertSee(Format::moneyCompact(Money::of(400)));
    Livewire::test(Latest::class)->assertDontSee(Format::money(Money::of(250)));

    Livewire::test(QuickAdd::class, ['row' => true])
        ->set('expense_category_id', (string) $category->getKey())
        ->set('amount', '250')
        ->set('spent_at', today()->toDateString())
        ->call('add')
        ->assertHasNoErrors()
        // The announcement the rest of the row listens for. The widgets
        // below are re-read by hand here because a Livewire test holds one
        // component, not the page it sits on.
        ->assertDispatched('expenses-changed');

    Livewire::test(Latest::class)
        ->assertSee(Format::money(Money::of(250)))
        ->assertSee('القرطاسية');

    Livewire::test(Kpis::class)
        ->assertSee(Format::moneyCompact(Money::of(650)))
        ->assertDontSee(Format::moneyCompact(Money::of(400)));
});

test('the table is the last ten, newest first, whatever period the screen is reading', function () {
    $category = ExpenseCategory::factory()->named('الوقود', 'Fuel')->create();

    // Twelve rows on the same day, recorded in order and titled with
    // their place in it — titles rather than figures, because "1,100.00"
    // has "100.00" inside it and an absent row would read as a present
    // one. Same date throughout, so what breaks the tie is on trial: the
    // newest recorded wins, which is what puts a quick entry at the top.
    foreach (range(1, 12) as $index) {
        Expense::factory()->for_($category)->on(today())->create([
            'title' => sprintf('سطر-%02d', $index),
        ]);
    }

    // And one recorded last but spent fourteen months ago. It is outside
    // the period the rest of the dashboard defaults to — which this table
    // does not read (D-048) — and it is still not a row here, because it
    // is not among the latest ten by the date that matters.
    Expense::factory()
        ->for_($category)
        ->on(today()->copy()->subMonthsNoOverflow(14))
        ->create(['title' => 'سطر-13']);

    Livewire::test(Latest::class)
        // The newest ten of the twelve, newest first.
        ->assertSeeInOrder(['سطر-12', 'سطر-11', 'سطر-03'])
        // And the two oldest gone, with the back-dated one.
        ->assertDontSee('سطر-02')
        ->assertDontSee('سطر-01')
        ->assertDontSee('سطر-13');

    // Nothing was filtered away: there is no period on this widget to set.
    expect(class_uses_recursive(Latest::class))->not->toContain(ReadsPeriod::class);

    // An expense dated outside the month the dashboard opens on is still
    // the first row here the moment it is the newest thing there is.
    Expense::factory()
        ->for_($category)
        ->on(today()->copy()->addMonthNoOverflow())
        ->create(['title' => 'سطر-14']);

    Livewire::test(Latest::class)->assertSeeInOrder(['سطر-14', 'سطر-12']);
});

test('the beneficiaries list follows the period filter', function () {
    $loans = ExpenseCategory::factory()->named('السلف', 'Loans')->create();

    $lastMonth = today()->copy()->subMonthNoOverflow()->startOfMonth()->addDays(3);

    Expense::factory()->for_($loans)->on(today())->of(300)->paidTo('أحمد أشرف')->create();
    Expense::factory()->for_($loans)->on($lastMonth)->of(1_000)->paidTo('أحمد أشرف')->create();

    // This month, which is what the dashboard opens on.
    Livewire::test(Beneficiaries::class)
        ->assertSee(Format::money(Money::of(300)))
        ->assertDontSee(Format::money(Money::of(1_000)));

    // And the month before it, announced by the filter rather than
    // re-mounted — the same way every other widget on the screen follows.
    Livewire::test(Beneficiaries::class)
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertSee(Format::money(Money::of(1_000)))
        ->assertDontSee(Format::money(Money::of(300)));
});

test('the yearly bill is twelve times the monthly rate, and only the leaves carry it', function () {
    $tools = ExpenseCategory::factory()
        ->named('الأدوات', 'Tools')
        ->ofType(ExpenseType::Subscription)
        ->create();

    // A parent typed as a subscription with a child that carries the
    // payments: the parent would report what the child already did, so the
    // list has one row in it, not two.
    $design = ExpenseCategory::factory()
        ->named('أدوات التصميم', 'Design tools')
        ->ofType(ExpenseType::Subscription)
        ->childOf($tools)
        ->create();

    // Six hundred a month across the six months the rate is read over, so
    // the monthly average is six hundred and the year is 7,200.
    foreach (range(0, 5) as $back) {
        Expense::factory()
            ->for_($design)
            ->on(today()->copy()->subMonthsNoOverflow($back)->startOfMonth()->addDays(2))
            ->of(600)
            ->create();
    }

    Livewire::test(Subscriptions::class)
        ->assertSee('أدوات التصميم')
        ->assertSee(Format::money(Money::of(600)))
        ->assertSee(__('dashboard.sections.subscriptions_yearly'))
        ->assertSee(Format::money(Money::of(7_200)));
});

test('a dashboard with nothing to show says so rather than drawing empty rows', function () {
    Livewire::test(Latest::class)->assertSee(__('expenses.empty.title'));
    Livewire::test(Beneficiaries::class)->assertSee(__('dashboard.empty.no_beneficiaries'));
    Livewire::test(Subscriptions::class)->assertSee(__('dashboard.empty.no_subscriptions'));
});

test('the last row costs the same number of queries however many expenses there are', function () {
    /*
    | The eighth guard, and the same rule the tree, the table, the banner
    | and the trash are each held to: every question these widgets ask is
    | asked once for the widget, not once per row. The table is the one at
    | risk — a category name per row is the easiest N+1 in the system to
    | write — which is why its names come out of one tree read.
    */
    $measure = function (string $component): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test($component);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $parent = ExpenseCategory::factory()->create();
    $child = ExpenseCategory::factory()->childOf($parent)->create();

    Expense::factory()->count(4)->for_($child)->on(today())->paidTo('أحمد أشرف')->create();

    $latest = $measure(Latest::class);
    $beneficiaries = $measure(Beneficiaries::class);

    Expense::factory()->count(100)->for_($child)->on(today())->paidTo('منى سعيد')->create();

    expect(Expense::count())->toBe(104)
        ->and($measure(Latest::class))->toBe($latest)
        ->and($measure(Beneficiaries::class))->toBe($beneficiaries);
});
