<?php

namespace Database\Factories;

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ExpenseCategory>
 */
class ExpenseCategoryFactory extends Factory
{
    protected $model = ExpenseCategory::class;

    /**
     * Real category names, so test output and seeded data read like the
     * system they belong to rather than lorem ipsum.
     *
     * @var list<array{string, string}>
     */
    public const NAMES = [
        ['الكهرباء', 'Electricity'],
        ['المياه', 'Water'],
        ['الإنترنت', 'Internet'],
        ['الإيجار', 'Rent'],
        ['الصيانة', 'Maintenance'],
        ['المواصلات', 'Transport'],
        ['الضيافة', 'Hospitality'],
        ['التسويق', 'Marketing'],
        ['المرتبات', 'Salaries'],
        ['السلف', 'Advances'],
        ['الاشتراكات', 'Subscriptions'],
        ['متنوع', 'Miscellaneous'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        [$nameAr, $nameEn] = fake()->randomElement(self::NAMES);

        return [
            'parent_id' => null,
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'slug' => Str::slug($nameEn).'-'.fake()->unique()->numberBetween(1, 999999),
            'code' => null,
            'description' => null,
            'icon' => null,
            'color' => fake()->hexColor(),
            'type' => ExpenseType::Variable,
            'min_limit' => null,
            'max_limit' => null,
            'limit_period' => LimitPeriod::Monthly,
            'limit_includes_children' => true,
            'is_active' => true,
            'sort_order' => 0,
            'depth' => 0,
            'path' => '',
        ];
    }

    /**
     * Nest the category under a parent, filling in the tree columns the way
     * CategoryTreeService would.
     */
    public function childOf(ExpenseCategory $parent): static
    {
        return $this->state(fn () => [
            'parent_id' => $parent->getKey(),
            'depth' => $parent->depth + 1,
            'path' => $parent->branch_path,
        ]);
    }

    public function named(string $nameAr, string $nameEn): static
    {
        return $this->state(fn () => [
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'slug' => Str::slug($nameEn).'-'.fake()->unique()->numberBetween(1, 999999),
        ]);
    }

    public function withLimits(?float $min, ?float $max, LimitPeriod $period = LimitPeriod::Monthly): static
    {
        return $this->state(fn () => [
            'min_limit' => $min,
            'max_limit' => $max,
            'limit_period' => $period,
        ]);
    }

    public function ofType(ExpenseType $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
