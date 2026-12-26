<?php

namespace App\Livewire\Expenses;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Periods\Exceptions\PeriodException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Three fields and a button: a category, an amount, a date.
 *
 * The task this screen is measured against is "record an expense in as
 * little time as possible", and most expenses are a figure against a
 * category on a day. Everything else on an expense is worth having and
 * none of it is worth stopping for, so this is the whole of the entry and
 * the drawer is where the rest is filled in — by editing the row, or by
 * the link beside the button that opens the full form with what has been
 * typed already carried over.
 *
 * It appears twice: as a row inside the expenses table, aligned with the
 * columns it writes into, and as a card on the dashboard. `row` is which
 * one, and it is the only difference between them — one component, so a
 * change to what a quick entry means cannot reach one place and not the
 * other.
 *
 * The category is a native select here rather than the drawer's search:
 * inside a table row there is no room for a list, and on a phone the
 * native control is the one that works.
 */
class QuickAdd extends Component
{
    /** Whether this instance draws itself as a table row. */
    public bool $row = false;

    public ?string $expense_category_id = null;

    public ?string $amount = null;

    public string $spent_at = '';

    public function mount(): void
    {
        // Today, because that is when the receipt in somebody's hand is
        // from. Changing it leaves it changed for the next entry.
        $this->spent_at = today()->toDateString();
    }

    /**
     * Keep the row in step with a save made anywhere else.
     *
     * A category added while this sits on the dashboard should be in the
     * list without a reload; the body is empty because re-rendering is
     * the whole of the job.
     */
    #[On('categories-changed')]
    public function categoriesChanged(): void
    {
        //
    }

    public function add(CreateExpense $create): void
    {
        $this->authorize('create', Expense::class);

        $this->normalise();

        $data = $this->validate();

        try {
            $result = $create->handle($data);
        } catch (PeriodException $exception) {
            // Three fields and no reason among them: a closed month is
            // the drawer's to write in, one link away.
            $this->addError('spent_at', $exception->needsReason
                ? __('periods.errors.use_full_form')
                : $exception->getMessage());

            return;
        } catch (ExpenseException $exception) {
            $this->addError('amount', $exception->getMessage());

            return;
        }

        // The figure is the only thing that belongs to the expense just
        // saved; the category and the day are what the next one in the
        // stack most likely shares with it.
        $this->amount = null;

        $this->dispatch('expenses-changed', expense: $result->expense->getKey());
        $this->dispatch('toast', message: __($result->expense->status === ApprovalStatus::Draft
            ? 'expenses.messages.waiting'
            : 'expenses.quick.done'), variant: 'success');
    }

    /**
     * Carry on in the drawer, with what has been typed so far.
     */
    public function expand(): void
    {
        $this->dispatch(
            'expense-create',
            category: $this->expense_category_id === null ? null : (int) $this->expense_category_id,
            date: $this->spent_at,
        );
    }

    /**
     * Two views rather than one with a condition in it: a Livewire
     * component's root has to be the first element in its output, and a
     * Blade conditional puts a marker comment in front of it.
     */
    public function render(CategoryTreeService $tree): View
    {
        return view($this->row
            ? 'livewire.expenses.quick-add-row'
            : 'livewire.expenses.quick-add-card', [
                // Active categories only: a quick entry is a new expense, and
                // a stopped category is one nothing new should go against.
                // Nor a system category: those hold what the receivables
                // and the capital screens post, and a cost somebody paid
                // out of capital is an ordinary expense with the box
                // ticked, not a row filed in the system band (P12.4).
                'categories' => $tree->flat(onlyActive: true)
                    ->reject(fn (ExpenseCategory $category) => $category->is_system)
                    ->mapWithKeys(fn (ExpenseCategory $category) => [
                        $category->getKey() => str_repeat('— ', $category->depth).$category->name,
                    ])
                    ->all(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->whereNull('deleted_at')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'spent_at' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('validation.attributes');
    }

    private function normalise(): void
    {
        foreach (['expense_category_id', 'amount'] as $field) {
            if (is_string($this->{$field}) && trim($this->{$field}) === '') {
                $this->{$field} = null;
            }
        }
    }
}
