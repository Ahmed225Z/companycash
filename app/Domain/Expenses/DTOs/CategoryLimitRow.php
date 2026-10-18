<?php

namespace App\Domain\Expenses\DTOs;

/**
 * A limit report with enough of its category attached to show it.
 */
final readonly class CategoryLimitRow
{
    public function __construct(
        public int $categoryId,
        public string $name,
        public string $slug,
        public ?string $color,
        public ?string $icon,
        public LimitReport $report,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'category_id' => $this->categoryId,
            'name' => $this->name,
            'slug' => $this->slug,
            'color' => $this->color,
            'icon' => $this->icon,
            'report' => $this->report->toArray(),
        ];
    }
}
