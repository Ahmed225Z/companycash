<?php

namespace App\Livewire\Trash;

use App\Domain\Expenses\Actions\PurgeCategory;
use App\Domain\Expenses\Actions\PurgeExpense;
use App\Domain\Expenses\Actions\RestoreCategory;
use App\Domain\Expenses\Actions\RestoreExpense;
use App\Domain\Expenses\Exceptions\TrashException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\ActivityLogger;
use App\Support\Format;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Everything that was deleted, and the two ways out of here.
 *
 * Nothing on this screen is in play anywhere else in the system: a soft
 * delete is already invisible to every query behind every total, which is
 * what makes a trash screen safe to offer at all. What it adds is the
 * other direction — the row, who deleted it and when, and a way to put it
 * back or to end it.
 *
 * Two tabs, and the tab is a server decision rather than a JavaScript
 * one: each side has its own query, its own page and its own selection,
 * so only the side being read is asked for. That is also why the
 * selection empties whenever the tab or the search changes — a tick left
 * against a row that is no longer on screen is a row somebody is about to
 * erase without seeing it.
 *
 * The two refusals are the schema's, not this screen's. An expense
 * carries a file and nothing else, so it can always be erased, but it
 * cannot come back while the category it is filed under is still in here
 * — it would count towards a total nobody can see. A category is pointed
 * at by its spending and by its branch, so it can only be erased once
 * nothing points at it. Both are read a page at a time, up front, so the
 * button is already disabled with the reason beside it.
 */
class Bin extends Component
{
    use WithPagination;

    public const DIALOG = 'trash-purge';

    /** @var list<string> */
    public const TABS = ['expenses', 'categories'];

    public const PER_PAGE = 25;

    #[Url(except: 'expenses')]
    public string $tab = 'expenses';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * The rows ticked on the tab being read, as ids.
     *
     * @var array<int, int|string>
     */
    public array $selected = [];

    /**
     * What the open confirmation is about to erase.
     *
     * Settled when the dialog opens rather than when it is answered: the
     * sentence in the dialog counts these rows, and a count that could
     * still move between the question and the answer is not a question.
     *
     * @var array<int, int>
     */
    public array $purging = [];

    /**
     * The first of the two answers an erase needs.
     *
     * A dialog on its own is one click, and one click is how a row that
     * took a year to record stops existing. This is the other one.
     */
    public bool $acknowledged = false;

    public function updatedTab(): void
    {
        $this->tab = $this->tabName();
        $this->selected = [];
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    /**
     * Bring one row back where it belongs.
     */
    public function restore(int $id): void
    {
        $this->restoreMany([$id]);
    }

    /**
     * Bring back everything ticked.
     */
    public function restoreSelected(): void
    {
        $this->restoreMany($this->selected);
    }

    /**
     * Ask before erasing: one row, or everything ticked.
     */
    public function confirmPurge(?int $id = null): void
    {
        $ids = $id === null ? $this->selected : [$id];

        $this->purging = array_values(array_filter(
            array_map('intval', $ids),
            fn (int $candidate) => ! $this->blocked($candidate),
        ));

        $this->acknowledged = false;

        if ($this->purging === []) {
            return;
        }

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function cancelPurge(): void
    {
        $this->purging = [];
        $this->acknowledged = false;

        $this->dispatch('dialog-close', name: self::DIALOG);
    }

    /**
     * Erase, for good.
     *
     * The acknowledgement is read again here rather than trusted to the
     * disabled button: the button is a courtesy, this is the rule.
     */
    public function purge(PurgeExpense $expenses, PurgeCategory $categories): void
    {
        if (! $this->acknowledged || $this->purging === []) {
            return;
        }

        $erased = 0;
        $refused = null;

        foreach ($this->purging as $id) {
            try {
                $erased += $this->purgeOne((int) $id, $expenses, $categories) ? 1 : 0;
            } catch (TrashException $exception) {
                $refused ??= $exception->getMessage();
            }
        }

        $this->selected = array_values(array_diff(
            array_map('intval', $this->selected),
            $this->purging
        ));

        $this->purging = [];
        $this->acknowledged = false;

        $this->dispatch('dialog-close', name: self::DIALOG);

        $this->announce($erased, $refused, trans_choice('trash.messages.purged', $erased, [
            'count' => Format::number($erased),
        ]));
    }

    public function render(ActivityLogger $trail): View
    {
        $rows = $this->rows();

        return view('livewire.trash.bin', [
            'rows' => $rows,
            'meta' => $this->tabName() === 'expenses'
                ? $this->expenseMeta($rows, $trail)
                : $this->categoryMeta($rows, $trail),
            'tabs' => [
                'expenses' => __('common.expenses'),
                'categories' => __('common.categories'),
            ],
            'active' => $this->tabName(),
            // Only what is both ticked and on screen: the bar over the
            // table counts what its buttons would actually act on.
            'ticked' => $this->ticked($rows),
            'erasable' => $this->erasable($rows),
            'searching' => trim($this->search) !== '',
        ]);
    }

    /**
     * The page of deleted rows on screen, newest delete first.
     *
     * @return LengthAwarePaginator<int, Expense|ExpenseCategory>
     */
    private function rows(): LengthAwarePaginator
    {
        $query = $this->tabName() === 'expenses'
            ? $this->trashedExpenses()
            : $this->trashedCategories();

        return $query
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * @return Builder<Expense>
     */
    private function trashedExpenses(): Builder
    {
        $query = Expense::onlyTrashed();

        if (($like = $this->like()) !== null) {
            $query->where(fn (Builder $query) => $query
                ->where('title', 'like', $like)
                ->orWhere('reference', 'like', $like)
                ->orWhere('beneficiary', 'like', $like)
            );
        }

        return $query;
    }

    /**
     * @return Builder<ExpenseCategory>
     */
    private function trashedCategories(): Builder
    {
        $query = ExpenseCategory::onlyTrashed();

        if (($like = $this->like()) !== null) {
            $query->where(fn (Builder $query) => $query
                ->where('name_ar', 'like', $like)
                ->orWhere('name_en', 'like', $like)
                ->orWhere('code', 'like', $like)
            );
        }

        return $query;
    }

    /**
     * What to print beside each deleted expense, and which way out it has.
     *
     * Two questions for the whole page rather than two per row: which
     * categories these are filed under, and who deleted them. An expense
     * is never held back from being erased — only from coming back while
     * its category is still in here.
     *
     * @param  LengthAwarePaginator<int, Expense|ExpenseCategory>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function expenseMeta(LengthAwarePaginator $rows, ActivityLogger $trail): array
    {
        $categories = ExpenseCategory::withTrashed()
            ->whereIn('id', $rows->getCollection()->pluck('expense_category_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $names = $trail->deletedBy((new Expense)->getMorphClass(), $this->ids($rows));

        $meta = [];

        foreach ($rows as $expense) {
            $category = $categories->get($expense->expense_category_id);
            $trashed = $category !== null && $category->trashed();

            $meta[$expense->getKey()] = [
                'title' => $category?->name ?? '',
                'detail' => (string) $expense->title,
                'deleted_at' => $expense->deleted_at,
                'by' => $names[$expense->getKey()] ?? null,
                'restorable' => ! $trashed,
                'erasable' => true,
                'reasons' => $trashed ? ['category_trashed'] : [],
            ];
        }

        return $meta;
    }

    /**
     * The same for a page of deleted categories.
     *
     * The two questions that decide whether one can be erased are asked
     * for the page at once — how much spending still points at each, and
     * whether anything still hangs under it — and answered by the rule
     * the action itself uses, so the button and the action cannot come to
     * different conclusions.
     *
     * @param  LengthAwarePaginator<int, Expense|ExpenseCategory>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function categoryMeta(LengthAwarePaginator $rows, ActivityLogger $trail): array
    {
        $ids = $this->ids($rows);

        $spending = Expense::withTrashed()
            ->whereIn('expense_category_id', $ids)
            ->groupBy('expense_category_id')
            ->selectRaw('expense_category_id, count(*) as aggregate')
            ->pluck('aggregate', 'expense_category_id');

        $children = ExpenseCategory::withTrashed()
            ->whereIn('parent_id', $ids)
            ->groupBy('parent_id')
            ->selectRaw('parent_id, count(*) as aggregate')
            ->pluck('aggregate', 'parent_id');

        $parents = ExpenseCategory::withTrashed()
            ->whereIn('id', $rows->getCollection()->pluck('parent_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        $names = $trail->deletedBy((new ExpenseCategory)->getMorphClass(), $ids);

        $meta = [];

        foreach ($rows as $category) {
            $reasons = PurgeCategory::reasons(
                branch: (int) ($children[$category->getKey()] ?? 0),
                expenses: (int) ($spending[$category->getKey()] ?? 0),
            );

            $meta[$category->getKey()] = [
                'title' => $category->name,
                'detail' => $parents->get($category->parent_id)?->name ?? '',
                'deleted_at' => $category->deleted_at,
                'by' => $names[$category->getKey()] ?? null,
                'restorable' => true,
                'erasable' => $reasons === [],
                'reasons' => $reasons,
            ];
        }

        return $meta;
    }

    /**
     * Put rows back, one at a time, and say what happened.
     *
     * A refusal stops that row and nothing else: restoring twelve things
     * where one of them cannot come back brings back eleven and says why
     * the twelfth did not.
     *
     * @param  array<int, int|string>  $ids
     */
    private function restoreMany(array $ids): void
    {
        $restored = 0;
        $refused = null;

        foreach ($ids as $id) {
            try {
                $restored += $this->restoreOne((int) $id) ? 1 : 0;
            } catch (TrashException $exception) {
                $refused ??= $exception->getMessage();
            }
        }

        $this->selected = array_values(array_diff(
            array_map('intval', $this->selected),
            array_map('intval', $ids)
        ));

        $this->announce($restored, $refused, trans_choice('trash.messages.restored', $restored, [
            'count' => Format::number($restored),
        ]));
    }

    private function restoreOne(int $id): bool
    {
        if ($this->tabName() === 'expenses') {
            $expense = Expense::onlyTrashed()->find($id);

            if ($expense === null) {
                return false;
            }

            app(RestoreExpense::class)->handle($expense);

            return true;
        }

        $category = ExpenseCategory::onlyTrashed()->find($id);

        if ($category === null) {
            return false;
        }

        // With its branch: a category deleted together with what hung
        // under it comes back the same way, or it comes back hollow.
        app(RestoreCategory::class)->handle($category);

        return true;
    }

    private function purgeOne(int $id, PurgeExpense $expenses, PurgeCategory $categories): bool
    {
        if ($this->tabName() === 'expenses') {
            $expense = Expense::onlyTrashed()->find($id);

            if ($expense === null) {
                return false;
            }

            $expenses->handle($expense);

            return true;
        }

        $category = ExpenseCategory::onlyTrashed()->find($id);

        if ($category === null) {
            return false;
        }

        $categories->handle($category);

        return true;
    }

    /**
     * One sentence for what just happened, whichever way it went.
     */
    private function announce(int $count, ?string $refused, string $success): void
    {
        if ($count > 0) {
            $this->dispatch('toast', message: $success, variant: 'success');
        }

        if ($refused !== null) {
            $this->dispatch('toast', message: $refused, variant: 'danger');
        }

        // The totals, the warnings and the tree are all read again: money
        // that was out of the picture is back in it, or gone for good.
        $this->dispatch('expenses-changed');
        $this->dispatch('categories-changed');
    }

    /**
     * Whether this row is one the screen refuses to erase.
     */
    private function blocked(int $id): bool
    {
        if ($this->tabName() === 'expenses') {
            return false;
        }

        $category = ExpenseCategory::onlyTrashed()->find($id);

        return $category === null || app(PurgeCategory::class)->blockers($category) !== [];
    }

    /**
     * The ticked rows that are actually on screen.
     *
     * @param  LengthAwarePaginator<int, Expense|ExpenseCategory>  $rows
     * @return array<int, int>
     */
    private function ticked(LengthAwarePaginator $rows): array
    {
        return array_values(array_intersect(
            array_map('intval', $this->selected),
            $this->ids($rows)
        ));
    }

    /**
     * Of those, the ones an erase would actually take.
     *
     * @param  LengthAwarePaginator<int, Expense|ExpenseCategory>  $rows
     * @return array<int, int>
     */
    private function erasable(LengthAwarePaginator $rows): array
    {
        $ticked = $this->ticked($rows);

        if ($this->tabName() === 'expenses' || $ticked === []) {
            return $ticked;
        }

        $held = Expense::withTrashed()
            ->whereIn('expense_category_id', $ticked)
            ->distinct()
            ->pluck('expense_category_id')
            ->all();

        $parents = ExpenseCategory::withTrashed()
            ->whereIn('parent_id', $ticked)
            ->distinct()
            ->pluck('parent_id')
            ->all();

        return array_values(array_diff($ticked, $held, $parents));
    }

    /**
     * @param  LengthAwarePaginator<int, Expense|ExpenseCategory>  $rows
     * @return array<int, int>
     */
    private function ids(LengthAwarePaginator $rows): array
    {
        return array_map('intval', $rows->getCollection()->modelKeys());
    }

    /**
     * The search as a LIKE pattern, or null when nothing was typed.
     */
    private function like(): ?string
    {
        $needle = trim($this->search);

        return $needle === ''
            ? null
            : '%'.str_replace(['%', '_'], ['\%', '\_'], $needle).'%';
    }

    /**
     * The tab being read — never anything but one of the two, since it
     * arrives from the query string.
     */
    private function tabName(): string
    {
        return in_array($this->tab, self::TABS, true) ? $this->tab : self::TABS[0];
    }
}
