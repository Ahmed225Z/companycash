<?php

namespace App\Imports\Templates;

use App\Domain\Catalog\Models\Service;
use App\Domain\Income\Actions\DeleteIncome;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Imports\Lookup;
use App\Imports\RowProblem;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the two income templates share: the services, and the rule that a
 * month and service imported before is not imported again by accident.
 *
 * "لو نفس الشهر والخدمة اتستوردوا قبل كده يتطلب تأكيد استبدال، والتفصيلي
 * له أولوية على الإجمالي" (§11). The older rows go to the trash and not
 * for good, so the wrong answer to the question can be taken back.
 */
abstract class IncomeWriter extends TemplateWriter
{
    /** @var array<string, true> the month and service already cleared for this file */
    private array $cleared = [];

    /** Cleared by the row being written, which may yet be refused. */
    private ?string $pending = null;

    public function __construct(
        protected readonly Lookup $lookup,
        protected readonly RecordIncome $record,
        private readonly DeleteIncome $delete,
    ) {}

    /** The column of income_entries this template's figures are read from. */
    abstract protected function measure(): string;

    /** Whether rows somebody imported one by one may be written over. */
    abstract protected function overDetail(): bool;

    public function labels(): array
    {
        return Service::query()->get()->mapWithKeys(fn (Service $service) => [$service->code => $service->name])->all();
    }

    public function system(array $months): array
    {
        return $this->tabulate(IncomeEntry::query()
            ->join('services', 'services.id', '=', 'income_entries.service_id')
            ->whereIn(DB::raw('substr(income_entries.collected_at, 1, 7)'), $months)
            ->selectRaw('substr(income_entries.collected_at, 1, 7) as month, services.code as label')
            ->selectRaw('SUM(income_entries.'.$this->measure().') as total')
            ->groupByRaw('substr(income_entries.collected_at, 1, 7), services.code')
            ->toBase()
            ->get());
    }

    /**
     * Make room for this month and service, or refuse the row.
     *
     * @throws RowProblem
     */
    protected function clear(string $month, Service $service, int $batch): void
    {
        $key = $month.'|'.$service->getKey();
        $this->pending = null;

        if (isset($this->cleared[$key])) {
            return;
        }

        $earlier = IncomeEntry::query()
            ->where('is_imported', true)
            ->where('service_id', $service->getKey())
            ->where(DB::raw('substr(collected_at, 1, 7)'), $month)
            ->where(fn (Builder $query) => $query->whereNull('import_batch_id')->orWhere('import_batch_id', '!=', $batch))
            ->with('client')
            ->get();

        if ($earlier->isEmpty()) {
            $this->cleared[$key] = true;

            return;
        }

        $name = ['month' => Format::monthYear($month.'-01'), 'service' => $service->name];

        if (! $this->overDetail() && $earlier->contains(fn (IncomeEntry $entry) => ! $entry->client->is_system)) {
            throw RowProblem::because(__('imports.errors.detailed_exists', $name));
        }

        $this->conflicts[$key] = __('imports.conflict', $name + ['count' => Format::number($earlier->count())]);

        if (! $this->replace) {
            throw RowProblem::because(__('imports.errors.imported_before', $name));
        }

        foreach ($earlier as $entry) {
            $this->delete->handle($entry);
        }

        // Only once the whole row has gone in: TemplateImporter undoes a
        // refused row, and the old ones come back with it.
        $this->pending = $key;
    }

    /**
     * The row went in, so its month and service are this file's now.
     */
    protected function done(): void
    {
        if ($this->pending !== null) {
            $this->cleared[$this->pending] = true;
            $this->pending = null;
        }
    }
}
