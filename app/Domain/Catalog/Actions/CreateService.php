<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\Service;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Adds a service.
 *
 * The six in section 5 are what the company sells today, not a closed
 * list: a seventh is a row, and the department it is filed under is the
 * decision that comes with it.
 *
 * The code is generated the way a slug is and is the name the import
 * templates use (section 11), so it is written once and not retyped per
 * file.
 *
 * The tax on its revenue is not a column on the row: it is the first line
 * of a timeline, dated from the day the form says (P12.8). A zero writes
 * no line at all, because zero is what §6-أ says every service is until
 * somebody sets a rate, and a line that repeats the default is a row
 * somebody would later have to interpret.
 */
class CreateService
{
    public const FIELDS = ['name_ar', 'name_en', 'department_id', 'net_rule', 'is_recurring', 'is_active', 'sort_order'];

    public function __construct(
        private readonly ActivityLogger $log,
        private readonly RecordSettingValue $rates,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes): Service
    {
        $rate = $attributes[Service::TAX_ON_REVENUE] ?? null;
        $from = $attributes['tax_from'] ?? null;

        $values = Arr::only($attributes, self::FIELDS);
        $values['code'] = $this->code($values);
        $values['is_active'] = (bool) ($values['is_active'] ?? true);

        $service = new Service($values);
        $service->save();

        $this->log->record('created', $service, $this->log->arriving($service));

        if ($rate !== null && $rate !== '' && (float) $rate !== 0.0) {
            $this->rates->handle(Service::TAX_ON_REVENUE, $rate, $from, $service);
        }

        return $service;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function code(array $attributes): string
    {
        $base = Str::slug((string) ($attributes['name_en'] ?? $attributes['name_ar'] ?? ''));
        $base = $base === '' ? 'service' : $base;

        $code = $base;
        $suffix = 2;

        while (Service::query()->where('code', $code)->exists()) {
            $code = $base.'-'.$suffix++;
        }

        return $code;
    }
}
