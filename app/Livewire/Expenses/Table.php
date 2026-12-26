<?php

namespace App\Livewire\Expenses;

use App\Domain\Approvals\Actions\ApproveMovement;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Expenses\Actions\RestoreExpense;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Queries\ExpenseQuery;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Expenses\Services\LimitChecker;
use App\Domain\Organization\Models\Department;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Treasury\Models\Account;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\ExpensesSheet;
use App\Livewire\Concerns\ExportsData;
use App\Support\Format;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every recorded expense, narrowed down and read a page at a time.
 *
 * The one rule this screen is built around: the database does the work.
 * Filtering, sorting, counting and the total under the table are all SQL,
 * so the number of queries behind the screen — and the amount of memory
 * it takes — is the same for ten expenses as for ten thousand. Nothing is
 * filtered or added up in PHP after the fact, because that is exactly the
 * shape that passes a demo with a seeder and falls over on real data.
 * The acceptance criterion for P6.4 is 10,000 rows paged through without
 * dragging, and there is a test counting the queries at two sizes.
 *
 * The categories are the one exception, and deliberately: the whole tree
 * is read once per render as a lookup table, which is how a row can print
 * "Rent / Cairo office / Parking" without asking per row, and how the
 * filter list gets its indented names. The tree is a few dozen rows and
 * bounded by MAX_DEPTH — the expenses table is the one that grows.
 *
 * Every filter lives in the query string, so a narrowed table is a link
 * somebody can send: "the advances Hossam took in March" is a URL.
 *
 * What those filters mean in SQL is not decided here any more. The export
 * in P8.1 had to ask the same question — which expenses do these filters
 * allow — and two readers of one set of filters is how a screen comes to
 * say 312 rows while the file it hands you holds 400. ExpenseQuery owns
 * the answer; this screen owns the controls that produce it.
 */
class Table extends Component
{
    use ExportsData, WithPagination;

    /**
     * Row counts the reader may choose between.
     *
     * A closed list, and enforced rather than suggested: `perPage` arrives
     * from the query string, and the acceptance criterion is worth nothing
     * if ?perPage=100000 can ask for every row at once.
     *
     * @var list<int>
     */
    public const PER_PAGE = [25, 50, 100, 200];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'this_month')]
    public string $period = 'this_month';

    /**
     * The two ends of a custom period. Each one stands on its own: "since
     * March" and "up to March" are both questions people ask.
     */
    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $category = '';

    /**
     * Whether a category filter reaches the categories beneath it. On by
     * default: somebody filtering by "Rent" means the rent, not the small
     * part of it that was filed against the parent itself.
     */
    #[Url(except: true)]
    public bool $withChildren = true;

    /**
     * Which team's spending to read.
     *
     * Beside the category rather than inside it: the two answer different
     * questions, and the interesting readings are the ones that cross —
     * what the photography team spent on subscriptions.
     */
    #[Url(except: '')]
    public string $department = '';

    /**
     * Which account's spending to read: the safe, a bank, the wallet.
     *
     * This was the payment method until P12.5. The filter reads the same
     * way it always did and now answers a question it could not before —
     * everything that left the bank this month (D-077).
     */
    #[Url(except: '')]
    public string $account = '';

    #[Url(except: '')]
    public string $beneficiary = '';

    #[Url(except: '')]
    public string $amountFrom = '';

    #[Url(except: '')]
    public string $amountTo = '';

    /** Waiting for approval, or in the figures. */
    #[Url(except: '')]
    public string $status = '';

    #[Url(except: 'spent_at')]
    public string $sort = 'spent_at';

    #[Url(except: 'desc')]
    public string $direction = 'desc';

    #[Url(except: 25)]
    public int $perPage = 25;

    /**
     * The filters, as opposed to the reading controls.
     *
     * Changing any of them puts the reader back on page one, because page
     * four of the old result set is a different set of rows — and usually
     * no rows at all.
     *
     * @var list<string>
     */
    private const FILTERS = [
        'search', 'period', 'from', 'to', 'category', 'department',
        'withChildren', 'account', 'beneficiary', 'amountFrom', 'amountTo',
        'status', 'perPage',
    ];

    /**
     * The expense most recently deleted from this screen, while the way
     * back is still on offer.
     *
     * Not in the query string: an undo is about something that happened a
     * moment ago in this browser, and a link carrying one would offer to
     * restore a row somebody else deleted days ago.
     */
    public ?int $lastDeleted = null;

    /**
     * Something was written somewhere on the page.
     *
     * Re-rendering is the whole of the job — the page of rows, the footer
     * total, the beneficiary list and the empty state are all read fresh
     * on every render, so there is nothing here to update by hand.
     */
    #[On('expenses-changed')]
    public function expensesChanged(?int $expense = null): void
    {
        //
    }

    /**
     * An expense went to the trash: offer the way back.
     */
    #[On('expense-deleted')]
    public function deleted(int $expense): void
    {
        $this->lastDeleted = $expense;
    }

    /**
     * Bring the last deleted expense back.
     *
     * RestoreExpense re-reads the limits, because money counting again
     * can put a category back over its ceiling — and the row returns to
     * its old place as if it had never left.
     */
    public function restoreDeleted(RestoreExpense $action): void
    {
        $expense = $this->lastDeleted === null
            ? null
            : Expense::withTrashed()->find($this->lastDeleted);

        $this->lastDeleted = null;

        if ($expense === null || ! $expense->trashed()) {
            return;
        }

        // Undoing a delete is the same permission as the delete was, and
        // the same window: whoever could not have deleted this one has
        // nothing to undo (ExpensePolicy).
        $this->authorize('restore', $expense);

        try {
            $action->handle($expense);
        } catch (PeriodException $exception) {
            // The month was closed while the banner was still up.
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        // The banner that offered the undo is the thing that just went
        // away, so without this the screen answers the click with nothing.
        $this->dispatch('toast', message: __('expenses.messages.restored'), variant: 'success');
    }

    public function approve(int $expense, ApproveMovement $action): void
    {
        $model = Expense::findOrFail($expense);

        $this->authorize('approve', $model);

        try {
            $action->handle($model);
        } catch (PeriodException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('expenses-changed', expense: $model->getKey());
        $this->dispatch('toast', message: __('approvals.approved', [
            'amount' => money($model->amount, $model->currency),
        ]), variant: 'success');
    }

    public function dismissDeleted(): void
    {
        $this->lastDeleted = null;
    }

    public function updated(string $property): void
    {
        if (in_array($property, self::FILTERS, true)) {
            $this->resetPage();
        }
    }

    /**
     * Sort by a column, or turn around the column already sorted on.
     *
     * A header that is clicked for the first time opens the way that
     * column is usually read; clicking the one already in force reverses
     * it. Anything not in SORTS is ignored rather than passed through to
     * the query — the list is the allowlist.
     */
    public function sortBy(string $field): void
    {
        if (! array_key_exists($field, ExpenseQuery::SORTS)) {
            return;
        }

        if ($this->sort === $field) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $field;
            $this->direction = ExpenseQuery::SORTS[$field];
        }

        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->period = DatePreset::ThisMonth->value;
        $this->from = '';
        $this->to = '';
        $this->category = '';
        $this->department = '';
        $this->withChildren = true;
        $this->account = '';
        $this->beneficiary = '';
        $this->amountFrom = '';
        $this->amountTo = '';
        $this->status = '';

        $this->resetPage();
    }

    /**
     * Whether anything is narrowing the table down right now.
     */
    public function filtering(): bool
    {
        return $this->query()->narrowed();
    }

    /**
     * The filters in force, as something that can answer questions.
     *
     * Read fresh rather than kept: the properties are what the reader has
     * set, and this is what they mean.
     */
    public function query(): ExpenseQuery
    {
        return ExpenseQuery::read([
            'period' => $this->period,
            'from' => $this->from,
            'to' => $this->to,
            'search' => $this->search,
            'category' => $this->category,
            'department' => $this->department,
            'withChildren' => $this->withChildren,
            'account' => $this->account,
            'beneficiary' => $this->beneficiary,
            'amountFrom' => $this->amountFrom,
            'amountTo' => $this->amountTo,
            'status' => $this->status,
            'sort' => $this->sort,
            'direction' => $this->direction,
        ]);
    }

    /**
     * The table as a file — the approved rows, the same order, the same
     * total.
     */
    protected function exportBuilder(): SheetBuilder
    {
        return new ExpensesSheet($this->query()->reported());
    }

    public function render(CategoryTreeService $tree, LimitChecker $limits): View
    {
        // Read once, used three times: the path on each row, the names in
        // the filter list, and the branch a category filter expands to.
        $categories = $tree->flat()->keyBy('id');

        $rows = $this->page();

        return view('livewire.expenses.table', [
            'rows' => $rows,
            'labels' => $this->labels($categories, $rows, $limits->checkAll()),
            // The total under the table is the whole filtered result, not
            // the page on screen — that is the figure somebody filtering
            // by a beneficiary and a month is actually after.
            'total' => $this->sum(),
            'waiting' => $this->query()->waiting(),
            'statuses' => ApprovalStatus::options(),
            'categories' => $this->categoryOptions($categories),
            // One list for the filter and for the name on each row: nine
            // rows read once, which is what keeps a department on every
            // line from being a query per line.
            'departments' => $this->departmentOptions(),
            // Every account, switched-off ones included: a filter that
            // hid a closed bank account could not find the spending that
            // went out of it, which is the reason the row is still there.
            'accounts' => Account::query()->ordered()->get()
                ->mapWithKeys(fn (Account $account) => [$account->getKey() => $account->name])
                ->all(),
            'beneficiaries' => $this->beneficiaryOptions(),
            'periods' => $this->periodOptions(),
            'perPages' => $this->perPageOptions(),
            'custom' => $this->period === DatePreset::Custom->value,
            'filtering' => $this->filtering(),
            // Only read while an undo is on offer, which is why it is not
            // part of what the screen itself costs.
            'deleted' => $this->deletedNotice($categories),
            // An empty table and a filter that found nothing are two
            // different things to say, so the view is told which one this
            // is. Asked only when there is nothing on screen: on every
            // other render the page itself is the answer.
            'anyExpenses' => $rows->total() > 0 || Expense::query()->exists(),
        ]);
    }

    /**
     * The page of expenses on screen.
     *
     * @return LengthAwarePaginator<int, Expense>
     */
    private function page(): LengthAwarePaginator
    {
        return $this->query()->ordered()->paginate($this->rowsPerPage());
    }

    /**
     * What every matching expense adds up to, as an exact decimal string.
     *
     * The whole filtered result rather than the page on screen, summed by
     * the database — the footer of a filtered table is not the place to
     * start adding floats together.
     */
    private function sum(): string
    {
        return $this->query()->total();
    }

    private function rowsPerPage(): int
    {
        return in_array($this->perPage, self::PER_PAGE, true) ? $this->perPage : self::PER_PAGE[0];
    }

    /**
     * What the undo banner says, while there is one.
     *
     * The figure and the category rather than the description, because an
     * expense is often saved without one — and "an expense of 1,200 under
     * Parking" identifies the row either way. Read with withTrashed(): the
     * row is in the trash, which is exactly where it has to be read from.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return array{amount: string, currency: string, category: string}|null
     */
    private function deletedNotice(Collection $categories): ?array
    {
        $expense = $this->lastDeleted === null
            ? null
            : Expense::withTrashed()->find($this->lastDeleted);

        if ($expense === null || ! $expense->trashed()) {
            return null;
        }

        return [
            'amount' => $expense->amount,
            'currency' => (string) $expense->currency,
            'category' => $categories->get($expense->expense_category_id)?->name ?? '',
        ];
    }

    /**
     * What to print in the category column of each row: the category's own
     * name, the branch above it, and where it stands against its limit.
     *
     * All three are read out of what is already in hand, which is the
     * whole point — `$expense->category->name` would be a query per row,
     * the path above it a query per ancestor on top of that, and the limit
     * one more. The rows carry a category id and this carries the rest; the
     * tree and the limit reading are each asked for once per render,
     * however many rows there are.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @param  LengthAwarePaginator<int, Expense>  $rows
     * @param  Collection<int, LimitReport>  $reports
     * @return array<int, array{name: string, path: string, report: LimitReport|null}>
     */
    private function labels(Collection $categories, LengthAwarePaginator $rows, Collection $reports): array
    {
        $labels = [];

        foreach ($rows as $expense) {
            $id = $expense->expense_category_id;

            if (array_key_exists($id, $labels)) {
                continue;
            }

            $category = $categories->get($id);

            $labels[$id] = [
                'name' => $category?->name ?? '',
                'path' => $category === null ? '' : collect($category->ancestorIds())
                    ->map(fn (int $ancestor) => $categories->get($ancestor)?->name)
                    ->filter()
                    ->implode(' / '),
                // The badge the warning rule asks for wherever a category
                // is shown — only when there is something to warn about, so
                // a table of ordinary spending stays quiet.
                'report' => $reports->get($id)?->needsAttention() === true
                    ? $reports->get($id)
                    : null,
            ];
        }

        return $labels;
    }

    /**
     * The categories offered in the filter, indented by depth.
     *
     * Every one of them, active or not: a stopped category still holds the
     * spending it was charged, and that spending is what somebody filtering
     * by it is looking for.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return array<int, string>
     */
    private function categoryOptions(Collection $categories): array
    {
        return $categories
            ->mapWithKeys(fn (ExpenseCategory $category) => [
                $category->getKey() => str_repeat('— ', $category->depth).$category->name,
            ])
            ->all();
    }

    /**
     * The teams, in the order they are read in.
     *
     * All nine of them, whether or not they have spending in the period:
     * a filter that only offers the departments that spent something
     * cannot be used to find out that one spent nothing.
     *
     * @return array<int, string>
     */
    private function departmentOptions(): array
    {
        return Department::query()
            ->ordered()
            ->get()
            ->mapWithKeys(fn (Department $department) => [$department->getKey() => $department->name])
            ->all();
    }

    /**
     * The people and places money has actually gone to.
     *
     * Read off the indexed column rather than kept in a list somewhere:
     * the filter can only offer what the data holds, and it offers all of
     * it — a capped list would hide the beneficiary somebody is after
     * without saying so.
     *
     * @return array<string, string>
     */
    private function beneficiaryOptions(): array
    {
        return Expense::query()
            ->whereNotNull('beneficiary')
            ->where('beneficiary', '!=', '')
            ->distinct()
            ->orderBy('beneficiary')
            ->pluck('beneficiary')
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function periodOptions(): array
    {
        return collect(DatePreset::filters())
            ->reject(fn (DatePreset $preset) => $preset === DatePreset::Custom)
            ->push(DatePreset::AllTime)
            ->push(DatePreset::Custom)
            ->mapWithKeys(fn (DatePreset $preset) => [$preset->value => $preset->label()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function perPageOptions(): array
    {
        return collect(self::PER_PAGE)
            ->mapWithKeys(fn (int $size) => [$size => Format::number($size)])
            ->all();
    }
}
