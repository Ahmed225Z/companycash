<?php

namespace App\Domain\Catalog\Enums;

/**
 * How a direct cost on this service becomes a cost in pounds.
 *
 * §6-أ is a table of five rows and its third column is this: the cost
 * equation. For SMM and SEM the money the client's advertising actually
 * costs the company is the spend plus the value added tax on it plus the
 * extra discount the platform bills — "الإنفاق × (1 + 14%) × (1 + 3%)".
 * For hosting, media production, identity and development the cost is the
 * amount as it is.
 *
 * Two cases and not six, because the rule is the thing and not the
 * service. A seventh service selling advertising would be given this rule
 * rather than a case of its own, and a day when the company stops
 * charging the multipliers on SEM is a select on the services card rather
 * than a deployment — which is §6-أ's own sentence, that the rules are
 * "default and edited from the settings".
 *
 * What the multipliers *are* is not here and must not be: they are
 * company-wide rates with a date of effect (P12.8), so a movement from
 * March keeps March's figures however often they move afterwards. This
 * enum says only whether they apply at all, and
 * App\Domain\Income\Services\NetCalculator reads them by the day of the
 * collection.
 */
enum NetRule: string
{
    /** The amount as it is — §6-أ's default. */
    case AsIs = 'as_is';

    /** The spend, with the value added tax and the extra discount on it. */
    case AdSpend = 'ad_spend';

    /**
     * Whether a cost on this service carries §6-أ's two multipliers.
     *
     * Asked as a question rather than compared against a case, so the
     * engine never has to name the rule it is not: a third rule added
     * later answers this for itself.
     */
    public function multiplies(): bool
    {
        return $this === self::AdSpend;
    }

    public function label(): string
    {
        return __('enums.net_rule.'.$this->value);
    }

    /**
     * The rules as a <select> reads them: value => label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
