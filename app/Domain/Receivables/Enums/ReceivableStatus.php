<?php

namespace App\Domain\Receivables\Enums;

enum ReceivableStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case BadDebt = 'bad_debt';

    public function label(): string
    {
        return __('receivables.status.'.$this->value);
    }

    public function variant(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Paid => 'success',
            self::BadDebt => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $status) => $status->label(), self::cases()),
        );
    }
}
