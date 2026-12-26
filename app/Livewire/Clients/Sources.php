<?php

namespace App\Livewire\Clients;

use App\Domain\Access\Enums\Ability;
use App\Domain\Clients\Actions\CreateClientSource;
use App\Domain\Clients\Actions\DeleteClientSource;
use App\Domain\Clients\Actions\UpdateClientSource;
use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Expenses\Services\KnownCategories;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The channels clients come from, with how many came from each.
 *
 * The count is the reason the card shows numbers at all: section 10
 * divides what a channel cost by the clients it brought in, so the row
 * with no clients behind it is the row a manager is about to stop paying
 * for — and it is also the only row they are allowed to delete. One
 * grouped query answers for the whole card.
 */
class Sources extends Component
{
    public const DIALOG = 'client-source-form';

    public ?int $sourceId = null;

    public string $name_ar = '';

    public string $name_en = '';

    /**
     * The category its advertising is recorded under, so §10 can divide
     * what a channel cost by the clients it brought.
     */
    public ?string $expense_category_id = null;

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize(Ability::ManageClients->value);
    }

    public function create(): void
    {
        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function edit(int $source): void
    {
        $model = ClientSource::findOrFail($source);

        $this->blank();

        $this->sourceId = $model->getKey();
        $this->name_ar = $model->name_ar;
        $this->name_en = $model->name_en;
        $this->expense_category_id = $model->expense_category_id === null ? null : (string) $model->expense_category_id;
        $this->is_active = $model->is_active;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(CreateClientSource $create, UpdateClientSource $update): void
    {
        $this->authorize(Ability::ManageClients->value);

        $this->expense_category_id = $this->expense_category_id ?: null;

        $data = $this->validate();

        $source = $this->sourceId === null
            ? $create->handle($data)
            : $update->handle(ClientSource::findOrFail($this->sourceId), $data);

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__($this->sourceId === null
            ? 'clients.sources.messages.created'
            : 'clients.sources.messages.saved', ['name' => $source->name]));

        $this->blank();
    }

    public function remove(int $source, DeleteClientSource $action): void
    {
        $this->authorize(Ability::ManageClients->value);

        $model = ClientSource::findOrFail($source);
        $name = $model->name;

        try {
            $action->handle($model);
        } catch (ClientException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->toast(__('clients.sources.messages.deleted', ['name' => $name]));
    }

    public function render(): View
    {
        return view('livewire.clients.sources', [
            'categories' => KnownCategories::options(KnownCategories::MARKETING),
            'sources' => ClientSource::query()->withCount('clients')->ordered()->get(),
            'heading' => __($this->sourceId === null
                ? 'clients.sources.form.create'
                : 'clients.sources.form.edit'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:100'],
            'name_en' => ['required', 'string', 'max:100'],
            'expense_category_id' => ['nullable', Rule::exists('expense_categories', 'id')->whereNull('deleted_at')],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name_ar' => __('base_data.fields.name_ar'),
            'name_en' => __('base_data.fields.name_en'),
            'expense_category_id' => __('clients.sources.fields.category'),
            'is_active' => __('base_data.fields.is_active'),
        ];
    }

    private function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }

    private function blank(): void
    {
        $this->sourceId = null;
        $this->name_ar = '';
        $this->name_en = '';
        $this->expense_category_id = null;
        $this->is_active = true;

        $this->resetValidation();
    }
}
