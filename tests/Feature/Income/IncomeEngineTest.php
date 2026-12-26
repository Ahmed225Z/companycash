<?php

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Catalog\Actions\DeleteCostType;
use App\Domain\Catalog\Actions\DeleteService;
use App\Domain\Catalog\Enums\NetRule;
use App\Domain\Catalog\Exceptions\CatalogException;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Actions\DeleteClient;
use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\Client;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Exceptions\IncomeException;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Income\Services\NetCalculator;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Domain\Treasury\Models\Account;
use App\Livewire\Catalog\Services as ServicesCard;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.9 — the income tables and the net engine
|--------------------------------------------------------------------------
|
| The task's own acceptance criterion is the first test here and it is
| §15-1 word for word: an SEM collection of 20,000 with 4,000 of ad spend
| comes to a cost of 4,697 and a net of 15,303.
|
| Those two numbers are stored as the document writes them. 4,000 × 1.14 ×
| 1.03 is 4,696.80 exactly, and the user chose the pound over the piastre
| (D-083): every cost line and the tax are rounded to the nearest pound,
| half up, so the row holds 4,697.00 and 15,303.00. What was collected is
| never rounded — it is money the client actually paid.
|
| The rest is the three rules that are easy to get wrong:
|
|  - The rule is read from the service row and not from the code (§6-أ),
|    so the five rows of that table are checked one by one.
|  - Every rate is read by the date of the collection, so a rate that
|    moves afterwards moves nothing already filed (§15-4, read on the
|    income side).
|  - A client, a service or a kind of cost with movements behind it is
|    refused — the three refusals P12.6 deferred to this phase.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-09 10:00:00');

    app()->setLocale('ar');

    $this->manager = User::factory()->manager()->create();

    $this->actingAs($this->manager);

    $this->client = Client::factory()->create(['name' => 'عميل أ']);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * The service §6-أ's table calls by that name.
 */
function incomeService(string $code): Service
{
    return Service::query()->where('code', $code)->firstOrFail();
}

function incomeCostType(string $slug): DirectCostType
{
    return DirectCostType::query()->where('slug', $slug)->firstOrFail();
}

/**
 * One collection, through the action that stores the figures.
 *
 * @param  list<array<string, mixed>>  $costs
 */
function collectIncome(array $attributes = [], array $costs = []): IncomeEntry
{
    return app(RecordIncome::class)->handle($attributes + [
        'client_id' => test()->client->getKey(),
        'service_id' => incomeService('sem')->getKey(),
        'description' => 'باقة سوشيال أكتوبر',
        'amount' => '20000',
        'collected_at' => '2026-12-09',
    ], $costs);
}

test('§15-1: twenty thousand collected on SEM with four thousand of ad spend is a cost of 4,697 and a net of 15,303', function () {
    $entry = collectIncome([], [[
        'cost_type_id' => incomeCostType('ad-spend')->getKey(),
        'amount' => '4000',
        'vendor' => 'Google Ads',
    ]]);

    // The figures as the columns hold them: to the pound (D-083).
    expect($entry->amount_egp)->toBe('20000.00')
        ->and($entry->direct_cost_egp)->toBe('4697.00')
        ->and($entry->tax_egp)->toBe('0.00')
        ->and($entry->net_egp)->toBe('15303.00');

    // Stored, not worked out when somebody looks (§2 principle 2).
    $fresh = IncomeEntry::query()->findOrFail($entry->getKey());

    expect($fresh->net_egp)->toBe('15303.00')
        ->and($fresh->status)->toBe(ApprovalStatus::Approved);

    // And the line says what it was multiplied by.
    $line = $fresh->costs()->firstOrFail();

    expect($line->amount_egp)->toBe('4000.00')
        ->and($line->multiplier_applied)->toBe('1.1742')
        ->and($line->cost_egp)->toBe('4697.00')
        ->and($line->vendor)->toBe('Google Ads');
});

test('the income of the month is the net and not the total (§15-1: SEM rose by 15,303 only)', function () {
    collectIncome([], [[
        'cost_type_id' => incomeCostType('ad-spend')->getKey(),
        'amount' => '4000',
    ]]);

    $net = Money::sum(IncomeEntry::query()
        ->approved()
        ->collectedBetween('2026-12-01', '2026-12-31')
        ->where('service_id', incomeService('sem')->getKey())
        ->pluck('net_egp'));

    expect($net)->toBe('15303.00');
});

test('§6-أ row by row: the rule is read from the service and not from the code', function (string $code, string $amount, string $cost, string $net) {
    $service = incomeService($code);

    $costs = $cost === '0'
        ? []
        : [[
            'cost_type_id' => DirectCostType::query()->forService($service->getKey())->firstOrFail()->getKey(),
            'amount' => $cost,
        ]];

    $entry = collectIncome(['service_id' => $service->getKey(), 'amount' => $amount], $costs);

    expect($entry->net_egp)->toBe($net);
})->with([
    // The two that multiply: 4,000 of spend costs 4,697 (4,696.80 to the pound).
    'SMM' => ['smm', '20000', '4000', '15303.00'],
    'SEM' => ['sem', '20000', '4000', '15303.00'],
    // And the three §6-أ takes as the amount it is.
    'Hosting' => ['hosting', '3000', '450', '2550.00'],
    'Media Production' => ['media-production', '10000', '3000', '7000.00'],
    'Identity' => ['identity', '8000', '1000', '7000.00'],
    'Development with no costs at all' => ['development', '50000', '0', '50000.00'],
]);

test('the two services that charge the multipliers are the two §6-أ names', function () {
    $rules = Service::query()->ordered()->get()
        ->mapWithKeys(fn (Service $service) => [$service->code => $service->net_rule->value])
        ->all();

    expect($rules)->toBe([
        'development' => NetRule::AsIs->value,
        'smm' => NetRule::AdSpend->value,
        'sem' => NetRule::AdSpend->value,
        'hosting' => NetRule::AsIs->value,
        'identity' => NetRule::AsIs->value,
        'media-production' => NetRule::AsIs->value,
    ]);
});

test('the tax on revenue applies at the service rate, and only where a tax invoice was issued', function () {
    Settings::setFrom('vat_on_ad_spend_percent', '0', '2020-01-01');
    Settings::setFrom('extra_discount_percent', '0', '2020-01-01');

    app(RecordSettingValue::class)
        ->handle(Service::TAX_ON_REVENUE, '10', '2026-01-01', incomeService('sem'));

    $taxed = collectIncome(['is_tax_invoice' => true]);
    $plain = collectIncome(['is_tax_invoice' => false]);

    expect($taxed->tax_egp)->toBe('2000.00')
        ->and($taxed->net_egp)->toBe('18000.00')
        // Not taxed at zero per cent — not taxed (§6-أ's last column).
        ->and($plain->tax_egp)->toBe('0.00')
        ->and($plain->net_egp)->toBe('20000.00');
});

test('§15-4 on the income side: a rate that moves afterwards moves nothing already filed', function () {
    $before = collectIncome([], [[
        'cost_type_id' => incomeCostType('ad-spend')->getKey(),
        'amount' => '4000',
    ]]);

    // 14% becomes 15% from the first of next month.
    Settings::setFrom('vat_on_ad_spend_percent', '15', '2027-01-01');

    $after = collectIncome(['collected_at' => '2027-01-05'], [[
        'cost_type_id' => incomeCostType('ad-spend')->getKey(),
        'amount' => '4000',
    ]]);

    expect($before->fresh()->direct_cost_egp)->toBe('4697.00')
        // 4,000 × 1.15 × 1.03 = 4,738.00
        ->and($after->direct_cost_egp)->toBe('4738.00')
        ->and($after->costs()->firstOrFail()->multiplier_applied)->toBe('1.1845');
});

test('§15-3: a thousand dollars at fifty is stored in both currencies and read in pounds', function () {
    $entry = collectIncome([
        'amount' => '1000',
        'currency' => 'USD',
        'fx_rate' => '50',
    ]);

    expect($entry->amount)->toBe('1000.00')
        ->and($entry->currency)->toBe('USD')
        ->and($entry->fx_rate)->toBe('50.0000')
        ->and($entry->amount_egp)->toBe('50000.00')
        ->and($entry->net_egp)->toBe('50000.00');
});

test('ad spend in dollars is turned into pounds before the multipliers, not after', function () {
    $entry = collectIncome([], [[
        'cost_type_id' => incomeCostType('ad-spend')->getKey(),
        'amount' => '100',
        'currency' => 'USD',
        'fx_rate' => '50',
    ]]);

    $line = $entry->costs()->firstOrFail();

    expect($line->amount_egp)->toBe('5000.00')
        ->and($line->cost_egp)->toBe('5871.00')
        ->and($entry->net_egp)->toBe('14129.00');
});

test('a currency that is not the pound is refused without a rate, never guessed at', function () {
    expect(fn () => collectIncome(['amount' => '1000', 'currency' => 'USD']))
        ->toThrow(IncomeException::class);

    expect(IncomeEntry::query()->count())->toBe(0);
});

test('the account, the salesperson and the currency are filled in where nobody said', function () {
    $seller = User::factory()->sales()->create();
    $employee = Employee::factory()->of($seller)->sales()->create();

    $client = Client::factory()->of($seller)->create();

    $entry = collectIncome(['client_id' => $client->getKey()]);

    expect($entry->account_id)->toBe(Account::default()->getKey())
        ->and($entry->sales_employee_id)->toBe($employee->getKey())
        ->and($entry->currency)->toBe('EGP')
        ->and($entry->fx_rate)->toBe('1.0000');
});

test('a kind of cost this service does not offer is refused, and “other” is offered everywhere', function () {
    // Printing belongs to Identity (§5), so it is not an SEM cost.
    expect(fn () => collectIncome([], [[
        'cost_type_id' => incomeCostType('client-printing')->getKey(),
        'amount' => '500',
    ]]))->toThrow(IncomeException::class);

    // Nothing was written on the way to finding out.
    expect(IncomeEntry::query()->count())->toBe(0)
        ->and(IncomeDirectCost::query()->count())->toBe(0);

    // "Other" is tied to no service at all, which is what makes it the
    // answer for a cost the list does not name (D-078).
    $entry = collectIncome([], [[
        'cost_type_id' => incomeCostType('other')->getKey(),
        'amount' => '500',
    ]]);

    expect($entry->direct_cost_egp)->toBe('587.00');
});

test('a collection of nothing, of nobody, or of no service is refused', function (array $attributes) {
    expect(fn () => collectIncome($attributes))->toThrow(IncomeException::class);
})->with([
    'no amount' => [['amount' => '0']],
    'a negative amount' => [['amount' => '-100']],
    'a client that is not there' => [['client_id' => 9_999]],
    'a service that is not there' => [['service_id' => 9_999]],
]);

test('the engine answers the same question before the save as the row does after it', function () {
    $service = incomeService('sem');

    $figures = app(NetCalculator::class)->for(
        $service,
        ['amount' => '20000', 'fx_rate' => '1', 'is_tax_invoice' => false, 'collected_at' => '2026-12-09'],
        [['amount' => '4000', 'fx_rate' => '1']],
    );

    $entry = collectIncome([], [[
        'cost_type_id' => incomeCostType('ad-spend')->getKey(),
        'amount' => '4000',
    ]]);

    expect($figures->columns())->toBe([
        'amount_egp' => $entry->amount_egp,
        'direct_cost_egp' => $entry->direct_cost_egp,
        'tax_egp' => $entry->tax_egp,
        'net_egp' => $entry->net_egp,
    ]);
});

/*
|--------------------------------------------------------------------------
| The three refusals P12.6 deferred to this phase
|--------------------------------------------------------------------------
*/

test('a client with collections behind them is refused, and one with none is deleted', function () {
    $spare = Client::factory()->create();

    collectIncome();

    expect(fn () => app(DeleteClient::class)->handle($this->client))
        ->toThrow(ClientException::class, (string) $this->client->name);

    expect(Client::query()->whereKey($this->client->getKey())->exists())->toBeTrue();

    app(DeleteClient::class)->handle($spare);

    expect(Client::query()->whereKey($spare->getKey())->exists())->toBeFalse();
});

test('a service with collections behind it is refused, and one with none is deleted', function () {
    collectIncome();

    expect(fn () => app(DeleteService::class)->handle(incomeService('sem')))
        ->toThrow(CatalogException::class);

    expect(Service::query()->where('code', 'sem')->exists())->toBeTrue();

    app(DeleteService::class)->handle(incomeService('identity'));

    expect(Service::query()->where('code', 'identity')->exists())->toBeFalse();
});

test('a kind of cost with lines behind it is refused, and one with none is deleted', function () {
    collectIncome([], [[
        'cost_type_id' => incomeCostType('ad-spend')->getKey(),
        'amount' => '4000',
    ]]);

    expect(fn () => app(DeleteCostType::class)->handle(incomeCostType('ad-spend')))
        ->toThrow(CatalogException::class);

    expect(DirectCostType::query()->where('slug', 'ad-spend')->exists())->toBeTrue();

    app(DeleteCostType::class)->handle(incomeCostType('domain'));

    expect(DirectCostType::query()->where('slug', 'domain')->exists())->toBeFalse();
});

test('the refusal reaches the screen as a message and not as an exception', function () {
    collectIncome();

    Livewire::test(ServicesCard::class)
        ->call('remove', incomeService('sem')->getKey())
        ->assertDispatched('toast', variant: 'danger');

    expect(Service::query()->where('code', 'sem')->exists())->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| §6-أ's rule is edited rather than written in the code
|--------------------------------------------------------------------------
*/

test('the manager can move a service onto the other rule, and the office manager cannot', function () {
    Livewire::actingAs($this->manager)
        ->test(ServicesCard::class)
        ->call('edit', incomeService('hosting')->getKey())
        ->set('net_rule', NetRule::AdSpend->value)
        ->call('save');

    expect(incomeService('hosting')->net_rule)->toBe(NetRule::AdSpend);

    // Row 8 of the matrix: the figure is shown and not editable, and the
    // save drops it rather than trusting the form (D-078).
    Livewire::actingAs(User::factory()->officeManager()->create())
        ->test(ServicesCard::class)
        ->call('edit', incomeService('identity')->getKey())
        ->set('net_rule', NetRule::AdSpend->value)
        ->call('save');

    expect(incomeService('identity')->net_rule)->toBe(NetRule::AsIs);
});
