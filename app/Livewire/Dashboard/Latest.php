<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The last ten expenses recorded, with the quick entry at the top of them.
 *
 * This is the one widget on the dashboard that is not a figure: it is the
 * ledger itself, ten rows deep, and it exists so that recording an expense
 * and seeing it recorded are the same glance. The quick entry above the
 * rows is the expenses table's own component (P6.5) in its row form, which
 * is why this table carries the expenses table's seven columns — the entry
 * lines up with what it writes into, in both places, because it is the
 * same row.
 *
 * It does not read the period filter, and that is deliberate. "Latest" is
 * not a question about a window; it is the last thing that happened, and a
 * widget whose period is its own identity keeps it (D-039). A filter here
 * would also take the ground out from under the one thing the task asks
 * this row to prove: an expense saved in the entry above has to appear in
 * the rows below it, whatever period the rest of the screen is reading.
 *
 * Newest spent first, and the newest recorded breaks a tie — so a quick
 * entry, which is dated today, is the first row the moment it is saved,
 * and the date column still reads downwards the way a date column should.
 */
class Latest extends Component
{
    /** How many rows the dashboard carries. */
    public const SIZE = 10;

    /**
     * An expense or a category changed under the table — including from
     * the quick entry inside it, which dispatches to the whole page.
     */
    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(CategoryTreeService $tree): View
    {
        $rows = Expense::query()->approved()
            // One query for the eight accounts rather than one per row.
            ->with('account')
            ->orderByDesc('spent_at')
            ->orderByDesc('id')
            ->limit(self::SIZE)
            ->get();

        return view('livewire.dashboard.latest', [
            'rows' => $rows,
            'labels' => $this->labels($rows, $tree->flat()->keyBy('id')),
            'size' => self::SIZE,
        ]);
    }

    /**
     * The category name and the branch above it, for each row.
     *
     * Two queries for the whole table and no third: the rows carry a
     * category id, the tree was read once, and the names come out of what
     * is already in hand rather than out of `$expense->category`.
     *
     * @param  Collection<int, Expense>  $rows
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return array<int, array{name: string, path: string}>
     */
    private function labels(Collection $rows, Collection $categories): array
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
            ];
        }

        return $labels;
    }
}
