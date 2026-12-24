<?php

namespace App\Livewire\Catalog;

use App\Domain\Access\Enums\Ability;
use App\Domain\Catalog\Actions\CreateCostType;
use App\Domain\Catalog\Actions\DeleteCostType;
use App\Domain\Catalog\Actions\UpdateCostType;
use App\Domain\Catalog\Exceptions\CatalogException;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The kinds of cost that belong to a client rather than to the company,
 * and which services each one belongs to.
 *
 * The pairing is the point of the card. Section 5 ties every type to
 * particular services, so the form recording an SMM movement offers ad
 * spend and not printing for a client — and a type tied to nothing at all
 * is offered on every service, which is what the row called "other"
 * means. The card says so in words rather than leaving an empty cell to
 * be read as a mistake.
 */
class CostTypes extends Component
{
    public const DIALOG = 'cost-type-form';

    public ?int $typeId = null;

    public string $name_ar = '';

    public string $name_en = '';

    public bool $is_active = true;

    /** The services this type belongs to, as the checkboxes hand them back. */
    public array $services = [];

    public function mount(): void
    {
        $this->authorize(Ability::ManageClients->value);
    }

    public function create(): void
    {
        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function edit(int $type): void
    {
        $model = DirectCostType::with('services')->findOrFail($type);

        $this->blank();

        $this->typeId = $model->getKey();
        $this->name_ar = $model->name_ar;
        $this->name_en = $model->name_en;
        $this->is_active = $model->is_active;
        $this->services = $model->services->pluck('id')->map(fn (int $id) => (string) $id)->all();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(CreateCostType $create, UpdateCostType $update): void
    {
        $this->authorize(Ability::ManageClients->value);

        $data = $this->validate();

        $services = array_map('intval', array_values($data['services'] ?? []));

        $type = $this->typeId === null
            ? $create->handle($data, $services)
            : $update->handle(DirectCostType::findOrFail($this->typeId), $data, $services);

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__($this->typeId === null
            ? 'base_data.cost_types.messages.created'
            : 'base_data.cost_types.messages.saved', ['name' => $type->name]));

        $this->blank();
    }

    public function remove(int $type, DeleteCostType $action): void
    {
        $this->authorize(Ability::ManageClients->value);

        $model = DirectCostType::findOrFail($type);
        $name = $model->name;

        try {
            $action->handle($model);
        } catch (CatalogException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->toast(__('base_data.cost_types.messages.deleted', ['name' => $name]));
    }

    public function render(): View
    {
        return view('livewire.catalog.cost-types', [
            'types' => DirectCostType::query()->with('services')->ordered()->get(),
            'offered' => Service::query()->ordered()->get(),
            'heading' => __($this->typeId === null
                ? 'base_data.cost_types.form.create'
                : 'base_data.cost_types.form.edit'),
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
            'is_active' => ['boolean'],
            // An empty list is an answer and not a missing field: it
            // means every service.
            'services' => ['array'],
            'services.*' => ['integer', 'exists:services,id'],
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
            'is_active' => __('base_data.fields.is_active'),
            'services' => __('base_data.cost_types.fields.services'),
        ];
    }

    private function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }

    private function blank(): void
    {
        $this->typeId = null;
        $this->name_ar = '';
        $this->name_en = '';
        $this->is_active = true;
        $this->services = [];

        $this->resetValidation();
    }
}
