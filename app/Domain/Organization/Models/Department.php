<?php

namespace App\Domain\Organization\Models;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A team the company's money is read by: programming, social media,
 * Google Ads, hosting, branding, photography, sales and marketing,
 * administration — and the shared one that carries what belongs to all
 * of them.
 *
 * This sits outside the Expenses domain on purpose. An expense names a
 * department, but so will an employee (P12.7), an asset (P13) and every
 * line of income (P12.9): the department is the company's own structure
 * and the spending is one of the things read along it, not its owner.
 *
 * The nine rows arrive with the schema (see the migration) because the
 * expense column points at them. Nothing here creates or deletes one.
 *
 * @property-read string $name
 */
class Department extends Model
{
    protected $fillable = [
        'slug',
        'name_ar',
        'name_en',
        'is_shared',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_shared' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * The name in the language being read, falling back to the other one
     * so a half-translated department never renders blank — the same
     * reading as ExpenseCategory.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $preferred = app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;

            return (string) ($preferred ?: $this->name_ar ?: $this->name_en ?: '');
        });
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * The categories that suggest this department.
     */
    public function categories(): HasMany
    {
        return $this->hasMany(ExpenseCategory::class, 'default_department_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderBy(app()->getLocale() === 'ar' ? 'name_ar' : 'name_en');
    }

    /**
     * The department that carries what cannot be filed under one team.
     *
     * Where an expense ends up when neither the person recording it nor
     * the category it sits under names a department — which is what
     * makes "every expense has a department" a promise the system can
     * keep rather than a field somebody has to remember to fill.
     *
     * Found by the flag and not by its slug or its name: P14.4 divides
     * this department across the others, and a company that renames it
     * has not changed what it is.
     */
    public static function shared(): ?self
    {
        return static::query()->where('is_shared', true)->orderBy('id')->first();
    }

    /**
     * The department an expense filed under a category starts out in.
     *
     * One owner for the rule, because two of them would be two answers:
     * the category's own suggestion, and the shared department where it
     * has none. Returns an id rather than a model — the callers are
     * writing a column, not reading a name.
     */
    public static function forCategory(ExpenseCategory|int|null $category): ?int
    {
        if ($category === null) {
            return static::shared()?->getKey();
        }

        $suggested = $category instanceof ExpenseCategory
            ? $category->default_department_id
            : ExpenseCategory::query()->whereKey($category)->value('default_department_id');

        return $suggested ?? static::shared()?->getKey();
    }
}
