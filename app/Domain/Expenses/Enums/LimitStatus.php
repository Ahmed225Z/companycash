<?php

namespace App\Domain\Expenses\Enums;

/**
 * Where a category's spending sits against its limits.
 *
 * Exceeded never blocks anything: it is a warning the system keeps showing
 * while the overspend stands.
 */
enum LimitStatus: string
{
    case UnderMin = 'under_min';
    case Normal = 'normal';
    case NearMax = 'near_max';
    case Exceeded = 'exceeded';

    public function label(): string
    {
        return __('enums.limit_status.'.$this->value);
    }

    /**
     * Semantic colour token used by badges, bars and banners.
     */
    public function tone(): string
    {
        return match ($this) {
            self::UnderMin => 'info',
            self::Normal => 'success',
            self::NearMax => 'warning',
            self::Exceeded => 'danger',
        };
    }
}
