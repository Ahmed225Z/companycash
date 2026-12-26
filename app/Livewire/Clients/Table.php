<?php

namespace App\Livewire\Clients;

use App\Domain\Access\Enums\Ability;
use App\Domain\Clients\Actions\DeleteClient;
use App\Domain\Clients\Enums\ClientStatus;
use App\Domain\Clients\Exceptions\ClientException;
use App\Domain\Clients\Models\Client;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Who the company sells to, narrowed down and read a page at a time.
 *
 * This is the screen row 5 of §4 splits in two, and the split is the
 * whole reason the list is built from a scope rather than from a filter:
 * the manager and the office manager read every client, and the salesperson
 * reads the ones that are theirs. A screen that fetched everything and
 * hid the rest would be one `wire:model` away from leaking a colleague's
 * client list, so "mine" is a WHERE clause (Client::ownedBy) and the
 * policy answers the same question per row.
 *
 * It is also the first screen a salesperson has ever had. Until now that
 * role signed in and landed on its own account page because nothing else
 * was built (D-073); from today it lands here.
 */
class Table extends Component
{
    use WithPagination;

    /** How many clients are read at a time. */
    public const PER_PAGE = 15;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Client::class);
    }

    #[On('clients-changed')]
    public function refresh(): void
    {
        // The drawer saved; the round trip the event already costs is
        // what redraws the list.
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('create', Client::class);

        $this->dispatch('client-create');
    }

    public function edit(int $client): void
    {
        $model = Client::findOrFail($client);

        $this->authorize('update', $model);

        $this->dispatch('client-edit', client: $model->getKey());
    }

    public function remove(int $client, DeleteClient $action): void
    {
        $model = Client::findOrFail($client);

        $this->authorize('delete', $model);

        $name = $model->name;

        try {
            $action->handle($model);
        } catch (ClientException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('toast', message: __('clients.messages.deleted', ['name' => $name]), variant: 'success');
    }

    public function render(): View
    {
        return view('livewire.clients.table', [
            'clients' => $this->clients(),
            'states' => ClientStatus::options(),
            // Whether this reader is looking at the whole list or at
            // their own: the heading says so, and the salesperson is not
            // offered a delete the policy would refuse anyway.
            'everybody' => auth()->user()->allows(Ability::ManageClients),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Client>
     */
    private function clients(): LengthAwarePaginator
    {
        $user = auth()->user();

        return Client::query()
            ->real()
            ->with(['source', 'salesperson'])
            ->unless($user->allows(Ability::ManageClients), fn (Builder $query) => $query->ownedBy($user))
            ->matching($this->search)
            ->when($this->status !== '', fn (Builder $query) => $query->where('status', $this->status))
            ->ordered()
            ->paginate(self::PER_PAGE);
    }
}
