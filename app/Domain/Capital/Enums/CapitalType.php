<?php

namespace App\Domain\Capital\Enums;

/**
 * The four movements of §8, by the codes the import template uses.
 *
 * None of them is income and none is an expense. All four move money, so
 * all four move the balance of the account they went through.
 */
enum CapitalType: string
{
    case Deposit = 'capital_deposit';
    case Withdraw = 'capital_withdraw';
    case Purchase = 'asset_purchase';
    case Sale = 'asset_sale';

    public function label(): string
    {
        return __('capital.types.'.$this->value);
    }

    public function isAsset(): bool
    {
        return in_array($this, [self::Purchase, self::Sale], true);
    }

    /**
     * Whether the money came into the account or left it.
     */
    public function comesIn(): bool
    {
        return in_array($this, [self::Deposit, self::Sale], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $type) => $type->label(), self::cases()),
        );
    }
}
