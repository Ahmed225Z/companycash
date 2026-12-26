<?php

namespace App\Livewire\Reporting;

use App\Domain\Access\Enums\Ability;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Services\Commissions;
use App\Domain\Reporting\Services\ClientReadings;
use App\Livewire\Concerns\ChoosesMonth;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * A salesperson's month: what their own clients paid, and what they
 * earned on it (§4, §15-9).
 *
 * Whoever reads the financial reports may look at anybody's. For a
 * salesperson there is nothing to choose, and what is asked for in the
 * address is not listened to.
 */
class MySales extends Component
{
    use ChoosesMonth;

    public string $seller = '';

    public function mount(): void
    {
        $this->authorize(Ability::ReadOwnSalesReports->value);
        $this->settleMonth();
    }

    public function render(Commissions $commissions, ClientReadings $clients): View
    {
        $everybody = (bool) auth()->user()?->allows(Ability::ReadFinancialReports);
        $sellers = $everybody
            ? Employee::query()->sales()->ordered()->pluck('name', 'id')->all()
            : [];

        $employee = $this->employee($everybody, $sellers);
        $month = $this->chosenMonth();
        $range = new DateRange($month, $month->copy()->endOfMonth());

        $earned = $employee === null ? null : ($commissions->in($range)['people'][$employee->getKey()] ?? null);
        $lines = $employee === null ? [] : $clients->in($range, fn (Builder $query) => $query->soldBy($employee));

        return view('livewire.reporting.my-sales', [
            'sellers' => $sellers,
            'employee' => $employee,
            'latest' => today()->format('Y-m'),
            'net' => Format::money($earned['net'] ?? 0),
            'commission' => Format::money($earned['commission'] ?? 0),
            'collections' => Format::number($earned['count'] ?? 0),
            'clients' => array_values(array_map(fn (array $line) => [
                'id' => $line['client']->getKey(),
                'name' => $line['client']->name,
                'count' => Format::number($line['count']),
                'net' => Format::money($line['net']),
                'state' => $line['state'] === null ? '' : __('reports.clients.'.$line['state']),
            ], $lines)),
        ]);
    }

    /**
     * @param  array<int, string>  $sellers
     */
    private function employee(bool $everybody, array $sellers): ?Employee
    {
        if (! $everybody) {
            return Employee::forSalesUser(auth()->user());
        }

        $id = isset($sellers[(int) $this->seller]) ? (int) $this->seller : array_key_first($sellers);

        return $id === null ? null : Employee::query()->find($id);
    }
}
