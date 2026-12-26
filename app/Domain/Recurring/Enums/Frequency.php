<?php

namespace App\Domain\Recurring\Enums;

enum Frequency: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return __('recurring.frequencies.'.$this->value);
    }

    public function months(): int
    {
        return $this === self::Monthly ? 1 : 12;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $frequency) => $frequency->label(), self::cases()),
        );
    }
}
