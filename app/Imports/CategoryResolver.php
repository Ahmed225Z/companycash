<?php

namespace App\Imports;

use App\Domain\Expenses\Actions\CreateCategory;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Exports\CategoryNames;
use Illuminate\Support\Collection;

/**
 * `السلف > أحمد أشرف`, turned into the category it names.
 *
 * The separator is the one the exports already write (`CategoryNames`),
 * so a path that came out of this system goes back into it unchanged, and
 * the convention a reader has to be taught is the convention they have
 * already seen in their own exported file.
 *
 * Three ways a path resolves, in this order, and the order is the whole
 * of the design:
 *
 *  1. walked, parent by parent. `السلف > أحمد أشرف` means Ahmed under
 *     Advances and nothing else — a second Ahmed somewhere else in the
 *     tree is a different category and the path says which;
 *  2. a single name, matched against the roots first, then against the
 *     codes, then against the whole tree — but only when exactly one
 *     category answers to it. A file whose category column is just
 *     `أحمد أشرف` is a real file, and the one thing worse than refusing
 *     it is filing the money under whichever of two Ahmeds was found
 *     first, so two matches is an error naming the ambiguity;
 *  3. created, if the reader allowed it.
 *
 * What is created is created **through `CreateCategory`**, never
 * inserted: the slug, `depth`, `path`, the order and the activity line
 * are the tree service's and the action's to write, and an importer with
 * its own copy of that logic would be a second owner of the tree
 * (D-059).
 *
 * In a dry run nothing is created at all. A path whose tail is missing
 * resolves to null — "this will exist" — and is counted, so the preview
 * can say how many new categories the import is about to add before it
 * adds any of them.
 */
final class CategoryResolver
{
    /** What a path is written with. One convention, shared with the exports. */
    public const SEPARATOR = CategoryNames::SEPARATOR;

    /** The other arrow people type. Everything else is part of a name. */
    private const SEPARATORS = ['>', '»'];

    /** @var Collection<int, ExpenseCategory> */
    private Collection $categories;

    /**
     * Children by parent and name: `parentId|name` => id, with `0` for
     * the roots.
     *
     * @var array<string, int>
     */
    private array $children = [];

    /**
     * Every name in the tree and who answers to it, for a path of one
     * segment.
     *
     * @var array<string, list<int>>
     */
    private array $anywhere = [];

    /** @var array<string, int> */
    private array $codes = [];

    /** Paths a dry run would create, by their comparable form. */
    private array $planned = [];

    /** @var list<string> */
    private array $createdPaths = [];

    public function __construct(
        private readonly CategoryTreeService $tree,
        private readonly CreateCategory $create,
    ) {
        $this->categories = collect();
    }

    /**
     * Read the tree once, however many rows are coming.
     *
     * The same reason `CategoryNames` reads it once on the way out: the
     * tree is a few dozen rows bounded by MAX_DEPTH, and a lookup per row
     * on a file of ten thousand rows is ten thousand queries.
     */
    public function load(): self
    {
        $this->categories = $this->tree->flat()->keyBy('id');

        $this->children = [];
        $this->anywhere = [];
        $this->codes = [];

        foreach ($this->categories as $category) {
            $this->index($category);
        }

        return $this;
    }

    /**
     * The id this path names, or null when it does not exist yet and the
     * import has been allowed to create it.
     *
     * @throws RowProblem
     */
    public function resolve(string $path, bool $createMissing, bool $write): ?int
    {
        $segments = $this->segments($path);

        if ($segments === []) {
            throw RowProblem::because(__('imports.errors.missing', ['field' => Field::Category->label()]));
        }

        if (count($segments) > ExpenseCategory::MAX_DEPTH + 1) {
            throw RowProblem::tooDeep($path, ExpenseCategory::MAX_DEPTH + 1);
        }

        if (count($segments) === 1) {
            $only = $this->single($segments[0]);

            if ($only !== null) {
                return $only;
            }
        }

        return $this->walk($segments, $createMissing, $write);
    }

    /**
     * How many categories were actually created.
     */
    public function created(): int
    {
        return count($this->createdPaths);
    }

    /**
     * How many a dry run says would be.
     */
    public function plannedCount(): int
    {
        return count($this->planned);
    }

    /**
     * The new paths themselves, for the line on the preview that names a
     * few of them: a reader who sees "4 new categories" wants to know
     * which four before agreeing to them.
     *
     * @return list<string>
     */
    public function newPaths(): array
    {
        return $this->planned === []
            ? $this->createdPaths
            : array_values($this->planned);
    }

    /**
     * Walk the path, creating what is missing if that is allowed.
     *
     * @param  list<string>  $segments
     *
     * @throws RowProblem
     */
    private function walk(array $segments, bool $createMissing, bool $write): ?int
    {
        $parent = null;
        $walked = [];

        foreach ($segments as $segment) {
            $walked[] = $segment;

            $id = $this->child($parent, $segment);

            if ($id !== null) {
                $parent = $id;

                continue;
            }

            if (! $createMissing) {
                throw RowProblem::unknownCategory(implode(self::SEPARATOR, $walked));
            }

            if (! $write) {
                // Nothing is created in a dry run, so nothing below this
                // point exists to be walked either: the whole tail is new
                // and is counted as one path.
                $this->plan(implode(self::SEPARATOR, $segments));

                return null;
            }

            $parent = $this->make($segment, $parent, implode(self::SEPARATOR, $walked));
        }

        return $parent;
    }

    /**
     * A path of one segment, against the roots, the codes and then the
     * whole tree.
     *
     * @throws RowProblem
     */
    private function single(string $segment): ?int
    {
        $root = $this->child(null, $segment);

        if ($root !== null) {
            return $root;
        }

        $key = Value::key($segment);

        if (isset($this->codes[$key])) {
            return $this->codes[$key];
        }

        $matches = $this->anywhere[$key] ?? [];

        if (count($matches) > 1) {
            throw RowProblem::ambiguousCategory($segment);
        }

        return $matches[0] ?? null;
    }

    private function child(?int $parent, string $name): ?int
    {
        return $this->children[($parent ?? 0).'|'.Value::key($name)] ?? null;
    }

    /**
     * Create one category under a parent and take it into the lookup, so
     * the next row that names it finds it instead of creating it twice.
     */
    private function make(string $name, ?int $parent, string $path): int
    {
        // The file gives a name and never says which language it is in,
        // and neither name column is nullable. So the one name goes in
        // both: a category that shows its Arabic name on the English
        // screen is honest about what the file said, where a blank there
        // would be a category with no name at all. Whoever imported it
        // can write the other name on the categories screen — and the
        // slug, the placement and the activity line are the action's, not
        // this class's (D-059).
        $category = $this->create->handle(
            ['name_ar' => $name, 'name_en' => $name],
            $parent === null ? null : $this->categories->get($parent),
        );

        $this->categories->put($category->id, $category);
        $this->index($category);

        $this->createdPaths[] = $path;

        return (int) $category->id;
    }

    private function plan(string $path): void
    {
        $this->planned[Value::key($path)] = $path;
    }

    private function index(ExpenseCategory $category): void
    {
        $id = (int) $category->id;
        $parent = (int) ($category->parent_id ?? 0);

        foreach ([$category->name_ar, $category->name_en] as $name) {
            if ($name === null || $name === '') {
                continue;
            }

            $key = Value::key($name);

            $this->children[$parent.'|'.$key] ??= $id;

            if (! in_array($id, $this->anywhere[$key] ?? [], true)) {
                $this->anywhere[$key][] = $id;
            }
        }

        if ($category->code !== null && $category->code !== '') {
            $this->codes[Value::key($category->code)] ??= $id;
        }
    }

    /**
     * The path, split on the arrow and nothing else.
     *
     * A slash is not a separator here even though the picker shows one:
     * `نقل/شحن` is one category's name in half the ledgers in the
     * country, and splitting on it would invent a parent nobody asked
     * for.
     *
     * @return list<string>
     */
    private function segments(string $path): array
    {
        $normalised = str_replace(self::SEPARATORS, '>', $path);

        $segments = array_map(
            fn (string $segment) => Value::text($segment),
            explode('>', $normalised),
        );

        return array_values(array_filter(
            $segments,
            fn (?string $segment) => $segment !== null,
        ));
    }
}
