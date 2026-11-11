<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\Exceptions\TreeException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Support\AnalyticsCache;
use App\Support\Memo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Owns the shape of the category tree: who sits under whom, how deep, and
 * in what order.
 *
 * depth and path are derived columns. Nothing outside this service writes
 * them — place() and move() are the only ways in, so the two can never
 * drift from parent_id.
 */
class CategoryTreeService
{
    /**
     * The whole tree as roots carrying their children, ordered.
     *
     * Built from one query: a tree this shallow is cheaper to assemble in
     * PHP than to fetch level by level.
     *
     * @return Collection<int, ExpenseCategory>
     */
    public function tree(bool $onlyActive = false): Collection
    {
        /*
         * Assembled once per request. This list is the most-read thing in
         * the system -- the table labels its rows from it, both forms fill
         * their select from it, the quick-add box wants the active half of
         * it -- and five or six components on one page were each fetching
         * all of it (D-070). The key carries the generation number, so a
         * move or a rename rebuilds it rather than serving the old shape.
         */
        return Memo::once(
            AnalyticsCache::key('tree.'.($onlyActive ? 'active' : 'all')),
            function () use ($onlyActive) {
                $categories = $this->orderedQuery($onlyActive)->get();

                $byParent = $categories->groupBy('parent_id');

                foreach ($categories as $category) {
                    $category->setRelation('children', $byParent->get($category->getKey(), collect())->values());
                }

                return $byParent->get(null, collect())->values();
            },
        );
    }

    /**
     * The same tree flattened into reading order — parents immediately
     * followed by their children. What a select list or a table needs.
     *
     * @return Collection<int, ExpenseCategory>
     */
    public function flat(bool $onlyActive = false): Collection
    {
        return $this->flatten($this->tree($onlyActive));
    }

    /**
     * Put a category under a parent (or at the root) and bring its depth
     * and path — and those of everything beneath it — along with it.
     *
     * @throws TreeException
     */
    public function place(ExpenseCategory $category, ?ExpenseCategory $parent): ExpenseCategory
    {
        $this->guard($category, $parent);

        $oldBranch = $category->exists ? $category->branch_path : null;
        $oldDepth = $category->depth;

        $category->parent_id = $parent?->getKey();
        $category->depth = $parent === null ? 0 : $parent->depth + 1;
        $category->path = $parent === null ? '' : $parent->branch_path;

        DB::transaction(function () use ($category, $oldBranch, $oldDepth): void {
            $category->save();

            if ($oldBranch !== null && $oldBranch !== $category->branch_path) {
                $this->rebase($category, $oldBranch, $category->depth - $oldDepth);
            }
        });

        return $category;
    }

    /**
     * @throws TreeException
     */
    public function move(ExpenseCategory $category, ?ExpenseCategory $parent): ExpenseCategory
    {
        return $this->place($category, $parent);
    }

    /**
     * Apply a new order to a set of siblings, in the order given.
     *
     * @param  list<int>  $orderedIds
     *
     * @throws TreeException
     */
    public function reorder(array $orderedIds): void
    {
        if ($orderedIds === []) {
            return;
        }

        $categories = ExpenseCategory::query()->findMany($orderedIds);

        if ($categories->pluck('parent_id')->unique()->count() > 1) {
            throw TreeException::foreignSibling();
        }

        DB::transaction(function () use ($orderedIds, $categories): void {
            foreach ($orderedIds as $position => $id) {
                $categories->firstWhere('id', $id)?->forceFill(['sort_order' => $position])->save();
            }
        });
    }

    /**
     * Recompute depth and path for the whole tree from parent_id alone.
     *
     * A repair tool: imports and hand-edited rows can leave the derived
     * columns behind, and this brings them back without touching parentage.
     */
    public function rebuild(): int
    {
        $categories = ExpenseCategory::withTrashed()->get();
        $byParent = $categories->groupBy('parent_id');
        $touched = 0;

        $walk = function (?int $parentId, int $depth, string $path) use (&$walk, $byParent, &$touched): void {
            foreach ($byParent->get($parentId, collect()) as $category) {
                if ($category->depth !== $depth || $category->path !== $path) {
                    $category->forceFill(['depth' => $depth, 'path' => $path])->save();
                    $touched++;
                }

                $walk($category->getKey(), $depth + 1, $path === '' ? (string) $category->getKey() : $path.'/'.$category->getKey());
            }
        };

        DB::transaction(fn () => $walk(null, 0, ''));

        return $touched;
    }

    /**
     * Refuse any move that would break the tree, before anything is saved.
     *
     * @throws TreeException
     */
    private function guard(ExpenseCategory $category, ?ExpenseCategory $parent): void
    {
        if ($parent === null) {
            return;
        }

        if ($category->exists && $parent->is($category)) {
            throw TreeException::selfParent($category);
        }

        if ($category->exists && $this->isDescendant($parent, $category)) {
            throw TreeException::cycle($category, $parent);
        }

        $newDepth = $parent->depth + 1;

        if ($newDepth > ExpenseCategory::MAX_DEPTH) {
            throw TreeException::tooDeep(ExpenseCategory::MAX_DEPTH);
        }

        // A category carries its own branch with it: the deepest leaf below
        // it has to fit under the limit too.
        if ($newDepth + $this->subtreeHeight($category) > ExpenseCategory::MAX_DEPTH) {
            throw TreeException::subtreeTooDeep($category, ExpenseCategory::MAX_DEPTH);
        }
    }

    private function isDescendant(ExpenseCategory $candidate, ExpenseCategory $ancestor): bool
    {
        $branch = $ancestor->branch_path;

        return $candidate->path === $branch || str_starts_with($candidate->path, $branch.'/');
    }

    /**
     * How many levels live below this category — 0 when it is a leaf.
     */
    private function subtreeHeight(ExpenseCategory $category): int
    {
        if (! $category->exists) {
            return 0;
        }

        $deepest = $category->descendants()->max('depth');

        return $deepest === null ? 0 : (int) $deepest - $category->depth;
    }

    /**
     * Shift a moved category's descendants onto its new branch.
     *
     * The rows are rewritten in PHP rather than with a SQL prefix replace:
     * path "1/5" is a substring of "11/5", so a REPLACE() would corrupt
     * unrelated branches, and these trees are three levels deep at most.
     */
    private function rebase(ExpenseCategory $category, string $oldBranch, int $depthShift): void
    {
        $newBranch = $category->branch_path;

        $descendants = ExpenseCategory::withTrashed()
            ->where(fn ($query) => $query
                ->where('path', $oldBranch)
                ->orWhere('path', 'like', $oldBranch.'/%')
            )
            ->get();

        foreach ($descendants as $descendant) {
            $descendant->forceFill([
                'path' => $newBranch.substr($descendant->path, strlen($oldBranch)),
                'depth' => $descendant->depth + $depthShift,
            ])->save();
        }
    }

    private function orderedQuery(bool $onlyActive)
    {
        $query = ExpenseCategory::query()->ordered();

        return $onlyActive ? $query->active() : $query;
    }

    /**
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return Collection<int, ExpenseCategory>
     */
    private function flatten(Collection $categories): Collection
    {
        return $categories->flatMap(fn (ExpenseCategory $category) => [
            $category,
            ...$this->flatten($category->children ?? collect()),
        ]);
    }
}
