<?php

namespace App\Livewire\Expenses;

use App\Domain\Expenses\Actions\RestoreExpense;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\PaymentMethod;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Expenses\Services\LimitChecker;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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
 */
class Table extends Component
{
    use WithPagination;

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

    /**
     * The columns that can be sorted on, and which way each one opens.
     *
     * Dates and money open at their largest — the newest expense and the
     * biggest one are what a reader clicking those headers is after. Text
     * opens alphabetically.
     *
     * @var array<string, string>
     */
    public const SORTS = [
        'spent_at' => 'desc',
        'category' => 'asc',
        'title' => 'asc',
        'beneficiary' => 'asc',
        'payment_method' => 'asc',
        'amount' => 'desc',
    ];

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

    #[Url(except: '')]
    public string $method = '';

    #[Url(except: '')]
    public string $beneficiary = '';

    #[Url(except: '')]
    public string $amountFrom = '';

    #[Url(except: '')]
    public string $amountTo = '';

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
        'search', 'period', 'from', 'to', 'category',
        'withChildren', 'method', 'beneficiary', 'amountFrom', 'amountTo',
        'perPage',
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

        $action->handle($expense);

        // The banner that offered the undo is the thing that just went
        // away, so without this the screen answers the click with nothing.
        $this->dispatch('toast', message: __('expenses.messages.restored'), variant: 'success');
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
        if (! array_key_exists($field, self::SORTS)) {
            return;
        }

        if ($this->sort === $field) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $field;
            $this->direction = self::SORTS[$field];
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
        $this->withChildren = true;
        $this->method = '';
        $this->beneficiary = '';
        $this->amountFrom = '';
        $this->amountTo = '';

        $this->resetPage();
    }

    /**
     * Whether anything is narrowing the table down right now.
     *
     * The period is not counted: there is always one in force, and the
     * default month is not something a reader needs offering to clear.
     */
    public function filtering(): bool
    {
        return trim($this->search) !== ''
            || $this->category !== ''
            || $this->method !== ''
            || $this->beneficiary !== ''
            || trim($this->amountFrom) !== ''
            || trim($this->amountTo) !== ''
            || ($this->period === DatePreset::Custom->value && ($this->from !== '' || $this->to !== ''));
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
            'categories' => $this->categoryOptions($categories),
            'methods' => PaymentMethod::options(),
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
        return $this->sorted($this->filtered())->paginate($this->rowsPerPage());
    }

    /**
     * What every matching expense adds up to, as an exact decimal string.
     *
     * Summed by the database and carried through Money like every other
     * figure in the system — the footer of a filtered table is not the
     * place to start adding floats together.
     */
    private function sum(): string
    {
        return Money::of($this->filtered()->sum('amount'));
    }

    /**
     * Every expense the filters in force allow, unordered.
     *
     * @return Builder<Expense>
     */
    private function filtered(): Builder
    {
        [$start, $end] = $this->bounds();

        $query = Expense::query();

        if ($start !== null) {
            $query->where('spent_at', '>=', $start);
        }

        if ($end !== null) {
            $query->where('spent_at', '<=', $end);
        }

        if ($this->categoryId() !== null) {
            $this->withChildren
                ? $query->forCategoryTree($this->categoryId())
                : $query->forCategory($this->categoryId());
        }

        if ($this->method !== '' && PaymentMethod::tryFrom($this->method) !== null) {
            $query->where('payment_method', $this->method);
        }

        if ($this->beneficiary !== '') {
            $query->forBeneficiary($this->beneficiary);
        }

        if (($floor = $this->amount($this->amountFrom)) !== null) {
            $query->where('amount', '>=', $floor);
        }

        if (($ceiling = $this->amount($this->amountTo)) !== null) {
            $query->where('amount', '<=', $ceiling);
        }

        if (($needle = trim($this->search)) !== '') {
            /*
             * The three free-text columns on an expense. Written as a
             * nested group so it cannot swallow the filters around it —
             * an OR loose among ANDs matches rows nobody asked for.
             */
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $needle).'%';

            $query->where(fn (Builder $query) => $query
                ->where('title', 'like', $like)
                ->orWhere('reference', 'like', $like)
                ->orWhere('beneficiary', 'like', $like)
            );
        }

        return $query;
    }

    /**
     * The same query, in the order the reader asked for.
     *
     * Sorting by category means sorting by its name in the language being
     * read, which is one join — the only one on this screen. Every sort
     * ends with the id so that rows sharing a date or an amount keep a
     * stable order from page to page instead of drifting between queries.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    private function sorted(Builder $query): Builder
    {
        $direction = $this->direction === 'asc' ? 'asc' : 'desc';

        if ($this->sortField() === 'category') {
            return $query
                ->select('expenses.*')
                ->leftJoin(
                    'expense_categories',
                    'expense_categories.id',
                    '=',
                    'expenses.expense_category_id'
                )
                ->orderBy(
                    app()->getLocale() === 'ar'
                        ? 'expense_categories.name_ar'
                        : 'expense_categories.name_en',
                    $direction
                )
                ->orderBy('expenses.id', 'desc');
        }

        return $query
            ->orderBy($this->sortField(), $direction)
            ->orderBy('id', 'desc');
    }

    /**
     * The column being sorted on — never anything but one of SORTS, since
     * it arrives from the query string.
     */
    private function sortField(): string
    {
        return array_key_exists($this->sort, self::SORTS) ? $this->sort : 'spent_at';
    }

    private function rowsPerPage(): int
    {
        return in_array($this->perPage, self::PER_PAGE, true) ? $this->perPage : self::PER_PAGE[0];
    }

    /**
     * The period on screen, as two dates or as open ends.
     *
     * A preset answers both ends at once. A custom period answers the
     * ends it was given and leaves the other open, so one date is a
     * filter in its own right rather than half of a broken one.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function bounds(): array
    {
        if ($this->period === DatePreset::Custom->value) {
            return [$this->day($this->from), $this->day($this->to)];
        }

        $range = (DatePreset::tryFrom($this->period) ?? DatePreset::ThisMonth)->range();

        return [$range->start?->toDateString(), $range->end?->toDateString()];
    }

    /**
     * A date typed into the query string, or null if it is not one.
     */
    private function day(string $value): ?string
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * An amount typed into a filter box, or null if it is not a number.
     */
    private function amount(string $value): ?string
    {
        $value = trim($value);

        return is_numeric($value) ? Money::of($value) : null;
    }

    private function categoryId(): ?int
    {
        return $this->category === '' || ! ctype_digit($this->category)
            ? null
            : (int) $this->category;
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
