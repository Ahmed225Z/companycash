<?php

namespace App\Domain\Income\Services;

use App\Domain\Catalog\Enums\NetRule;
use App\Domain\Catalog\Models\Service;
use App\Domain\Income\DTOs\CostFigures;
use App\Domain\Income\DTOs\NetFigures;
use App\Support\Money;
use App\Support\Settings;
use DateTimeInterface;

/**
 * §6-أ, as arithmetic. The one place a net is worked out.
 *
 * Three readings meet here and they have to agree, which is why this is a
 * class and not a few lines inside the action: the summary box the person
 * sees before saving (P12.10), the figures the action stores, and the
 * recomputation an edit does. A total that differed between the box and
 * the row would be a total nobody could defend.
 *
 * The arithmetic itself is four sentences:
 *
 *  - The amount in pounds is what was collected times the rate typed on
 *    the day (§2 principle 6).
 *  - A direct cost line in pounds is the same, and then times whatever
 *    factor the service's rule produces — the spend times one plus the
 *    value added tax times one plus the extra discount for advertising,
 *    the amount as it is for everything else.
 *  - The tax is the service's own rate on the collected amount, and only
 *    where a tax invoice was issued (§6-أ's last column).
 *  - The net is the amount less the costs less the tax.
 *
 * Every figure travels as a string and is multiplied with bcmath, which
 * §13 asks for in so many words ("all amounts decimal(14,2), not float").
 *
 * The two figures the engine works out — each cost line and the tax — are
 * rounded to the nearest pound, half up: §15-1 writes 4,000 × 1.1742 as
 * 4,697 and not 4,696.80, and the user chose the document's figure
 * (D-083). What was collected is not rounded — it is money the client
 * actually paid, to the piastre — and the net is the subtraction, so it
 * comes out in whole pounds whenever the collection does.
 *
 * Two scales, and the difference matters. Money is to the piastre, as the
 * columns are. The *rates* are to four places — a factor of 1.1742
 * rounded to 1.17 would be a cost out by piastres on every line of the
 * year — and the factor is handed back so the line can store the one it
 * was worked out with. That is what makes a line from March readable in
 * December: the rate it used is on it, not inferred from today's setting.
 *
 * And nothing here reads "today". Every rate is asked for by the day of
 * the collection, through Settings::rateAsOf and Service::taxOnRevenueOn,
 * which is §15-4: a movement entered for March is taxed at March's rate
 * however many times the rate has moved since.
 */
class NetCalculator
{
    /** The scale a rate and a factor carry: four places (§5's own). */
    public const RATE_SCALE = 4;

    /** The factor of a rule that multiplies by nothing. */
    public const NO_MULTIPLIER = '1.0000';

    /**
     * Working room for the intermediate "one plus the rate", so the
     * factor is truncated once at the end rather than twice on the way.
     */
    private const WORKING_SCALE = 6;

    /**
     * One collection, worked out.
     *
     * @param  array<string, mixed>  $entry  amount, fx_rate, is_tax_invoice, collected_at
     * @param  list<array<string, mixed>>  $costs  each with amount and fx_rate
     */
    public function for(Service $service, array $entry, array $costs = []): NetFigures
    {
        $on = $entry['collected_at'] ?? null;

        $amountEgp = $this->inPounds($entry['amount'] ?? null, $entry['fx_rate'] ?? null);

        // One factor for the whole movement: the rule belongs to the
        // service and the rates are read by the day of the collection, so
        // every line on one movement is multiplied by the same figure —
        // and stores it.
        $multiplier = $this->multiplierOn($service->net_rule, $on);

        $lines = [];
        $directCost = Money::ZERO;

        foreach ($costs as $cost) {
            $lineEgp = $this->inPounds($cost['amount'] ?? null, $cost['fx_rate'] ?? null);
            // To the pound, line by line, so the lines add up to the
            // movement's own figure (D-083).
            $costEgp = Money::toPound(Money::multiply($lineEgp, $multiplier));

            $lines[] = new CostFigures($lineEgp, $multiplier, $costEgp);

            $directCost = Money::add($directCost, $costEgp);
        }

        $tax = $this->taxFor($service, $amountEgp, (bool) ($entry['is_tax_invoice'] ?? false), $on);

        return new NetFigures(
            amountEgp: $amountEgp,
            directCostEgp: $directCost,
            taxEgp: $tax,
            netEgp: Money::subtract(Money::subtract($amountEgp, $directCost), $tax),
            costs: $lines,
        );
    }

    /**
     * An amount in the currency it was paid in, as pounds.
     *
     * A missing rate is one and not zero: the base currency needs no
     * conversion, and a form still being filled in should show the figure
     * somebody typed rather than nothing.
     */
    public function inPounds(int|float|string|null $amount, int|float|string|null $rate = null): string
    {
        return Money::multiply($amount, $this->asRate($rate ?? 1));
    }

    /**
     * The factor §6-أ's equation produces for this rule on this day.
     *
     * Public because the screen shows it: "× 1.1742" beside a spend is
     * the difference between a cost somebody can check and a cost they
     * have to take on trust.
     */
    public function multiplierOn(NetRule $rule, DateTimeInterface|string|null $on = null): string
    {
        if (! $rule->multiplies()) {
            return self::NO_MULTIPLIER;
        }

        return bcmul(
            $this->onePlus(Settings::rateAsOf('vat_on_ad_spend_percent', $on)),
            $this->onePlus(Settings::rateAsOf('extra_discount_percent', $on)),
            self::RATE_SCALE,
        );
    }

    /**
     * The tax on the revenue, where a tax invoice was issued.
     *
     * §6-أ: the rate is the service's own and it "applies only to the
     * movements marked tax invoice". A movement without one is not taxed
     * at zero per cent — it is not taxed, which is the same figure and a
     * different sentence.
     */
    private function taxFor(Service $service, string $amountEgp, bool $isTaxInvoice, DateTimeInterface|string|null $on): string
    {
        if (! $isTaxInvoice) {
            return Money::ZERO;
        }

        return Money::toPound(Money::multiply(
            $amountEgp,
            bcdiv($service->taxOnRevenueOn($on), '100', self::WORKING_SCALE),
        ));
    }

    /**
     * One plus a percentage, as a multiplier: 14 becomes 1.14.
     */
    private function onePlus(?string $rate): string
    {
        return bcadd('1', bcdiv($rate ?? '0', '100', self::WORKING_SCALE), self::WORKING_SCALE);
    }

    /**
     * A rate as bcmath takes one: a string at the rates' own scale.
     *
     * An exact string stays exact and only a float is rounded, the same
     * reading as Money::of — a rate that has been through a form is the
     * figure somebody typed, and putting it through a float first is how
     * a cost ends up a piastre away from the invoice.
     */
    private function asRate(int|float|string $rate): string
    {
        if (is_string($rate)) {
            $rate = trim($rate);

            if ($rate === '' || ! is_numeric($rate)) {
                return self::NO_MULTIPLIER;
            }

            if (preg_match('/^-?\d+(\.\d{1,'.self::RATE_SCALE.'})?$/', $rate) === 1) {
                return bcadd($rate, '0', self::RATE_SCALE);
            }
        }

        return sprintf('%.'.self::RATE_SCALE.'F', (float) $rate);
    }
}
