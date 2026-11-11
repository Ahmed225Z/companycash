<?php

namespace App\Domain\Expenses\DTOs;

/**
 * One band of a stacked chart: a name, and what it spent month by month.
 *
 * Usually a category, which is why its id is here — a band somebody can
 * click leads somewhere. Two bands have no category behind them: the tail
 * of a level gathered together, and the money filed on a parent rather
 * than on any of its children. Both carry a null id and say so in their
 * name.
 */
final readonly class CategoryBand
{
    public function __construct(
        public ?int $categoryId,
        public string $name,
        public Series $series,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'category_id' => $this->categoryId,
            'name' => $this->name,
            'series' => $this->series->toArray(),
        ];
    }
}
