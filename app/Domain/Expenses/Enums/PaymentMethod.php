<?php

namespace App\Domain\Expenses\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Card = 'card';
    case Wallet = 'wallet';
    case Other = 'other';

    public function label(): string
    {
        return __('enums.payment_method.'.$this->value);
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
