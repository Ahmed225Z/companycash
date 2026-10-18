<?php

namespace App\Domain\Expenses\Enums;

enum ExpenseType: string
{
    case Fixed = 'fixed';
    case Variable = 'variable';
    case Advance = 'advance';
    case Subscription = 'subscription';
    case Other = 'other';

    public function label(): string
    {
        return __('enums.expense_type.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
