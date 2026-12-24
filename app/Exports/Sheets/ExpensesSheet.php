<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Queries\ExpenseQuery;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Organization\Models\Department;
use App\Domain\Treasury\Models\Account;
use App\Exports\CategoryNames;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Support\Money;

/**
 * The expenses table, as a file.
 *
 * It holds the filters and nothing else, so the same object can be sent
 * to a worker and read there. Which expenses those filters allow is
 * ExpenseQuery's answer, the same one the table on screen gets — which is
 * what makes "export what I am looking at" true rather than nearly true.
 *
 * The rows are read in batches. The inline path never sees more than the
 * queue threshold, but the worker may be writing a hundred thousand of
 * them, and the difference between `get()` and `lazy()` there is the
 * difference between a file and an exhausted memory limit.
 */
final readonly class ExpensesSheet implements SheetBuilder
{
    use WritesTotals;

    public function __construct(public ExpenseQuery $query) {}

    public function rowCount(): int
    {
        return $this->query->count();
    }

    public function sheet(): Sheet
    {
        $names = CategoryNames::read(app(CategoryTreeService::class));
        // Nine rows, read once for the whole file: a name per line
        // would be a query per line, and this file may hold a hundred
        // thousand of them.
        $departments = Department::query()
            ->get()
            ->mapWithKeys(fn (Department $department) => [$department->getKey() => $department->name]);

        // And the accounts the same way, for the same reason: reaching
        // for the relation inside the loop below would cost one query per
        // line of the file.
        $accounts = Account::query()
            ->get()
            ->mapWithKeys(fn (Account $account) => [$account->getKey() => $account->name]);

        $rows = [];

        foreach ($this->query->ordered()->lazy(500) as $expense) {
            /** @var Expense $expense */
            $rows[] = [
                $expense->spent_at->toDateString(),
                $names->path($expense->expense_category_id),
                (string) ($departments[$expense->department_id] ?? ''),
                (string) $expense->title,
                (string) $expense->beneficiary,
                (string) ($accounts[$expense->account_id] ?? ''),
                (string) $expense->reference,
                Money::of($expense->amount),
                (string) $expense->currency,
                (string) $expense->notes,
            ];
        }

        return new Sheet(
            dataset: Dataset::Expenses,
            name: Dataset::Expenses->label(),
            fileName: Dataset::Expenses->stem($this->query->range->key()),
            columns: $this->columns(),
            rows: $rows,
            // Summed by the database rather than by adding the column up
            // in PHP: the figure in the file has to be the figure under
            // the table, to the piastre.
            totals: $this->sumRow($this->columns(), count($rows), [
                'amount' => $this->query->total(),
            ]),
        );
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::date('spent_at', __('expenses.fields.spent_at')),
            Column::text('category', __('expenses.fields.category')),
            Column::text('department', __('expenses.fields.department')),
            Column::text('title', __('expenses.fields.title')),
            Column::text('beneficiary', __('expenses.fields.beneficiary')),
            Column::text('account', __('expenses.fields.account')),
            Column::text('reference', __('expenses.fields.reference')),
            Column::money('amount', __('expenses.fields.amount')),
            Column::text('currency', __('expenses.fields.currency')),
            Column::text('notes', __('expenses.fields.notes')),
        ];
    }
}
