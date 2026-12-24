<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\DirectCostType;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Edits a kind of direct cost, and which services it belongs to.
 *
 * The links are synced rather than added to, so the screen says what the
 * pairing is instead of only what it gains. The trail records the row's
 * own columns; the links are a set and are read off the pivot, which is
 * the one place that can answer "what does this type belong to now".
 */
class UpdateCostType
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $services
     */
    public function handle(DirectCostType $type, array $attributes, array $services = []): DirectCostType
    {
        $type->fill(Arr::only($attributes, CreateCostType::FIELDS));

        $changes = $this->log->pendingChanges($type);

        $type->save();
        $type->services()->sync($services);

        if ($changes !== []) {
            $this->log->record('updated', $type, $changes);
        }

        return $type;
    }
}
