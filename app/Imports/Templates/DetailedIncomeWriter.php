<?php

namespace App\Imports\Templates;

use App\Imports\RowProblem;
use App\Imports\Rules;
use App\Support\Money;

/**
 * Income, one collection to a row, with the one direct cost the template
 * has room for. The net is worked out by §6's own rules (P13.3).
 */
final class DetailedIncomeWriter extends IncomeWriter
{
    use FindsClients;

    public function write(array $cells, int $batch): void
    {
        $date = Rules::date($cells['date']);
        $service = $this->lookup->service($cells['service']);
        $amount = Rules::amount($cells['amount']);
        $money = Rules::currency($cells['currency'], $cells['fx_rate']);
        $seller = $cells['sales_person'] === '' ? null : $this->lookup->employee($cells['sales_person']);
        $source = $cells['source'] === '' ? null : $this->lookup->source($cells['source']);
        $costs = $this->costs($cells, $money);

        $this->clear(substr($date, 0, 7), $service, $batch);

        $client = $this->client($cells['client'], [
            'sales_user_id' => $seller?->user_id,
            'source_id' => $source?->getKey(),
            'first_deal_at' => $date,
        ]);

        $this->record->handle($money + [
            'collected_at' => $date,
            'client_id' => $client->getKey(),
            'service_id' => $service->getKey(),
            'description' => $cells['description'] ?: $service->name,
            'amount' => $amount,
            'sales_employee_id' => $seller?->getKey(),
            'is_imported' => true,
            'import_batch_id' => $batch,
        ], $costs);

        $this->done();
    }

    public function figure(array $cells): ?array
    {
        $date = Rules::date($cells['date'], guarded: false);
        $rate = Rules::currency($cells['currency'], $cells['fx_rate'])['fx_rate'] ?? '1';

        return [
            substr($date, 0, 7),
            $this->lookup->service($cells['service'])->code,
            Money::multiply(Rules::amount($cells['amount']), $rate),
        ];
    }

    protected function measure(): string
    {
        return 'amount_egp';
    }

    protected function overDetail(): bool
    {
        return true;
    }

    /**
     * @param  array<string, string>  $cells
     * @param  array{currency: string, fx_rate: ?string}  $money
     * @return list<array<string, mixed>>
     */
    private function costs(array $cells, array $money): array
    {
        if ($cells['direct_cost_type'] === '' && Money::isZero(Rules::figure($cells['direct_cost_amount']))) {
            return [];
        }

        if ($cells['direct_cost_type'] === '') {
            throw RowProblem::because(__('imports.errors.cost_type_missing'));
        }

        return [$money + [
            'cost_type_id' => $this->lookup->costType($cells['direct_cost_type'])->getKey(),
            'amount' => Rules::amount($cells['direct_cost_amount']),
        ]];
    }
}
