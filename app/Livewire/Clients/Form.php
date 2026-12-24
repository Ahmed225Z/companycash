<?php

namespace App\Livewire\Clients;

use App\Domain\Access\Enums\Ability;
use App\Domain\Clients\Actions\CreateClient;
use App\Domain\Clients\Actions\UpdateClient;
use App\Domain\Clients\Enums\ClientStatus;
use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Models\User;
use App\Support\Format;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The drawer that adds a client or edits one.
 *
 * §5's fields, and two of them are decided rather than typed:
 *
 * The salesperson is only on the form for somebody who may manage every
 * client. A salesperson adding one does not choose an owner — they are
 * the owner, which App\Domain\Clients\Ownership settles behind this form
 * so that the importer and the API get the same answer.
 *
 * The duplicate §5 asks to prevent comes back from the action as a
 * refusal naming the client already on the list, and it is shown against
 * the name — the field it is about — rather than as a toast that fades
 * while the form still holds the row.
 */
class Form extends Component
{
    public const DIALOG = 'client-form';

    public ?int $clientId = null;

    public string $name = '';

    public string $company = '';

    public string $phone = '';

    public string $email = '';

    public string $country = '';

    public string $default_currency = '';

    public string $sales_user_id = '';

    public string $source_id = '';

    public string $first_deal_at = '';

    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Client::class);
    }

    #[On('client-create')]
    public function create(): void
    {
        $this->authorize('create', Client::class);

        $this->blank();
        $this->show();
    }

    #[On('client-edit')]
    public function edit(int $client): void
    {
        $model = Client::findOrFail($client);

        $this->authorize('update', $model);

        $this->blank();

        $this->clientId = $model->getKey();
        $this->name = $model->name;
        $this->company = (string) $model->company;
        $this->phone = (string) $model->phone;
        $this->email = (string) $model->email;
        $this->country = (string) $model->country;
        $this->default_currency = (string) $model->default_currency;
        $this->sales_user_id = (string) $model->sales_user_id;
        $this->source_id = (string) $model->source_id;
        $this->first_deal_at = $model->first_deal_at?->toDateString() ?? '';
        $this->status = $model->status->value;

        $this->show();
    }

    public function save(CreateClient $create, UpdateClient $update): void
    {
        $data = $this->validate();

        // Empty strings are what a <select> with nothing chosen hands
        // back; the columns hold null.
        foreach (['company', 'phone', 'email', 'country', 'default_currency', 'sales_user_id', 'source_id', 'first_deal_at'] as $field) {
            $data[$field] = $data[$field] === '' ? null : $data[$field];
        }

        try {
            if ($this->clientId === null) {
                $this->authorize('create', Client::class);

                $client = $create->handle($data);
            } else {
                $client = Client::findOrFail($this->clientId);

                $this->authorize('update', $client);

                $client = $update->handle($client, $data);
            }
        } catch (ClientException $exception) {
            $this->addError('name', $exception->getMessage());

            return;
        }

        $this->dispatch('clients-changed');
        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->dispatch('toast', message: __($this->clientId === null
            ? 'clients.messages.created'
            : 'clients.messages.saved', ['name' => $client->name]), variant: 'success');

        $this->blank();
    }

    public function render(): View
    {
        $editing = $this->clientId === null ? null : Client::find($this->clientId);

        return view('livewire.clients.form', [
            'sources' => ClientSource::options($editing?->source_id),
            'currencies' => Format::currencyOptions(),
            'states' => ClientStatus::options(),
            /*
             * Who may be responsible for a client: every account that is
             * switched on. All three roles handle clients in §4 — the
             * owner sells as much as the salesperson does — so narrowing
             * this to one role would be a rule the document does not
             * make. Plus whoever is already on the row, so editing a
             * client whose salesperson has left does not move them.
             */
            'salespeople' => $this->assignable($editing?->sales_user_id),
            'assigns' => auth()->user()->allows(Ability::ManageClients),
            'editing' => $this->clientId !== null,
            'heading' => __($this->clientId === null ? 'clients.form.create' : 'clients.form.edit'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            // Digits with whatever spacing or punctuation somebody types;
            // the action keeps the digits (Client::normalisePhone).
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'country' => ['nullable', 'string', 'max:60'],
            'default_currency' => ['nullable', 'string', 'in:'.implode(',', array_keys(Format::currencyOptions()))],
            'sales_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'source_id' => ['nullable', 'integer', Rule::exists('client_sources', 'id')],
            'first_deal_at' => ['nullable', 'date'],
            'status' => ['required', Rule::enum(ClientStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => __('clients.fields.name'),
            'company' => __('clients.fields.company'),
            'phone' => __('clients.fields.phone'),
            'email' => __('clients.fields.email'),
            'country' => __('clients.fields.country'),
            'default_currency' => __('clients.fields.default_currency'),
            'sales_user_id' => __('clients.fields.salesperson'),
            'source_id' => __('clients.fields.source'),
            'first_deal_at' => __('clients.fields.first_deal_at'),
            'status' => __('clients.fields.status'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function assignable(?int $keep): array
    {
        return User::query()
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->when($keep !== null, fn ($query) => $query->orWhere('id', $keep))
            )
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $user) => [$user->getKey() => $user->name])
            ->all();
    }

    private function blank(): void
    {
        $this->clientId = null;
        $this->name = '';
        $this->company = '';
        $this->phone = '';
        $this->email = '';
        $this->country = '';
        $this->default_currency = '';
        $this->sales_user_id = '';
        $this->source_id = '';
        $this->first_deal_at = '';
        $this->status = ClientStatus::Active->value;

        $this->resetValidation();
    }

    private function show(): void
    {
        $this->dispatch('dialog-open', name: self::DIALOG);
    }
}
