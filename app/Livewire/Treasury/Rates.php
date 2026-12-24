<?php

namespace App\Livewire\Treasury;

use App\Domain\Access\Enums\Ability;
use App\Domain\Treasury\Actions\DeleteExchangeRate;
use App\Domain\Treasury\Actions\RecordExchangeRate;
use App\Domain\Treasury\Models\ExchangeRate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * What each foreign currency was last worth, and the day it was worth it.
 *
 * The card is a record and not a rate table the system computes from.
 * Section 2's sixth principle: a movement stores the rate it was entered
 * with and that figure never moves afterwards, so what this list changes
 * is only what the next movement is offered (P12.10). Which is why the
 * delete here needs no refusal and why entering today's dollar twice is a
 * correction of one row rather than two dollars.
 *
 * The pound is not on the list of currencies to record: everything is
 * already counted in it, and a rate of one against itself is a row that
 * can only ever be wrong.
 */
class Rates extends Component
{
    public const DIALOG = 'exchange-rate-form';

    public string $currency = '';

    public string $rate = '';

    public string $rate_date = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageClients->value);
    }

    public function create(): void
    {
        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    /**
     * Record a rate for a currency that already has one: the form opens
     * on that currency with its last figure, which is the correction the
     * manager is almost always making.
     */
    public function edit(int $rate): void
    {
        $model = ExchangeRate::findOrFail($rate);

        $this->blank();

        $this->currency = $model->currency;
        $this->rate = (string) $model->rate;
        $this->rate_date = $model->rate_date->toDateString();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(RecordExchangeRate $action): void
    {
        $this->authorize(Ability::ManageClients->value);

        $data = $this->validate();

        $record = $action->handle($data['currency'], $data['rate'], $data['rate_date']);

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__('base_data.rates.messages.saved', ['currency' => $record->currency]));

        $this->blank();
    }

    public function remove(int $rate, DeleteExchangeRate $action): void
    {
        $this->authorize(Ability::ManageClients->value);

        $model = ExchangeRate::findOrFail($rate);
        $currency = $model->currency;

        $action->handle($model);

        $this->toast(__('base_data.rates.messages.deleted', ['currency' => $currency]));
    }

    public function render(): View
    {
        return view('livewire.treasury.rates', [
            'rates' => ExchangeRate::newestPerCurrency(),
            'currencies' => ExchangeRate::currencies(),
            'base' => ExchangeRate::base(),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'currency' => ['required', 'string', 'in:'.implode(',', array_keys(ExchangeRate::currencies()))],
            // Greater than zero: a rate of nothing would make every
            // amount in that currency nothing.
            'rate' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'rate_date' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'currency' => __('base_data.rates.fields.currency'),
            'rate' => __('base_data.rates.fields.rate'),
            'rate_date' => __('base_data.rates.fields.date'),
        ];
    }

    private function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }

    private function blank(): void
    {
        $this->currency = (string) array_key_first(ExchangeRate::currencies());
        $this->rate = '';
        $this->rate_date = ExchangeRate::day(null);

        $this->resetValidation();
    }
}
