<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\Service;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;

/**
 * Edits a service.
 *
 * The code is not among the fields. It is what an import template names a
 * service by (section 11) and what a later phase will file a figure
 * under, so a rename on this screen may not quietly stop a file from
 * matching — the names are what a reader sees, and the code is what the
 * system knows.
 *
 * Neither is the tax on revenue, and for a different reason: it is a rate
 * with a date of effect (P12.8), so changing it writes a line on the
 * service's timeline instead of a value on its row. A rate the form hands
 * back unchanged writes nothing, so saving a renamed service does not
 * date a tax nobody touched; and the figures already worked out with the
 * old rate stay as they are, which is what §15-4 asks for.
 */
class UpdateService
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly RecordSettingValue $rates,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Service $service, array $attributes): Service
    {
        $service->fill(Arr::only($attributes, CreateService::FIELDS));

        $changes = $this->log->pendingChanges($service);

        $service->save();

        if ($changes !== []) {
            $this->log->record('updated', $service, $changes);
        }

        $this->tax($service, $attributes);

        return $service;
    }

    /**
     * The tax on revenue, where this edit says anything about it.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function tax(Service $service, array $attributes): void
    {
        if (! array_key_exists(Service::TAX_ON_REVENUE, $attributes)) {
            return;
        }

        $day = $attributes['tax_from'] ?? null;
        $submitted = number_format((float) $attributes[Service::TAX_ON_REVENUE], 2, '.', '');

        if ($submitted === $service->taxOnRevenueOn($day)) {
            return;
        }

        $this->rates->handle(Service::TAX_ON_REVENUE, $submitted, $day, $service);
    }
}
