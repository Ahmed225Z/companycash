<?php

namespace App\Livewire\Catalog;

use App\Domain\Access\Enums\Ability;
use App\Domain\Catalog\Actions\CreateService;
use App\Domain\Catalog\Actions\DeleteService;
use App\Domain\Catalog\Actions\UpdateService;
use App\Domain\Catalog\Enums\NetRule;
use App\Domain\Catalog\Exceptions\CatalogException;
use App\Domain\Catalog\Models\Service;
use App\Domain\Organization\Models\Department;
use App\Domain\Settings\Timeline;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/**
 * What the company sells: the six services, the team behind each one, and
 * the tax on its revenue.
 *
 * The tax is two fields rather than one: the rate, and the day it starts
 * applying. §2's seventh principle gives every rate a date of effect, so
 * what the form writes is a line on the service's timeline and not a
 * value on its row (P12.8) — and the income already recorded keeps the
 * figures it was worked out with.
 *
 * The screen it sits on opens for row 5 of the matrix — "the clients and
 * the services" — so the office manager maintains this list and not only the
 * manager. One field on it is narrower than the card itself: the tax rate
 * is row 8 ("the settings, the taxes and the categories"), which is the
 * manager's alone. An office manager sees the figure and cannot move it, and
 * the save drops it rather than trusting the form, because a field the
 * screen did not draw is a field a request can still carry (D-078).
 */
class Services extends Component
{
    public const DIALOG = 'service-form';

    public ?int $serviceId = null;

    public string $name_ar = '';

    public string $name_en = '';

    public string $department_id = '';

    /**
     * §6-أ's cost equation for this service.
     *
     * The rule and not the figures: whether a direct cost on it carries
     * the two advertising multipliers, which is a property of the service.
     * The multipliers themselves are company-wide rates with a date of
     * effect and live in the settings (P12.8), so a rate that moves moves
     * for every service at once — and this select never repeats them.
     *
     * Row 8 of the matrix, like the tax beside it: it decides money.
     */
    public string $net_rule = '';

    public string $tax_on_revenue_rate = '0';

    /**
     * The day that rate starts applying.
     *
     * The rate is a timeline and not a column (P12.8): §6-أ's tax on
     * revenue read by the date of the movement, so a rate raised in
     * January leaves last year's income where it was. The field opens on
     * the day the rate in force started, which is how saving the form
     * unchanged writes nothing.
     */
    public string $tax_from = '';

    /**
     * Whether its income comes back every month: what §10-أ's recurring
     * share counts.
     */
    public bool $is_recurring = false;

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

    public function edit(int $service): void
    {
        $model = Service::findOrFail($service);

        $this->blank();

        $this->serviceId = $model->getKey();
        $this->name_ar = $model->name_ar;
        $this->name_en = $model->name_en;
        $this->department_id = (string) $model->department_id;
        $this->net_rule = $model->net_rule->value;
        $this->tax_on_revenue_rate = $model->taxOnRevenueOn();
        $this->tax_from = Timeline::startOf(Service::TAX_ON_REVENUE, $model) ?? now()->toDateString();
        $this->is_recurring = (bool) $model->is_recurring;
        $this->is_active = $model->is_active;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(CreateService $create, UpdateService $update): void
    {
        $this->authorize(Ability::ManageClients->value);

        $data = $this->validate();

        // Row 8 of the matrix: the rate is the manager's. Dropped here
        // rather than hidden on the form alone — and the date with it,
        // because a date of effect without a rate is not a decision.
        if (! $this->taxes()) {
            unset($data['tax_on_revenue_rate'], $data['tax_from'], $data['net_rule']);
        }

        $service = $this->serviceId === null
            ? $create->handle($data)
            : $update->handle(Service::findOrFail($this->serviceId), $data);

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__($this->serviceId === null
            ? 'base_data.services.messages.created'
            : 'base_data.services.messages.saved', ['name' => $service->name]));

        $this->blank();
    }

    public function remove(int $service, DeleteService $action): void
    {
        $this->authorize(Ability::ManageClients->value);

        $model = Service::findOrFail($service);
        $name = $model->name;

        try {
            $action->handle($model);
        } catch (CatalogException $exception) {
            $this->toast($exception->getMessage(), 'danger');

            return;
        }

        $this->toast(__('base_data.services.messages.deleted', ['name' => $name]));
    }

    public function render(): View
    {
        $services = Service::query()->with('department')->ordered()->get();

        return view('livewire.catalog.services', [
            'services' => $services,
            // The tax in force today for every service, with the day it
            // started, in one query: the rate lives on a timeline now, so
            // the figure on a row says since when (P12.8).
            'taxes_in_force' => Timeline::linesOn(
                Service::TAX_ON_REVENUE,
                'service',
                $services->pluck('id')->all(),
            ),
            'departments' => Department::query()
                ->ordered()
                ->get()
                ->mapWithKeys(fn (Department $department) => [$department->getKey() => $department->name])
                ->all(),
            'rules' => NetRule::options(),
            'taxes' => $this->taxes(),
            'heading' => __($this->serviceId === null
                ? 'base_data.services.form.create'
                : 'base_data.services.form.edit'),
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
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'net_rule' => ['required', 'string', Rule::enum(NetRule::class)],
            // A percentage of the revenue, so the range is the range of a
            // percentage and the scale is the scale of the column.
            'tax_on_revenue_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_from' => ['required', 'date'],
            'is_recurring' => ['boolean'],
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
            'department_id' => __('base_data.services.fields.department'),
            'net_rule' => __('base_data.services.fields.net_rule'),
            'tax_on_revenue_rate' => __('base_data.services.fields.tax_rate'),
            'tax_from' => __('base_data.services.fields.tax_from'),
            'is_recurring' => __('base_data.services.fields.is_recurring'),
            'is_active' => __('base_data.fields.is_active'),
        ];
    }

    /**
     * Whether this reader may move a tax rate (row 8 of the matrix).
     */
    private function taxes(): bool
    {
        return auth()->user()->allows(Ability::ManageSettings);
    }

    private function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }

    private function blank(): void
    {
        $this->serviceId = null;
        $this->name_ar = '';
        $this->name_en = '';
        $this->department_id = '';
        $this->net_rule = NetRule::AsIs->value;
        $this->tax_on_revenue_rate = '0.00';
        $this->tax_from = now()->toDateString();
        $this->is_recurring = false;
        $this->is_active = true;

        $this->resetValidation();
    }
}
