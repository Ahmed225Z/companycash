<?php

namespace App\Domain\Recurring\Enums;

enum RecurringKind: string
{
    case Expense = 'expense';
    case Receivable = 'receivable';

    public function label(): string
    {
        return __('recurring.kinds.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $kind) => $kind->label(), self::cases()),
        );
    }
}
