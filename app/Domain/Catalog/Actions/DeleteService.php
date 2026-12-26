<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Exceptions\CatalogException;
use App\Domain\Catalog\Models\Service;
use App\Domain\Settings\Models\SettingLine;
use App\Support\ActivityLogger;
use App\Support\References;

/**
 * Removes a service nothing was ever sold under.
 *
 * A service the company has actually billed for is switched off, not
 * deleted: every income movement names one (section 6), and the yearly
 * figures per service are read back to 2016. That refusal is written here
 * now, which is what P12.6's note said would happen once there was
 * something to count.
 *
 * What goes with the row are its links to the direct cost types, which
 * are a property of the pairing and not data of their own, and the
 * timeline of its tax on revenue — which no foreign key can take with it,
 * because one table holds every rate in the system (P12.8). The rate in
 * force goes into the trail line first, so the figure does not leave
 * without saying what it was.
 */
class DeleteService
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws CatalogException
     */
    public function handle(Service $service): void
    {
        $entries = References::count('service_id', $service->getKey(), ['income_entries', 'receivables', 'recurring_templates']);

        if ($entries > 0) {
            throw CatalogException::serviceInUse($service, $entries);
        }

        $departing = $this->log->departing($service) + [
            Service::TAX_ON_REVENUE => ['from' => $service->taxOnRevenueOn(), 'to' => null],
        ];

        SettingLine::query()->ownedBy($service)->delete();

        $service->delete();

        $this->log->record('deleted', $service, $departing);
    }
}
