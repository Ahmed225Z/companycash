<?php

namespace App\Imports\Templates;

use App\Domain\Clients\Models\Client;
use App\Imports\RowProblem;
use App\Imports\Rules;
use App\Imports\Value;
use Illuminate\Support\Carbon;

/**
 * A month's net income of one service, for the years nobody kept the
 * detail of (P13.4).
 *
 * Filed on the last day of its month, for the system's own client
 * «إجمالي مستورد». The figure is already a net, so it goes in with no
 * costs and no invoice and the engine leaves it as it is.
 */
final class MonthlyIncomeWriter extends IncomeWriter
{
    public function write(array $cells, int $batch): void
    {
        $month = $this->month($cells);
        $service = $this->lookup->service($cells['service']);
        $amount = Rules::amount($cells['net_amount']);

        $this->clear($month, $service, $batch);

        $end = Carbon::parse($month.'-01')->endOfMonth();

        $this->record->handle([
            'collected_at' => ($end->isFuture() ? today() : $end)->toDateString(),
            'client_id' => Client::importedTotals()->getKey(),
            'service_id' => $service->getKey(),
            'description' => __('imports.monthly_description', ['month' => $month]),
            'amount' => $amount,
            'is_imported' => true,
            'import_batch_id' => $batch,
        ]);

        $this->done();
    }

    public function figure(array $cells): ?array
    {
        return [
            $this->month($cells, guarded: false),
            $this->lookup->service($cells['service'])->code,
            Rules::amount($cells['net_amount']),
        ];
    }

    /**
     * One row for one month and service, whatever its figure says.
     */
    public function signature(array $cells): string
    {
        return parent::signature(array_diff_key($cells, ['net_amount' => true]));
    }

    protected function measure(): string
    {
        return 'net_egp';
    }

    protected function overDetail(): bool
    {
        return false;
    }

    /**
     * @param  array<string, string>  $cells
     */
    private function month(array $cells, bool $guarded = true): string
    {
        $year = Value::latin($cells['year']);
        $month = Value::latin($cells['month']);

        if (preg_match('/^20\d\d$/', $year) !== 1 || preg_match('/^(0?[1-9]|1[0-2])$/', $month) !== 1) {
            throw RowProblem::because(__('imports.errors.bad_month', ['value' => $cells['year'].'-'.$cells['month']]));
        }

        $written = sprintf('%s-%02d', $year, $month);

        if ($written > today()->format('Y-m')) {
            throw RowProblem::because(__('imports.errors.bad_month', ['value' => $written]));
        }

        return Rules::month($written, $guarded);
    }
}
