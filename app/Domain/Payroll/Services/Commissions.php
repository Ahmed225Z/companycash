<?php

namespace App\Domain\Payroll\Services;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Models\SettingLine;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * What each salesperson earned on what their clients actually paid (§9).
 *
 * On the net and on the day it was collected (principle 5), and at the
 * rate in force on that day (principle 7): a rate raised on the 15th
 * earns the old rate on the 10th.
 */
final class Commissions
{
    public function __construct(private readonly IncomeAnalytics $income) {}

    /**
     * @return array{people: array<int, array{employee: Employee, count: int, net: string, commission: string}>, unlinked: array<int, array{name: string, count: int, net: string}>}
     */
    public function in(DateRange $range): array
    {
        $rows = $this->rows($range);
        $employees = Employee::query()->get()->keyBy('id');
        $byUser = $employees->whereNotNull('user_id')->keyBy('user_id');
        $rates = $this->rates();

        $people = [];
        $shares = [];
        $unlinked = [];

        foreach ($rows as $row) {
            $employee = $employees->get($row->employee_id) ?? $byUser->get($row->user_id);

            if ($employee === null) {
                // Sold by an account with no employee behind it. Written
                // out rather than left at zero (D-078): somebody is owed.
                if ($row->user_id !== null) {
                    $unlinked[$row->user_id]['count'] = ($unlinked[$row->user_id]['count'] ?? 0) + (int) $row->entries;
                    $unlinked[$row->user_id]['net'] = Money::add($unlinked[$row->user_id]['net'] ?? null, $row->net);
                }

                continue;
            }

            $id = $employee->getKey();
            $rate = self::rateOn($rates[$id] ?? [], substr((string) $row->day, 0, 10));

            $people[$id] ??= ['employee' => $employee, 'count' => 0, 'net' => '0.00'];
            $people[$id]['count'] += (int) $row->entries;
            $people[$id]['net'] = Money::add($people[$id]['net'], $row->net);

            // Summed per rate and multiplied once, so a month of small
            // collections does not lose a piastre on each of them.
            $shares[$id][$rate] = Money::add($shares[$id][$rate] ?? null, $row->net);
        }

        foreach ($people as $id => $person) {
            $earned = '0.00';

            foreach ($shares[$id] as $rate => $net) {
                $earned = Money::add($earned, Money::divide(Money::multiply($net, (string) $rate), 100));
            }

            $people[$id]['commission'] = Money::max($earned, 0);
        }

        uasort($people, fn (array $a, array $b) => Money::compare($b['net'], $a['net']));

        $names = User::query()->whereIn('id', array_keys($unlinked))->pluck('name', 'id');

        foreach ($unlinked as $user => $line) {
            $unlinked[$user] = ['name' => (string) $names->get($user)] + $line;
        }

        return ['people' => $people, 'unlinked' => $unlinked];
    }

    /**
     * @return Collection<int, object>
     */
    private function rows(DateRange $range): Collection
    {
        return $this->income->entries($range)
            ->join('clients', 'clients.id', '=', 'income_entries.client_id')
            ->selectRaw('income_entries.sales_employee_id as employee_id, clients.sales_user_id as user_id')
            ->selectRaw('income_entries.collected_at as day, COUNT(*) as entries, SUM(income_entries.net_egp) as net')
            ->groupBy('income_entries.sales_employee_id', 'clients.sales_user_id', 'income_entries.collected_at')
            ->toBase()
            ->get();
    }

    /**
     * Every commission line there is, newest first, by employee.
     *
     * @return array<int, list<array{from: string, rate: string}>>
     */
    private function rates(): array
    {
        $rates = [];

        foreach (SettingLine::query()
            ->where('key', Employee::COMMISSION_RATE)
            ->where('subject_type', 'employee')
            ->newestFirst()
            ->get() as $line) {
            $rates[$line->subject_id][] = [
                'from' => $line->effective_from->toDateString(),
                'rate' => number_format((float) $line->value, 2, '.', ''),
            ];
        }

        return $rates;
    }

    /**
     * @param  list<array{from: string, rate: string}>  $lines
     */
    private static function rateOn(array $lines, string $day): string
    {
        foreach ($lines as $line) {
            if ($line['from'] <= $day) {
                return $line['rate'];
            }
        }

        return '0.00';
    }
}
