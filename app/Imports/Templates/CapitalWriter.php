<?php

namespace App\Imports\Templates;

use App\Domain\Capital\Actions\SaveCapitalMovement;
use App\Domain\Capital\Enums\CapitalType;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Receivables\Actions\SaveReceivable;
use App\Domain\Receivables\Models\Receivable;
use App\Imports\RowProblem;
use App\Imports\Rules;
use App\Imports\Value;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The capital, the assets and what the clients owe, in one file (P13.8).
 */
final class CapitalWriter extends TemplateWriter
{
    use FindsClients;

    private const RECEIVABLE = 'receivable';

    public function __construct(
        private readonly SaveCapitalMovement $capital,
        private readonly SaveReceivable $receivables,
    ) {}

    public function write(array $cells, int $batch): void
    {
        $type = $this->type($cells['type']);
        $date = Rules::date($cells['date']);

        $common = Rules::currency($cells['currency'], $cells['fx_rate']) + [
            'amount' => Rules::amount($cells['amount']),
            'description' => $cells['description'] ?: $this->labels()[$type],
            'is_imported' => true,
            'import_batch_id' => $batch,
        ];

        if ($type !== self::RECEIVABLE) {
            $this->capital->handle($common + ['type' => $type, 'moved_at' => $date]);

            return;
        }

        if ($cells['client'] === '') {
            throw RowProblem::because(__('imports.errors.missing', ['field' => 'client']));
        }

        $this->receivables->handle($common + [
            'client_id' => $this->client($cells['client'])->getKey(),
            'due_at' => $date,
        ]);
    }

    public function figure(array $cells): ?array
    {
        $rate = Rules::currency($cells['currency'], $cells['fx_rate'])['fx_rate'] ?? '1';

        return [
            substr(Rules::date($cells['date'], guarded: false), 0, 7),
            $this->type($cells['type']),
            Money::multiply(Rules::amount($cells['amount']), $rate),
        ];
    }

    public function system(array $months): array
    {
        $movements = CapitalMovement::query()
            ->whereIn(DB::raw('substr(moved_at, 1, 7)'), $months)
            ->selectRaw('substr(moved_at, 1, 7) as month, type as label, SUM(amount_egp) as total')
            ->groupByRaw('substr(moved_at, 1, 7), type')
            ->toBase()
            ->get();

        $owed = Receivable::query()
            ->whereIn(DB::raw('substr(due_at, 1, 7)'), $months)
            ->selectRaw("substr(due_at, 1, 7) as month, '".self::RECEIVABLE."' as label, SUM(amount_egp) as total")
            ->groupByRaw('substr(due_at, 1, 7)')
            ->toBase()
            ->get();

        return $this->tabulate($movements->concat($owed));
    }

    public function labels(): array
    {
        return CapitalType::options() + [self::RECEIVABLE => __('audit.modules.receivable')];
    }

    private function type(string $cell): string
    {
        $type = Value::option($cell, array_map(fn (string $label) => [$label], $this->labels()));

        return $type ?? throw RowProblem::because(__('imports.errors.unknown_type', ['value' => $cell]));
    }
}
