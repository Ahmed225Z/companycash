<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Services\KnownCategories;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Domain\Organization\Models\Department;
use App\Domain\Receivables\Services\ReceivableLedger;
use App\Support\Format;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The eight monthly indicators of §10-أ, each against its own limit.
 *
 * The limit is the one in force in the month being read, so a month that
 * was within its limit stays within it after the limit has moved.
 */
final class Indicators
{
    /** The payroll is read over this many months: one with a bonus in it is not a trend. */
    private const PAYROLL_MONTHS = 3;

    /** @var array<string, array{income: string, gross: string, expenses: string, profit: string}> */
    private array $months = [];

    public function __construct(
        private readonly IncomeAnalytics $income,
        private readonly ReceivableLedger $receivables,
    ) {}

    /**
     * @return list<array{key: string, value: string|float|null, money: bool, limit: ?string, alert: bool}>
     */
    public function in(Carbon $month): array
    {
        $month = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $range = new DateRange($month, $end);
        $limit = fn (string $key): int => (int) Settings::asOf($key, $end);

        $figures = $this->month($month);
        $income = $figures['income'];
        $loss = Money::max(Money::subtract(0, $figures['profit']), 0);

        $people = KnownCategories::under(KnownCategories::SALARIES, KnownCategories::ADVANCES);
        $sales = Department::query()->where('slug', 'sales-marketing')->value('id');
        $selling = KnownCategories::under(KnownCategories::COMMISSIONS, KnownCategories::MARKETING);

        $average = new DateRange($month->copy()->subMonths(self::PAYROLL_MONTHS - 1), $end);

        $shares = [
            // Three months of payroll over three months of income: the
            // same as the average of one over the average of the other.
            'payroll_share' => [
                $this->share(
                    $this->spent($average, fn (Builder $query) => $query->whereIn('expense_category_id', $people)),
                    Money::sum(array_map(
                        fn (int $back) => $this->month($month->copy()->subMonths($back))['income'],
                        range(0, self::PAYROLL_MONTHS - 1),
                    )),
                ),
                $limit('alert_payroll_share_max'),
            ],
            'sales_share' => [
                $this->share($this->spent($range, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereIn('expense_category_id', $selling)
                    ->orWhere(fn (Builder $query) => $query
                        ->whereIn('expense_category_id', $people)
                        ->where('department_id', $sales)))), $income),
                $limit('alert_sales_share_max'),
            ],
            'shared_share' => [
                $this->share($this->spent($range, fn (Builder $query) => $query
                    ->where('department_id', Department::shared()?->getKey())), $income),
                $limit('alert_shared_share_max'),
            ],
            'top_client_share' => [
                $this->share($this->topClient($range), $income),
                $limit('alert_top_client_share_max'),
            ],
        ];

        $recurring = $this->share($this->recurring($range), $figures['gross']);
        $least = $limit('alert_recurring_share_min');
        $days = $limit('alert_overdue_days');
        $overdue = $this->receivables->overdue($days, $end->copy()->min(today()))['total'];
        $needed = $this->share($loss, $income);

        return [
            self::line('net_profit', $figures['profit'], true, (string) $limit('alert_loss_months'), $this->losing($month, $limit('alert_loss_months'))),
            ...array_map(
                fn (string $key) => self::line($key, $shares[$key][0], false, (string) $shares[$key][1], $shares[$key][0] !== null && $shares[$key][0] > $shares[$key][1]),
                array_keys($shares),
            ),
            self::line('break_even', $needed, false, null, Money::isPositive($loss)),
            self::line('recurring_share', $recurring, false, (string) $least, $recurring !== null && $recurring < $least),
            self::line('overdue', $overdue, true, (string) $days, Money::isPositive($overdue)),
        ];
    }

    /**
     * @return array{key: string, value: string|float|null, money: bool, limit: ?string, alert: bool}
     */
    private static function line(string $key, string|float|null $value, bool $money, ?string $limit, bool $alert): array
    {
        return [
            'key' => $key,
            'value' => $value,
            'money' => $money,
            'limit' => $limit === null ? null : Format::digits($limit),
            'alert' => $alert,
        ];
    }

    /**
     * Whether this month and the ones before it all lost money.
     */
    private function losing(Carbon $month, int $months): bool
    {
        foreach (range(0, max(1, $months) - 1) as $back) {
            if (! Money::greaterThan(0, $this->month($month->copy()->subMonths($back))['profit'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * A share of the income, or null where there was no income to be a
     * share of: that is not 0% and not a limit kept.
     */
    private function share(string $part, string $whole): ?float
    {
        return Money::isPositive($whole) ? Money::percentOf($part, $whole) : null;
    }

    /**
     * @return array{income: string, gross: string, expenses: string, profit: string}
     */
    private function month(Carbon $month): array
    {
        return $this->months[$month->format('Y-m')] ??= (function () use ($month) {
            $range = new DateRange($month->copy()->startOfMonth(), $month->copy()->endOfMonth());
            $income = $this->income->months($range)[$month->format('Y-m')] ?? ['net' => '0.00', 'gross' => '0.00'];
            $expenses = $this->spent($range, fn (Builder $query) => $query);

            return [
                'income' => $income['net'],
                'gross' => $income['gross'],
                'expenses' => $expenses,
                'profit' => Money::subtract($income['net'], $expenses),
            ];
        })();
    }

    /**
     * @param  callable(Builder<Expense>): mixed  $which
     */
    private function spent(DateRange $range, callable $which): string
    {
        return Money::of(Expense::query()->approved()->within($range)->tap($which)->sum('amount'));
    }

    /**
     * The biggest client's income. A month imported as one figure is not a
     * client, however big it is.
     */
    private function topClient(DateRange $range): string
    {
        $top = $this->income->entries($range)
            ->whereIn('client_id', Client::query()->real()->select('id'))
            ->selectRaw('client_id, SUM(net_egp) as net')
            ->groupBy('client_id')
            ->orderByDesc('net')
            ->toBase()
            ->first();

        return Money::of($top?->net);
    }

    /**
     * What came in and will come in again: the services marked recurring,
     * and whatever was collected on a subscription's receivable (P14.10).
     */
    private function recurring(DateRange $range): string
    {
        return Money::of($this->income->entries($range)
            ->where(fn (Builder $query) => $query
                ->whereHas('service', fn (Builder $query) => $query->where('is_recurring', true))
                ->orWhereHas('receivable', fn (Builder $query) => $query->whereNotNull('recurring_template_id')))
            ->sum('amount_egp'));
    }
}
