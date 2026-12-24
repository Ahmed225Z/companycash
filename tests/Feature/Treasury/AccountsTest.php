<?php

use App\Backups\Backup;
use App\Backups\Restore;
use App\Domain\Access\Enums\Role;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Treasury\Actions\DeleteAccount;
use App\Domain\Treasury\Actions\SetAccountActive;
use App\Domain\Treasury\Actions\SetDefaultAccount;
use App\Domain\Treasury\Enums\AccountType;
use App\Domain\Treasury\Exceptions\AccountException;
use App\Domain\Treasury\Models\Account;
use App\Exports\Sheets\GroupedSheet;
use App\Livewire\Treasury\Accounts;
use App\Models\User;
use App\Reports\Grouping;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.5 — the accounts that replaced the payment method
|--------------------------------------------------------------------------
|
| §3-5 of the specification: "payment methods = real accounts — the safe,
| a row per bank, the wallet, InstaPay; the same list is used in income,
| and a balance report per account". The change this phase makes is not a
| rename. A method was a word on a row and could never answer "how much is
| in the safe"; an account is a row the movements point at, and the sum
| over them is that answer.
|
| What is tested here is the promise the rest of the system now leans on:
| every expense names an account, the account it names exists, and the
| spending read per account adds up to the period exactly — which is the
| outgoing side of the balance §10 asks for. What comes *in* arrives with
| the income module (P12.9) and the two are subtracted in P12.13.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 09:30:00');

    $this->manager = User::factory()->create(['role' => Role::Manager]);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('the accounts arrive with the schema, one of them the default', function () {
    $accounts = Account::query()->ordered()->get();

    expect($accounts->pluck('slug')->all())->toBe(['cash', 'bank', 'card', 'wallet', 'instapay'])
        ->and($accounts->pluck('type')->map(fn (AccountType $type) => $type->value)->all())
        ->toBe(['cash', 'bank', 'bank', 'wallet', 'instapay'])
        // Five and not the four the specification lists: the card keeps
        // its own row because the company's own data has been telling it
        // apart from a bank transfer since P1, and a migration does not
        // re-file 462 expenses on a guess (D-077).
        ->and($accounts->where('is_active', true))->toHaveCount(5);

    $default = Account::default();

    expect($default)->not->toBeNull()
        ->and($default->slug)->toBe('cash')
        // One default and no more: two of them would be two answers to
        // the same question.
        ->and(Account::query()->where('is_default', true)->count())->toBe(1);
});

test('every payment method the system used to store has an account to land on', function () {
    /*
    | The map Account::LEGACY_METHODS publishes is what the importer reads
    | a pre-P12.5 spreadsheet by, and the migration froze its own copy of
    | the same thing. This is the guard that keeps the two in step: a slug
    | named there and missing here is a word that silently stops matching.
    */
    $slugs = Account::query()->pluck('slug');

    foreach (array_keys(Account::LEGACY_METHODS) as $slug) {
        expect($slugs)->toContain($slug);
    }
});

test('an expense that names no account is filed against the default one', function () {
    $category = ExpenseCategory::factory()->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->getKey(),
        'amount' => '500',
        'spent_at' => '2026-10-05',
    ]);

    expect($result->expense->account_id)->toBe(Account::default()->getKey());
});

test('the spending read per account adds up to the period, to the piastre', function () {
    $category = ExpenseCategory::factory()->create();

    $spend = fn (string $slug, float $amount) => Expense::factory()
        ->for_($category)
        ->of($amount)
        ->on('2026-10-05')
        ->create(['account_id' => Account::query()->where('slug', $slug)->value('id')]);

    $spend('bank', 1_200.33);
    $spend('bank', 800.17);
    $spend('cash', 450.50);
    $spend('wallet', 99.99);

    $range = DateRange::preset(DatePreset::ThisMonth);
    $breakdown = app(AnalyticsService::class)->patterns()->accounts($range);

    // The outgoing side of §10's balance: every expense in the period is
    // behind exactly one of these rows, which is what the NOT NULL column
    // buys and what makes the balance a sum rather than a sum plus a
    // caveat.
    expect($breakdown->total)->toBe(app(AnalyticsService::class)->sum($range))
        ->and($breakdown->slices)->toHaveCount(3)
        ->and($breakdown->slices->firstWhere('label', Account::query()->where('slug', 'bank')->value('name_ar'))->value)
        ->toBe('2000.50');

    // And the same figures laid out as a report, with a file behind it.
    $sheet = (new GroupedSheet($range, Grouping::Account))->sheet();
    $column = array_search('total', $sheet->keys(), true);

    expect(Money::sum(array_column($sheet->rows, $column)))->toBe($breakdown->total);
});

test('a switched-off account stays off the choices and keeps its spending', function () {
    $category = ExpenseCategory::factory()->create();
    $card = Account::query()->where('slug', 'card')->firstOrFail();

    $expense = Expense::factory()->for_($category)->of(300)->on('2026-10-05')
        ->create(['account_id' => $card->getKey()]);

    app(SetAccountActive::class)->handle($card, false);

    expect(Account::options())->not->toHaveKey($card->getKey())
        // Still offered to the drawer editing an expense that names it,
        // or saving the row would quietly move the money.
        ->and(Account::options($card))->toHaveKey($card->getKey())
        ->and($expense->fresh()->account_id)->toBe($card->getKey());
});

test('the default account and the last one standing cannot be switched off', function () {
    $cash = Account::default();

    expect(fn () => app(SetAccountActive::class)->handle($cash, false))
        ->toThrow(AccountException::class);

    // Everything but the bank switched off, and then the bank refuses.
    $bank = Account::query()->where('slug', 'bank')->firstOrFail();

    app(SetDefaultAccount::class)->handle($bank);

    foreach (Account::query()->whereKeyNot($bank->getKey())->get() as $account) {
        app(SetAccountActive::class)->handle($account, false);
    }

    expect(fn () => app(SetAccountActive::class)->handle($bank->fresh(), false))
        ->toThrow(AccountException::class)
        ->and(Account::query()->active()->count())->toBe(1);
});

test('moving the default moves it off the row that had it', function () {
    $instapay = Account::query()->where('slug', 'instapay')->firstOrFail();

    app(SetDefaultAccount::class)->handle($instapay);

    expect(Account::default()->is($instapay))->toBeTrue()
        ->and(Account::query()->where('is_default', true)->count())->toBe(1)
        // And the fallback is somewhere the system is allowed to use.
        ->and($instapay->fresh()->is_active)->toBeTrue();
});

test('an account with spending behind it is refused rather than deleted', function () {
    $category = ExpenseCategory::factory()->create();
    $wallet = Account::query()->where('slug', 'wallet')->firstOrFail();

    Expense::factory()->for_($category)->of(120)->on('2026-10-05')
        ->create(['account_id' => $wallet->getKey()]);

    expect(fn () => app(DeleteAccount::class)->handle($wallet))
        ->toThrow(AccountException::class)
        ->and(Account::query()->whereKey($wallet->getKey())->exists())->toBeTrue();

    // The default is refused whether or not anything was paid out of it.
    expect(fn () => app(DeleteAccount::class)->handle(Account::default()))
        ->toThrow(AccountException::class);

    // And one nothing ever came out of simply goes.
    $unused = Account::query()->where('slug', 'instapay')->firstOrFail();

    app(DeleteAccount::class)->handle($unused);

    expect(Account::query()->whereKey($unused->getKey())->exists())->toBeFalse();
});

test('an expense in the bin still holds its account against a delete', function () {
    /*
    | A row in the trash is money that did not leave, so it is left out of
    | every figure — but it is still pointing at the account, and
    | restoring it has to find the account there. The refusal counts the
    | deleted ones for that reason.
    */
    $category = ExpenseCategory::factory()->create();
    $instapay = Account::query()->where('slug', 'instapay')->firstOrFail();

    Expense::factory()->for_($category)->of(80)->on('2026-10-05')
        ->create(['account_id' => $instapay->getKey()])
        ->delete();

    expect(fn () => app(DeleteAccount::class)->handle($instapay))
        ->toThrow(AccountException::class);
});

test('the card on the settings screen says what each account has paid out', function () {
    $category = ExpenseCategory::factory()->create();
    $bank = Account::query()->where('slug', 'bank')->firstOrFail();

    Expense::factory()->for_($category)->of(2_500)->on('2026-10-05')
        ->create(['account_id' => $bank->getKey()]);

    Livewire::actingAs($this->manager)
        ->test(Accounts::class)
        ->assertSee($bank->name)
        ->assertSee(__('accounts.state.default'))
        ->assertSee(money(2_500))
        // An account nothing has come out of says so rather than showing
        // a zero that looks like a balance.
        ->assertSee(__('accounts.no_spending'));
});

test('the card adds an account, renames one and switches it off', function () {
    Livewire::actingAs($this->manager)
        ->test(Accounts::class)
        ->call('create')
        ->set('name_ar', 'بنك مصر')
        ->set('name_en', 'Banque Misr')
        ->set('type', AccountType::Bank->value)
        ->call('save')
        ->assertHasNoErrors();

    $added = Account::query()->where('name_en', 'Banque Misr')->sole();

    expect($added->slug)->toBe('banque-misr')
        ->and($added->type)->toBe(AccountType::Bank)
        ->and($added->is_active)->toBeTrue()
        // A new account does not get to declare itself the fallback.
        ->and($added->is_default)->toBeFalse();

    Livewire::actingAs($this->manager)
        ->test(Accounts::class)
        ->call('edit', $added->getKey())
        ->set('name_ar', 'بنك مصر — الحساب الجاري')
        ->call('save')
        ->assertHasNoErrors()
        ->call('toggle', $added->getKey());

    expect($added->fresh()->name_ar)->toBe('بنك مصر — الحساب الجاري')
        ->and($added->fresh()->is_active)->toBeFalse();
});

test('a backup carries the accounts, and one written before them lands on what is installed', function () {
    $category = ExpenseCategory::factory()->create();
    $added = Account::query()->create([
        'slug' => 'second-bank',
        'name_ar' => 'بنك ثانٍ',
        'name_en' => 'Second bank',
        'type' => AccountType::Bank,
        'sort_order' => 9,
    ]);

    Expense::factory()->for_($category)->of(700)->on('2026-10-05')
        ->create(['account_id' => $added->getKey()]);

    $document = json_decode(captureBackup(), true);

    expect($document['accounts'])->toHaveCount(6);

    $summary = app(Restore::class)->from($document);

    expect($summary->accounts)->toBe(6)
        // The bank the manager added is still the bank it was, which is
        // the whole reason the table is in the file.
        ->and(Expense::sole()->account->slug)->toBe('second-bank');

    /*
    | And a file from before P12.5: no accounts member at all, and a
    | payment method where the account id is. The installed list stands,
    | and each word lands on the account it became — the same mapping the
    | migration made.
    */
    $older = $document;
    unset($older['accounts']);

    foreach ($older['expenses'] as $index => $expense) {
        unset($older['expenses'][$index]['account_id']);

        $older['expenses'][$index]['payment_method'] = 'card';
    }

    $summary = app(Restore::class)->from($older);

    expect($summary->accounts)->toBe(0)
        ->and(Expense::sole()->account->slug)->toBe('card');

    // A method that named nowhere in particular goes to the default.
    $older['expenses'][0]['payment_method'] = 'other';

    app(Restore::class)->from($older);

    expect(Expense::sole()->account_id)->toBe(Account::default()->getKey());
});

/**
 * The backup document, as the file holds it.
 */
function captureBackup(): string
{
    $json = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$json) {
        $json .= $chunk;
    });

    return $json;
}
