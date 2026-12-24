{{--
    The clients, a page at a time.

    What a row says is what the next screen needs to know about this
    client: who they are, how to reach them, where they came from, whose
    client they are, and whether the relationship is live. The delete is
    drawn only for whoever may delete — the policy refuses it behind the
    screen as well, and a control that cannot work is better not drawn.
--}}
@php
    use App\Support\Format;

    $columns = [
        'client' => '',
        'contact' => 'md:hidden lg:table-cell lg:w-56',
        'source' => 'md:w-36',
        'salesperson' => 'md:w-40',
        'state' => 'md:w-28',
        'actions' => 'md:w-32',
    ];
@endphp

<div class="space-y-4">
    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-56 flex-1">
                <x-ui.input type="search"
                            id="client-search"
                            icon="search"
                            :label="__('common.actions.search')"
                            :placeholder="__('clients.filters.search')"
                            wire:model.live.debounce.300ms="search" />
            </div>

            <x-ui.select id="client-status"
                         class="w-44"
                         :label="__('clients.fields.status')"
                         :options="$states"
                         :selected="$status"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="status" />

            <x-ui.button variant="primary" icon="user-plus" wire:click="create">
                {{ __('clients.actions.create') }}
            </x-ui.button>
        </div>

        <p class="mt-3 text-caption text-ink-subtle">
            {{ trans_choice('clients.count', $clients->total(), ['count' => Format::number($clients->total())]) }}

            @unless ($everybody)
                — {{ __('clients.mine_only') }}
            @endunless
        </p>
    </x-ui.card>

    <x-ui.table :wire="true">
        <x-slot:head>
            <x-ui.table.column :class="$columns['client']">
                {{ __('clients.columns.client') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['contact']">
                {{ __('clients.columns.contact') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['source']">
                {{ __('clients.fields.source') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['salesperson']">
                {{ __('clients.fields.salesperson') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['state']">
                {{ __('clients.fields.status') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        @forelse ($clients as $client)
            <x-ui.table.row wire:key="client-{{ $client->id }}">
                <x-ui.table.cell>
                    <span class="block truncate text-body">{{ $client->name }}</span>

                    @if (filled($client->company))
                        <span class="block truncate text-caption text-ink-subtle">{{ $client->company }}</span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['contact']" :muted="true">
                    @if (filled($client->phone))
                        <span class="block truncate" dir="ltr" data-numeric>{{ $client->phone }}</span>
                    @endif

                    @if (filled($client->email))
                        <span class="block truncate text-caption" dir="ltr">{{ $client->email }}</span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['source']" :muted="true">
                    {{ $client->source?->name ?? __('common.labels.none') }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['salesperson']" :muted="true">
                    {{ $client->salesperson?->name ?? __('clients.no_salesperson') }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['state']">
                    <x-ui.badge :variant="$client->status === \App\Domain\Clients\Enums\ClientStatus::Active ? 'success' : 'neutral'">
                        {{ $client->status->label() }}
                    </x-ui.badge>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    <span class="flex flex-wrap items-center justify-end gap-1">
                        <x-ui.button size="sm"
                                     variant="ghost"
                                     icon="pencil"
                                     wire:click="edit({{ $client->id }})">
                            {{ __('common.actions.edit') }}
                        </x-ui.button>

                        @can('delete', $client)
                            <x-ui.button size="sm"
                                         variant="ghost"
                                         icon="trash-2"
                                         wire:click="remove({{ $client->id }})"
                                         wire:confirm="{{ __('clients.confirm_delete', ['name' => $client->name]) }}">
                                {{ __('common.actions.delete') }}
                            </x-ui.button>
                        @endcan
                    </span>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="6">
                    @if (filled($search) || filled($status))
                        <x-ui.empty-state icon="search"
                                          :title="__('common.no_results')"
                                          :description="__('clients.empty.no_matches')"
                                          class="border-0" />
                    @else
                        <x-ui.empty-state icon="users"
                                          :title="__('clients.empty.title')"
                                          :description="__('clients.empty.body')"
                                          class="border-0">
                            <x-slot:actions>
                                <x-ui.button icon="user-plus" wire:click="create">
                                    {{ __('clients.actions.create') }}
                                </x-ui.button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>

    @if ($clients->total() > 0)
        <x-ui.pagination :paginator="$clients" :wire="true" />
    @endif
</div>
