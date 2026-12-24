<?php

namespace App\Domain\Expenses\Models;

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Observers\ExpenseCategoryObserver;
use App\Domain\Organization\Models\Department;
use Database\Factories\ExpenseCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A spending category — "Electricity", "Advances", "Advances > Ahmed Ashraf".
 *
 * depth and path describe where the category sits in the tree and are
 * maintained by CategoryTreeService (P2.1); totals and limit checks live in
 * their own services. This model only describes the shape of the data.
 *
 * @property-read string $name
 * @property-read string $branch_path
 */
#[ObservedBy(ExpenseCategoryObserver::class)]
class ExpenseCategory extends Model
{
    /** @use HasFactory<ExpenseCategoryFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The deepest level a category may sit at: three levels, 0 through 2.
     */
    public const MAX_DEPTH = 2;

    protected $fillable = [
        'parent_id',
        'name_ar',
        'name_en',
        'slug',
        'code',
        'description',
        'icon',
        'color',
        'type',
        'is_system',
        'default_department_id',
        'min_limit',
        'max_limit',
        'limit_period',
        'limit_includes_children',
        'is_active',
        'sort_order',
        'depth',
        'path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ExpenseType::class,
            'limit_period' => LimitPeriod::class,
            'min_limit' => 'decimal:2',
            'max_limit' => 'decimal:2',
            'limit_includes_children' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'depth' => 'integer',
        ];
    }

    protected static function newFactory(): ExpenseCategoryFactory
    {
        return ExpenseCategoryFactory::new();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Where spending on this category usually belongs.
     *
     * A suggestion and not a rule: the expense carries the department it
     * was actually for, and this is what it starts out holding. Absent
     * where nobody has decided — then the shared department answers.
     */
    public function defaultDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'default_department_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * The name in the language being read, falling back to the other one so
     * a half-translated category never renders blank.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $preferred = app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;

            return (string) ($preferred ?: $this->name_ar ?: $this->name_en ?: '');
        });
    }

    /**
     * The path a direct child of this category would carry.
     */
    protected function branchPath(): Attribute
    {
        return Attribute::get(fn (): string => $this->path === '' || $this->path === null
            ? (string) $this->getKey()
            : $this->path.'/'.$this->getKey());
    }

    /**
     * The ids of this category's ancestors, nearest root first.
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        if ($this->path === '' || $this->path === null) {
            return [];
        }

        return array_map('intval', explode('/', $this->path));
    }

    /**
     * Every category underneath this one, at any depth — one indexed query
     * rather than a walk down the tree.
     */
    public function descendants(): Builder
    {
        $branch = $this->branch_path;

        return static::query()->where(
            fn (Builder $query) => $query
                ->where('path', $branch)
                ->orWhere('path', 'like', $branch.'/%')
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function scopeWithinDepth(Builder $query, int $depth): Builder
    {
        return $query->where('depth', '<=', $depth);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderBy(app()->getLocale() === 'ar' ? 'name_ar' : 'name_en');
    }

    /**
     * This category together with everything beneath it.
     */
    public function scopeInBranchOf(Builder $query, self|int $category): Builder
    {
        $category = $category instanceof self ? $category : static::findOrFail($category);
        $branch = $category->branch_path;

        return $query->where(fn (Builder $query) => $query
            ->whereKey($category->getKey())
            ->orWhere('path', $branch)
            ->orWhere('path', 'like', $branch.'/%')
        );
    }
}
