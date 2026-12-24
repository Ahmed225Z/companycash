<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Exceptions\CatalogException;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Support\ActivityLogger;

/**
 * Removes a kind of direct cost.
 *
 * Its links to the services go with it — they describe the pairing, not
 * the row. A type with cost lines behind it is refused, which is the
 * check P12.6 deferred to the phase that built the lines: §10 groups the
 * client costs by type, and a type that disappeared would take a column
 * of that report with it.
 */
class DeleteCostType
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws CatalogException
     */
    public function handle(DirectCostType $type): void
    {
        $lines = IncomeDirectCost::countForType($type);

        if ($lines > 0) {
            throw CatalogException::costTypeInUse($type, $lines);
        }

        $departing = $this->log->departing($type);

        $type->services()->detach();
        $type->delete();

        $this->log->record('deleted', $type, $departing);
    }
}
