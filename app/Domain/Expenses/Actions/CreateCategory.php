<?php

namespace App\Domain\Expenses\Actions;

use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Creates a category and puts it in its place in the tree.
 *
 * Nothing writes categories directly: the interface, the importer and the
 * seeders all come through the actions, so the tree columns, the slug and
 * the activity trail are handled once.
 */
class CreateCategory
{
    /**
     * The fields a caller may set. parent_id, depth and path are not among
     * them — placement belongs to the tree service.
     */
    public const FIELDS = [
        'name_ar', 'name_en', 'slug', 'code', 'description', 'icon', 'color',
        'type', 'default_department_id', 'min_limit', 'max_limit', 'limit_period',
        'limit_includes_children', 'is_active', 'sort_order',
    ];

    public function __construct(
        private readonly CategoryTreeService $tree,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws CategoryException
     */
    public function handle(array $attributes, ?ExpenseCategory $parent = null): ExpenseCategory
    {
        // is_system is not in FIELDS, so nothing here can make one; and
        // nothing can be hung underneath one either, which is what makes
        // "the system band holds exactly two categories" true of the
        // importer and the form alike.
        if ($parent?->is_system) {
            throw CategoryException::systemCategory($parent);
        }

        $attributes = Arr::only($attributes, self::FIELDS);
        $attributes['slug'] = $this->slug($attributes);

        $category = new ExpenseCategory($attributes);

        $this->tree->place($category, $parent);

        $this->log->record('created', $category, $this->log->arriving($category));

        return $category;
    }

    /**
     * Derive a slug from the English name when none was given, and keep
     * adding to it until it is free.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function slug(array $attributes): string
    {
        $base = Str::slug($attributes['slug'] ?? $attributes['name_en'] ?? $attributes['name_ar'] ?? 'category');
        $base = $base === '' ? 'category' : $base;

        $slug = $base;
        $suffix = 2;

        while (ExpenseCategory::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
