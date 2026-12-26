<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Services\Commissions;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * What a person cost and, for the salespeople, what they brought (§10).
 *
 * The cost is every expense with their name on it — salary, commission,
 * advances — and not the salary on their row: what was paid, rather than
 * what was agreed.
 */
final class StaffReadings
{
    public function __construct(private readonly Commissions $commissions) {}

    /**
     * @return list<array{employee: Employee, months: int, cost: string, net: string, multiple: ?string}>
     */
    public function sales(DateRange $range): array
    {
        $costs = $this->costs($range);
        $people = $this->commissions->in($range)['people'];
        $rows = [];

        foreach (Employee::query()->ordered()->get() as $employee) {
            $id = $employee->getKey();
            $sold = $people[$id] ?? null;

            // Somebody who sells, or who sold: an owner who closed one
            // deal has income to answer for as well.
            if (! $employee->is_sales && $sold === null) {
                continue;
            }

            $cost = $costs[$id] ?? '0.00';
            $net = $sold['net'] ?? '0.00';

            if (Money::isZero($cost) && Money::isZero($net) && $employee->hasLeft()) {
                continue;
            }

            $rows[] = [
                'employee' => $employee,
                'months' => self::months($employee, $range->end),
                'cost' => $cost,
                'net' => $net,
                'multiple' => Money::isZero($cost) ? null : Money::divide($net, $cost),
            ];
        }

        usort($rows, fn (array $a, array $b) => Money::compare($b['net'], $a['net']));

        return $rows;
    }

    /**
     * Everybody who left in the period: how long they stayed and what
     * they cost in all that time.
     *
     * @return list<array{employee: Employee, months: int, cost: string}>
     */
    public function leavers(DateRange $range): array
    {
        $costs = $this->costs(DateRange::unbounded());

        return Employee::query()
            ->left()
            ->orderBy('ended_on')
            ->get()
            ->filter(fn (Employee $employee) => $range->contains($employee->ended_on))
            ->map(fn (Employee $employee) => [
                'employee' => $employee,
                'months' => self::months($employee),
                'cost' => $costs[$employee->getKey()] ?? '0.00',
            ])
            ->values()
            ->all();
    }

    /**
     * Whole months worked, up to the day they left or the day asked about.
     */
    public static function months(Employee $employee, ?Carbon $until = null): int
    {
        $end = ($until ?? today())->copy()->min(today());

        if ($employee->ended_on !== null) {
            $end = $end->min($employee->ended_on);
        }

        return max(0, (int) floor($employee->started_on->diffInMonths($end)));
    }

    /**
     * @return array<int, string>
     */
    private function costs(DateRange $range): array
    {
        return Expense::query()
            ->approved()
            ->within($range)
            ->whereNotNull('employee_id')
            ->selectRaw('employee_id, SUM(amount) as total')
            ->groupBy('employee_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->employee_id => Money::of($row->total)])
            ->all();
    }
}
