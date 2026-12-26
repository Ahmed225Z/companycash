<?php

namespace App\Domain\Recurring\Actions;

use App\Domain\Recurring\Enums\RecurringKind;
use App\Domain\Recurring\Models\RecurringTemplate;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class SaveTemplate
{
    public const FIELDS = [
        'kind', 'frequency', 'title', 'amount', 'currency', 'expense_category_id', 'department_id',
        'account_id', 'beneficiary', 'client_id', 'service_id', 'next_on', 'ends_on', 'is_active',
    ];

    /** What only the other kind has, cleared rather than kept hidden. */
    private const ONLY = [
        'expense' => ['client_id', 'service_id'],
        'receivable' => ['expense_category_id', 'department_id', 'account_id', 'beneficiary'],
    ];

    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes, ?RecurringTemplate $template = null): RecurringTemplate
    {
        $attributes = array_map(
            fn (mixed $value) => $value === '' ? null : $value,
            Arr::only($attributes, self::FIELDS),
        );

        $kind = $attributes['kind'] instanceof RecurringKind ? $attributes['kind']->value : $attributes['kind'];

        foreach (self::ONLY[$kind] as $field) {
            $attributes[$field] = null;
        }

        $creating = $template === null;
        $template ??= new RecurringTemplate(['created_by' => Auth::id()]);

        // A new date is a new day of the month to keep.
        if ($creating || $template->next_on->toDateString() !== $attributes['next_on']) {
            $attributes['starts_on'] = $attributes['next_on'];
        }

        $template->fill($attributes);

        $changes = $creating ? [] : $this->log->pendingChanges($template);

        $template->save();

        if ($creating) {
            $this->log->record('created', $template, $this->log->arriving($template));
        } elseif ($changes !== []) {
            $this->log->record('updated', $template, $changes);
        }

        return $template;
    }

    public function delete(RecurringTemplate $template): void
    {
        $departing = $this->log->departing($template);

        $template->delete();

        $this->log->record('deleted', $template, $departing);
    }
}
