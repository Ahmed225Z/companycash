<?php

namespace App\Domain\Expenses\Actions;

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
        'type', 'min_limit', 'max_limit', 'limit_period',
        'limit_includes_children', 'is_active', 'sort_order',
    ];

    public function __construct(
        private readonly CategoryTreeService $tree,
        private readonly ActivityLogger $log,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes, ?ExpenseCategory $parent = null): ExpenseCategory
    {
        $attributes = Arr::only($attributes, self::FIELDS);
        $attributes['slug'] = $this->slug($attributes);

        $category = new ExpenseCategory($attributes);

        $this->tree->place($category, $parent);

        $this->log->record('created', $category, [
            'name' => ['from' => null, 'to' => $category->name_ar],
            'parent_id' => ['from' => null, 'to' => $category->parent_id],
        ]);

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
