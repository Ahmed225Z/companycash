<?php

use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Reporting\Services\ProfitLedger;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Domain\Treasury\Models\Account;
use App\Exports\Sheets\BalancesSheet;
use App\Exports\Sheets\ClientCostsSheet;
use App\Exports\Sheets\LedgerSheet;
use App\Exports\Sheets\TaxesSheet;
use App\Livewire\Reports\Builder;
use App\Models\User;
use App\Reports\PeriodReport;
use App\Reports\ReportType;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.12 to P12.14 — the reports that read both sides
|--------------------------------------------------------------------------
|
| §15-2 is the first test: 4,697 is visible under client costs and is in
| neither the company's expenses nor taken out of the profit twice. The
| others are checked against figures worked out by hand in the test.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-23 10:00:00');
    app()->setLocale('ar');

    $this->manager = User::factory()->manager()->create();
    $this->client = Client::factory()->create(['name' => 'عميل أ']);
    $this->actingAs($this->manager);
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, mixed>  $attributes
 */
function earned(string $amount, string $on, array $attributes = [], ?string $adSpend = null): IncomeEntry
{
    return app(RecordIncome::class)->handle($attributes + [
        'client_id' => test()->client->getKey(),
        'service_id' => Service::query()->where('code', 'sem')->value('id'),
        'description' => 'إعلانات',
        'amount' => $amount,
        'collected_at' => $on,
    ], $adSpend === null ? [] : [[
        'cost_type_id' => DirectCostType::query()->where('slug', 'ad-spend')->value('id'),
        'amount' => $adSpend,
        'account_id' => $attributes['costs_from'] ?? null,
    ]]);
}

function spentOn(string $on, float $amount, ?Account $from = null): Expense
{
    return Expense::factory()->on($on)->of($amount)->create($from === null ? [] : ['account_id' => $from->getKey()]);
}

test('§15-2: 4,697 is under client costs, outside the expenses, and out of the profit once', function () {
    earned('20000', '2026-12-10', adSpend: '4000');
    spentOn('2026-12-11', 1000);

    $december = DateRange::custom('2026-12-01', '2026-12-31');

    expect((new ClientCostsSheet($december))->sheet())
        ->rows->toBe([
            [DirectCostType::query()->where('slug', 'ad-spend')->first()->name, __('reports.client_costs.all'), 1, '4697.00'],
            [DirectCostType::query()->where('slug', 'ad-spend')->first()->name, 'عميل أ', 1, '4697.00'],
        ])
        ->totals->toBe([__('exports.totals.period'), null, 1, '4697.00']);

    expect(app(AnalyticsService::class)->sum($december))->toBe('1000.00')
        ->and(app(ProfitLedger::class)->months($december))->toBe([
            '2026-12' => ['income' => '15303.00', 'expenses' => '1000.00', 'profit' => '14303.00'],
        ]);

    // On the expense report, as a section of its own, and on the paper.
    Livewire::test(Builder::class)
        ->assertSee(__('reports.client_costs.title'))
        ->assertSee(Format::money('4697'));

    expect(PeriodReport::for($december)->clientCosts->rows())->toHaveCount(2)
        ->and(view('reports.period', ['report' => PeriodReport::for($december)])->render())
        ->toContain(__('reports.client_costs.title'));
});

test('a month with nothing spent on clients has no empty section', function () {
    spentOn('2026-12-11', 1000);

    Livewire::test(Builder::class)->assertDontSee(__('reports.client_costs.title'));
});

test('the ledger is the month worked out by hand, with a row closing each year', function () {
    earned('20000', '2025-11-10');
    spentOn('2025-11-20', 5000);
    // Nothing at all in December 2025.
    earned('1000', '2026-01-05');
    spentOn('2026-01-06', 4000);

    $sheet = (new LedgerSheet(DateRange::unbounded()))->sheet();

    expect($sheet->rows)->toBe([
        [Format::monthYear('2025-11-01'), '20000.00', '5000.00', '15000.00'],
        [Format::monthYear('2025-12-01'), '0.00', '0.00', '0.00'],
        [__('reports.ledger.year', ['year' => Format::digits('2025')]), '20000.00', '5000.00', '15000.00'],
        [Format::monthYear('2026-01-01'), '1000.00', '4000.00', '-3000.00'],
        [__('reports.ledger.year', ['year' => Format::digits('2026')]), '1000.00', '4000.00', '-3000.00'],
    ])->and($sheet->totals)->toBe([__('exports.totals.period'), '21000.00', '9000.00', '12000.00']);

    // Inside one year the footer is the year, and is not written twice.
    expect((new LedgerSheet(DateRange::custom('2026-01-01', '2026-12-31')))->sheet()->rows)->toHaveCount(1);
});

test('what waits for approval is in none of the four', function () {
    app(RecordSettingValue::class)->handle('approval_required_above', '10000', '2026-01-01');
    app(RecordSettingValue::class)->handle('expense_approval_required_above', '100', '2026-01-01');

    $this->actingAs(User::factory()->officeManager()->create());
    earned('20000', '2026-12-10', adSpend: '4000');
    Expense::factory()->on('2026-12-11')->of(1000)->create(['status' => 'draft']);

    $range = DateRange::unbounded();

    expect((new ClientCostsSheet($range))->sheet()->rows)->toBe([])
        ->and((new LedgerSheet($range))->sheet()->rows)->toBe([])
        ->and((new TaxesSheet($range))->sheet()->rows)->toBe([])
        ->and(collect((new BalancesSheet)->sheet()->rows)->every(fn (array $row) => $row[5] === '0.00'))->toBeTrue();
});

test('a balance is what came in, less what went out, less the direct costs that account paid', function () {
    [$safe, $bank] = Account::query()->ordered()->take(2)->get()->all();

    earned('20000', '2026-11-10', ['account_id' => $bank->getKey(), 'costs_from' => $safe->getKey()], adSpend: '4000');
    spentOn('2026-11-15', 3000, $bank);
    spentOn('2026-12-15', 500, $bank);

    $balance = fn (?string $day) => collect((new BalancesSheet($day === null ? null : Carbon::parse($day)))->sheet()->rows)
        ->mapWithKeys(fn (array $row) => [$row[0] => $row[6]]);

    // The gross and not the net, and the cost from the account that paid it.
    expect($balance('2026-11-30')[$bank->name])->toBe('17000.00')
        ->and($balance('2026-11-30')[$safe->name])->toBe('-4697.00')
        ->and($balance(null)[$bank->name])->toBe('16500.00');
});

test('the tax owed is the tax stored on the invoices, month by month and quarter by quarter', function () {
    $service = Service::query()->where('code', 'sem')->firstOrFail();
    app(RecordSettingValue::class)->handle(Service::TAX_ON_REVENUE, '10', '2026-01-01', $service);

    earned('10000', '2026-08-10', ['is_tax_invoice' => true]);
    earned('20000', '2026-09-10', ['is_tax_invoice' => true]);
    earned('50000', '2026-09-11');
    earned('5000', '2026-12-10', ['is_tax_invoice' => true]);

    $sheet = (new TaxesSheet(DateRange::custom('2026-01-01', '2026-12-31')))->sheet();
    $quarter = fn (int $number) => __('reports.taxes.quarter', ['quarter' => Format::number($number), 'year' => Format::digits('2026')]);

    expect($sheet->rows)->toBe([
        [Format::monthYear('2026-08-01'), 1, '10000.00', '1000.00'],
        [Format::monthYear('2026-09-01'), 1, '20000.00', '2000.00'],
        [$quarter(3), 2, '30000.00', '3000.00'],
        [Format::monthYear('2026-12-01'), 1, '5000.00', '500.00'],
        [$quarter(4), 1, '5000.00', '500.00'],
    ])->and($sheet->totals)->toBe([__('exports.totals.period'), 3, '35000.00', '3500.00']);

    // A rate that moves later moves nothing already filed (§15-4).
    app(RecordSettingValue::class)->handle(Service::TAX_ON_REVENUE, '20', '2026-12-20', $service);

    expect((new TaxesSheet(DateRange::unbounded()))->sheet()->totals[3])->toBe('3500.00');
});

test('each of the four leaves as xlsx, as csv and as pdf', function () {
    earned('20000', '2026-12-10', adSpend: '4000');

    foreach ([ReportType::ClientCosts, ReportType::Ledger, ReportType::Balances, ReportType::Taxes] as $report) {
        $screen = Livewire::test(Builder::class)
            ->set('type', $report->value)
            ->set('preset', DatePreset::ThisYear->value)
            ->assertSee($report->note());

        foreach (['xlsx', 'csv'] as $format) {
            expect(data_get($screen->call('export', $format)->effects, 'download.name'))->toEndWith('.'.$format);
        }

        expect(base64_decode(data_get($screen->call('printReport')->effects, 'download.content')))->toStartWith('%PDF-');
    }
});
