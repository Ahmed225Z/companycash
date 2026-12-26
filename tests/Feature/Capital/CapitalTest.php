<?php

use App\Domain\Capital\Actions\SaveCapitalMovement;
use App\Domain\Capital\Enums\CapitalType;
use App\Domain\Capital\Exceptions\CapitalException;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Capital\Services\NetPosition;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Periods\Actions\LockPeriod;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Services\AccountBalances;
use App\Livewire\Capital\Movements;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| P13.5 and P13.6 — the owners' money, the assets, and the net position.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    app()->setLocale('ar');
    $this->actingAs(User::factory()->manager()->create());
});

/**
 * @param  array<string, mixed>  $more
 */
function capitalMove(CapitalType $type, string $amount, array $more = []): CapitalMovement
{
    return app(SaveCapitalMovement::class)->handle($more + [
        'type' => $type->value,
        'moved_at' => '2026-12-01',
        'description' => 'حركة',
        'amount' => $amount,
    ]);
}

test('the net position is the deposits and the profit less the withdrawals (§8)', function () {
    capitalMove(CapitalType::Deposit, '100000');
    capitalMove(CapitalType::Withdraw, '20000');
    // An asset changes what the money became, not how much there is.
    capitalMove(CapitalType::Purchase, '30000');

    app(RecordIncome::class)->handle([
        'collected_at' => '2026-12-05', 'client_id' => Client::factory()->create()->getKey(),
        'service_id' => Service::query()->where('code', 'development')->value('id'),
        'description' => 'موقع', 'amount' => '9000',
    ]);

    app(CreateExpense::class)->handle([
        'expense_category_id' => ExpenseCategory::factory()->create()->getKey(),
        'amount' => '4000', 'spent_at' => '2026-12-06',
    ]);

    $position = app(NetPosition::class)->on();

    expect($position['profit'])->toBe('5000.00')
        ->and($position['position'])->toBe('85000.00')
        ->and($position['purchases'])->toBe('30000.00')
        // And as of a day before the income came.
        ->and(app(NetPosition::class)->on(Carbon::parse('2026-12-04'))['position'])->toBe('80000.00');
});

test('capital moves the balance of the account it went through', function () {
    capitalMove(CapitalType::Deposit, '50000');
    capitalMove(CapitalType::Purchase, '12000');

    $balances = collect(app(AccountBalances::class)->on(Carbon::parse('2026-12-13')));

    expect($balances->firstWhere('name', Account::default()->name)['balance'] ?? $balances->first()['balance'])->toBe('38000.00');
});

test('a movement in dollars needs a rate and is kept in both', function () {
    $movement = capitalMove(CapitalType::Deposit, '1000', ['currency' => 'USD', 'fx_rate' => '50']);

    expect((string) $movement->amount)->toBe('1000.00')
        ->and((string) $movement->amount_egp)->toBe('50000.00');
});

test('nothing below zero is a movement: the type says which way it went', function () {
    capitalMove(CapitalType::Withdraw, '-5');
})->throws(CapitalException::class);

test('the screen adds a movement, edits it and deletes it', function () {
    Livewire::test(Movements::class)
        ->call('create')
        ->set('type', 'capital_deposit')
        ->set('description', 'إيداع الشركاء')
        ->set('amount', '7000')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('إيداع الشركاء');

    $id = CapitalMovement::query()->sole()->getKey();

    Livewire::test(Movements::class)
        ->call('edit', $id)
        ->assertSet('amount', '7000.00')
        ->set('amount', '8000')
        ->call('save')
        ->assertHasNoErrors()
        ->call('remove', $id)
        ->call('confirmRemove');

    expect(CapitalMovement::query()->count())->toBe(0);
});

test('a movement in a closed month asks for a reason', function () {
    $movement = capitalMove(CapitalType::Deposit, '500', ['moved_at' => '2026-11-10']);
    app(LockPeriod::class)->handle('2026-11');

    Livewire::test(Movements::class)
        ->call('edit', $movement->getKey())
        ->set('amount', '600')
        ->call('save')
        ->assertHasErrors('reason')
        ->set('reason', 'رقم الإيداع كان غلط')
        ->call('save')
        ->assertHasNoErrors();
});

test('the office manager does not reach the capital', function () {
    $this->actingAs(User::factory()->officeManager()->create());

    Livewire::test(Movements::class)->assertForbidden();
});
