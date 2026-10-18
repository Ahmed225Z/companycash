<?php

namespace App\Domain\Expenses\DTOs;

/**
 * What one category spent in a period, ready to put in a row or a slice.
 *
 * The share is of the whole company's spending, so the slices of a
 * root-level distribution add up to a hundred.
 */
final readonly class CategoryTotal
{
    public function __construct(
        public int $categoryId,
        public string $name,
        public string $slug,
        public ?string $color,
        public ?string $icon,
        public int $depth,
        public ?int $parentId,
        /** Spending including everything beneath it, unless own totals were asked for. */
        public string $value,
        public float $share,
        public int $count,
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
            'depth' => $this->depth,
            'parent_id' => $this->parentId,
            'value' => $this->value,
            'share' => $this->share,
            'count' => $this->count,
        ];
    }
}
