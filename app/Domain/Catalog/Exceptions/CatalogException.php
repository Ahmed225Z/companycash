<?php

namespace App\Domain\Catalog\Exceptions;

use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use RuntimeException;

/**
 * A refusal the person maintaining the base data is meant to read.
 *
 * Both of these were written as notes in P12.6 and arrive now that there
 * is something to count: a service with collections behind it and a kind
 * of cost with lines behind it are switched off, not deleted.
 *
 * The refusal protects the ledger and not the row. §10 reads the income
 * per service and the client costs per type back to 2016, and a row that
 * disappeared would not leave a gap in those reports — it would leave a
 * foreign key error, or worse, a total whose denominator nobody can find.
 * So the sentence says how many movements are behind it and what to do
 * instead, the same shape as ClientException::sourceInUse.
 */
class CatalogException extends RuntimeException
{
    public static function serviceInUse(Service $service, int $entries): self
    {
        return new self(__('base_data.services.errors.in_use', [
            'name' => $service->name,
            'count' => $entries,
        ]));
    }

    public static function costTypeInUse(DirectCostType $type, int $lines): self
    {
        return new self(__('base_data.cost_types.errors.in_use', [
            'name' => $type->name,
            'count' => $lines,
        ]));
    }
}
