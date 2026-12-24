<?php

namespace App\Livewire\Settings;

use App\Domain\Access\Enums\Ability;
use App\Domain\Settings\Actions\DeleteSettingValue;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Domain\Settings\Exceptions\SettingException;
use App\Domain\Settings\Models\SettingLine;
use App\Domain\Settings\Timeline;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The settings that are a timeline: the rates, the approval ceiling, the
 * thresholds the monthly alerts are read against.
 *
 * It is a card of its own beside the plain settings, and the difference
 * between the two is the whole of §2's seventh principle. A plain setting
 * is a value, and saving a new one replaces the old: the company's name
 * has no history anybody needs. These have a date of effect, so what the
 * form writes is a line — this value, from this day — and the figures
 * already worked out with the old one stay as they are. That is §15-4:
 * the VAT goes to 15% from the first of next month and last month's
 * movements do not move.
 *
 * Which is also why each setting shows its own timeline rather than only
 * the figure in force. A rate with no visible date is a figure nobody can
 * check, and the line that was typed with the wrong year is the one
 * somebody needs to find and take out again.
 *
 * It keeps no list of its own, for the reason the plain card keeps none
 * (D-068): the keys, the groups, the kinds, the rules and the defaults
 * are all read from App\Support\Settings, so a dated setting added there
 * — §10-أ's thresholds in P14.10, say — turns up here with the right
 * control and the right validation and no second edit.
 */
class Dated extends Component
{
    public const DIALOG = 'setting-line-form';

    /** The setting being changed. */
    public string $key = '';

    /** Its new value, as the form holds it. */
    public string $value = '';

    public string $effective_from = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageSettings->value);
    }

    /**
     * Open the drawer on one setting, with the figure in force in it.
     *
     * The date opens on today and not on the day the current figure
     * started: what is being entered is the next decision, and the
     * commonest one is "from now". Typing the day the current line
     * already carries is how it gets corrected instead.
     */
    public function edit(string $key): void
    {
        if (! in_array($key, Settings::DATED, true)) {
            return;
        }

        $this->resetValidation();

        $this->key = $key;
        $this->value = $this->asField(Settings::asOf($key));
        $this->effective_from = now()->toDateString();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(RecordSettingValue $record): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $this->validate();

        try {
            $record->handle($this->key, $this->value, $this->effective_from);
        } catch (SettingException $exception) {
            // The refusal names the field it is about, so it lands where
            // the reader is looking rather than as a toast that fades
            // while the form still holds what was typed.
            $this->addError($exception->field, $exception->getMessage());

            return;
        }

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__('settings.messages.dated_saved', [
            'name' => __('settings.fields.'.$this->key),
            'date' => Format::date($this->effective_from),
        ]));
    }

    /**
     * Take one line back out of a timeline.
     */
    public function remove(int $line, DeleteSettingValue $delete): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $model = SettingLine::query()->whereKey($line)->ownedBy(null)->firstOrFail();
        $name = __('settings.fields.'.$model->key);

        $delete->handle($model);

        $this->toast(__('settings.messages.dated_removed', ['name' => $name]));
    }

    public function render(): View
    {
        // Every line the company has, in one query, grouped by setting:
        // eleven settings asking for their own history would be eleven
        // queries on a page that is read every time somebody opens the
        // settings (D-070).
        $history = Timeline::allFor(null)->groupBy('key');

        $groups = [];

        foreach (Settings::DATED as $key) {
            $groups[Settings::GROUPS[$key] ?? 'general'][] = $this->describe(
                $key,
                $history->get($key, new EloquentCollection),
            );
        }

        return view('livewire.settings.dated', [
            'groups' => $groups,
            'kind' => Settings::KINDS[$this->key] ?? Settings::TEXT,
            'options' => $this->options($this->key),
            'heading' => $this->key === ''
                ? __('settings.dated.form.title')
                : __('settings.fields.'.$this->key),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            // The value itself is checked by the action against the
            // setting's own rule, because the form is not the only way in
            // (see RecordSettingValue). What belongs here is the pair the
            // screen is responsible for: a key it drew, and a day.
            'key' => ['required', 'string', 'in:'.implode(',', Settings::DATED)],
            'effective_from' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'value' => $this->key === '' ? __('settings.dated.value') : __('settings.fields.'.$this->key),
            'effective_from' => __('settings.dated.effective_from'),
        ];
    }

    /**
     * One setting, as the card reads it: what it is, what it is now, and
     * everything it has been.
     *
     * @param  EloquentCollection<int, SettingLine>  $lines
     * @return array<string, mixed>
     */
    private function describe(string $key, EloquentCollection $lines): array
    {
        $inForce = Settings::asOf($key);

        return [
            'key' => $key,
            'label' => __('settings.fields.'.$key),
            'hint' => __('settings.hints.'.$key),
            'value' => $this->asText($key, $inForce),
            'since' => Timeline::startOf($key),
            'lines' => $lines->map(fn (SettingLine $line) => [
                'id' => $line->getKey(),
                'value' => $this->asText($key, $line->value),
                'from' => $line->effective_from->toDateString(),
            ])->all(),
        ];
    }

    /**
     * A stored value as a person reads it.
     */
    private function asText(string $key, mixed $value): string
    {
        return match (Settings::KINDS[$key] ?? Settings::TEXT) {
            Settings::RATE => Format::percent($value, 2),
            Settings::PERCENT => Format::percent($value, 0),
            Settings::COUNT => Format::number($value),
            Settings::MONEY => $value === null
                ? __('settings.messages.no_approval')
                : Format::money($value),
            Settings::CHOICE => (string) __('settings.options.share_'.$value),
            default => (string) $value,
        };
    }

    /**
     * The same value as a form field holds it: a string, and an empty one
     * where the setting is off.
     */
    private function asField(mixed $value): string
    {
        return $value === null ? '' : (string) $value;
    }

    /**
     * What a closed list offers, in the language on screen.
     *
     * @return array<string, string>
     */
    private function options(string $key): array
    {
        if ($key !== 'shared_allocation_method') {
            return [];
        }

        $options = [];

        foreach (Settings::ALLOCATIONS as $method) {
            $options[$method] = __('settings.options.share_'.$method);
        }

        return $options;
    }

    private function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }
}
