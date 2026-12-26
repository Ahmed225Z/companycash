<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Expenses\Actions\CreateCategory;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;

/**
 * The branches of Annex B another module posts to, found by slug.
 *
 * By slug and not by name: the manager may rename «المرتبات» and the
 * payroll has to go on finding it. A branch that is not in the tree is
 * made, because an installation may have been given a tree of its own.
 */
class KnownCategories
{
    public const SALARIES = 'salaries';

    public const ADVANCES = 'advances';

    public const COMMISSIONS = 'sales-commissions-bonuses';

    public const MARKETING = 'company-marketing';

    private const BAD_DEBTS = 'system-categories-bad-debts';

    /** department slug => the salaries line Annex B gives it */
    private const TEAMS = [
        'programming' => 'salaries-engineering',
        'social-media' => 'salaries-social-media',
        'sales-marketing' => 'salaries-sales',
        'administration' => 'salaries-administration-hr',
    ];

    public function __construct(private readonly CreateCategory $create) {}

    public function salariesOf(Department $department): ExpenseCategory
    {
        $slug = self::TEAMS[$department->slug] ?? null;

        return ($slug === null ? null : $this->find($slug))
            ?? $this->find(self::SALARIES)
            ?? $this->make(self::SALARIES, 'المرتبات', 'Salaries', ExpenseType::Fixed);
    }

    /**
     * Somebody's own line under the advances, or the branch itself.
     */
    public function advancesOf(Employee $employee): ExpenseCategory
    {
        $branch = $this->find(self::ADVANCES)
            ?? $this->make(self::ADVANCES, 'السلف', 'Advances', ExpenseType::Advance);

        return ExpenseCategory::query()
            ->where('parent_id', $branch->getKey())
            ->where(fn ($query) => $query->where('name_ar', $employee->name)->orWhere('name_en', $employee->name))
            ->first() ?? $branch;
    }

    public function commissions(): ExpenseCategory
    {
        return $this->find(self::COMMISSIONS.'-commissions')
            ?? $this->find(self::COMMISSIONS)
            ?? $this->make(self::COMMISSIONS, 'عمولات ومكافآت سيلز', 'Sales commissions & bonuses', ExpenseType::Variable);
    }

    public function badDebts(): ExpenseCategory
    {
        $category = $this->find(self::BAD_DEBTS)
            ?? $this->make(self::BAD_DEBTS, 'ديون معدومة', 'Bad debts', ExpenseType::Other);

        if (! $category->is_system) {
            $category->forceFill(['is_system' => true])->save();
        }

        return $category;
    }

    /**
     * Every category id under these branches, themselves included.
     *
     * @return list<int>
     */
    public static function under(string ...$slugs): array
    {
        $ids = [];

        foreach (ExpenseCategory::withTrashed()->whereIn('slug', $slugs)->get() as $branch) {
            $ids = array_merge($ids, ExpenseCategory::withTrashed()->inBranchOf($branch)->pluck('id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * One branch as a list to choose from.
     *
     * @return array<int, string>
     */
    public static function options(string $slug): array
    {
        return ExpenseCategory::query()
            ->whereKey(self::under($slug))
            ->orderBy('depth')
            ->ordered()
            ->get()
            ->mapWithKeys(fn (ExpenseCategory $category) => [$category->getKey() => $category->name])
            ->all();
    }

    /**
     * @throws ExpenseException
     */
    private function find(string $slug): ?ExpenseCategory
    {
        $category = ExpenseCategory::withTrashed()->where('slug', $slug)->first();

        if ($category?->trashed()) {
            throw ExpenseException::categoryTrashed($category->name);
        }

        return $category;
    }

    private function make(string $slug, string $ar, string $en, ExpenseType $type): ExpenseCategory
    {
        return $this->create->handle([
            'slug' => $slug,
            'name_ar' => $ar,
            'name_en' => $en,
            'type' => $type,
        ]);
    }
}
