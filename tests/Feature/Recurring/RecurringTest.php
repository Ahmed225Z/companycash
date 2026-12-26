<?php

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Recurring\Actions\RunRecurring;
use App\Domain\Recurring\Actions\SaveTemplate;
use App\Domain\Recurring\Models\RecurringTemplate;
use App\Livewire\Expenses\Form;
use App\Livewire\Recurring\Templates;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| P14.10 — what comes round by itself (§3-8, §7).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    app()->setLocale('ar');
    $this->actingAs(User::factory()->manager()->create());
});

/**
 * @param  array<string, mixed>  $more
 */
function template(array $more = []): RecurringTemplate
{
    return app(SaveTemplate::class)->handle($more + [
        'kind' => 'expense', 'frequency' => 'monthly', 'title' => 'إيجار المكتب', 'amount' => '15000',
        'currency' => 'EGP', 'expense_category_id' => ExpenseCategory::factory()->create()->getKey(),
        'next_on' => '2026-12-01', 'is_active' => true,
    ]);
}

test('the rent arrives on its day as a draft, once, and is not in the figures', function () {
    $template = template();

    $this->artisan('recurring:run')->assertSuccessful();
    $this->artisan('recurring:run')->assertSuccessful();

    $expense = Expense::query()->sole();

    expect($expense->status)->toBe(ApprovalStatus::Draft)
        ->and($expense->spent_at->toDateString())->toBe('2026-12-01')
        ->and(Expense::query()->approved()->count())->toBe(0)
        ->and($template->refresh()->next_on->toDateString())->toBe('2027-01-01');
});

test('a draft the template raised is corrected like any other expense', function () {
    template();
    app(RunRecurring::class)->handle();
    $expense = Expense::query()->sole();

    Livewire::test(Form::class)
        ->call('edit', $expense->getKey())
        ->set('amount', '15500')
        ->call('save')
        ->assertHasNoErrors();

    expect((string) $expense->refresh()->amount)->toBe('15500.00');
});

test('a rent due on the thirty-first is due on the last day of a shorter month, and on the thirty-first again', function () {
    $template = template(['next_on' => '2026-10-31']);

    app(RunRecurring::class)->handle();

    expect(Expense::query()->orderBy('spent_at')->get()->map(fn ($expense) => $expense->spent_at->toDateString())->all())
        ->toBe(['2026-10-31', '2026-11-30'])
        ->and($template->refresh()->next_on->toDateString())->toBe('2026-12-31');
});

test('a client\'s package arrives as a receivable', function () {
    $client = Client::factory()->create();
    template(['kind' => 'receivable', 'title' => 'باقة سوشيال', 'client_id' => $client->getKey()]);

    app(RunRecurring::class)->handle();

    expect(Receivable::query()->sole()->client_id)->toBe($client->getKey())
        ->and(Expense::query()->count())->toBe(0);
});

test('one that has ended or was switched off raises nothing', function () {
    template(['ends_on' => '2026-11-30']);
    template(['is_active' => false]);

    expect(app(RunRecurring::class)->handle()['raised'])->toBe(0);
});

test('one that cannot run does not stop the others', function () {
    template(['kind' => 'receivable', 'title' => 'باقة بالدولار', 'currency' => 'USD', 'client_id' => Client::factory()->create()->getKey()]);
    template();

    $result = app(RunRecurring::class)->handle();

    expect($result['raised'])->toBe(1)->and(array_keys($result['failed']))->toBe(['باقة بالدولار']);
});

test('the screen saves one, edits it and deletes it', function () {
    $category = ExpenseCategory::factory()->create();

    Livewire::test(Templates::class)
        ->call('create')
        ->set('title', 'اشتراك الاستضافة')
        ->set('amount', '900')
        ->call('save')
        ->assertHasErrors('expense_category_id')
        ->set('expense_category_id', (string) $category->getKey())
        ->set('next_on', '2027-01-05')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('اشتراك الاستضافة');

    $template = RecurringTemplate::query()->sole();

    Livewire::test(Templates::class)
        ->call('edit', $template->getKey())
        ->assertSet('title', 'اشتراك الاستضافة')
        ->call('remove', $template->getKey());

    expect(RecurringTemplate::query()->count())->toBe(0);
});
