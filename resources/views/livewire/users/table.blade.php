{{--
    The accounts, one row each.

    Every row says the same four things: who it is, what they may do, in
    or out, and the three ways to change it. The row of the person reading
    the screen says so, and its role and its switch are drawn closed —
    taking your own access away is refused behind this screen anyway, and
    a control that cannot work is better drawn shut than clicked.

    The new password is a dialog rather than a toast: it has to be read,
    written down and typed somewhere else, and a message that fades is a
    message somebody loses a colleague's only password to.
--}}
@php
    use App\Support\Format;

    $columns = [
        'person' => '',
        'role' => 'md:w-48',
        'state' => 'md:w-28',
        'actions' => 'md:w-44',
    ];
@endphp

<div class="space-y-4">
    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-caption text-ink-subtle">
                {{ trans_choice('users.count', $users->count(), ['count' => Format::number($users->count())]) }}
            </p>

            <x-ui.button variant="primary" icon="user-plus" wire:click="create">
                {{ __('users.actions.create') }}
            </x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.table>
        <x-slot:head>
            <x-ui.table.column :class="$columns['person']">
                {{ __('users.columns.person') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['role']">
                {{ __('users.fields.role') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['state']">
                {{ __('users.columns.state') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        @foreach ($users as $user)
            @php($isSelf = $user->id === $self)

            <x-ui.table.row wire:key="user-{{ $user->id }}">
                <x-ui.table.cell>
                    <span class="flex items-center gap-3">
                        <x-ui.avatar :name="$user->name" size="sm" />

                        <span class="min-w-0">
                            <span class="block truncate text-body">
                                {{ $user->name }}

                                @if ($isSelf)
                                    <span class="text-caption text-ink-subtle">
                                        {{ __('users.you') }}
                                    </span>
                                @endif
                            </span>

                            <span class="block truncate text-caption text-ink-subtle" dir="ltr">
                                {{ $user->email }}
                            </span>
                        </span>
                    </span>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['role']">
                    @if ($user->role === null)
                        <span class="text-caption text-ink-subtle">{{ __('users.no_role') }}</span>
                    @else
                        <x-ui.badge variant="neutral">{{ $user->role->label() }}</x-ui.badge>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['state']">
                    <x-ui.badge :variant="$user->is_active ? 'success' : 'neutral'">
                        {{ __($user->is_active ? 'users.state.active' : 'users.state.inactive') }}
                    </x-ui.badge>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    <span class="flex flex-wrap items-center justify-end gap-1">
                        <x-ui.button size="sm"
                                     variant="ghost"
                                     icon="pencil"
                                     wire:click="edit({{ $user->id }})">
                            {{ __('common.actions.edit') }}
                        </x-ui.button>

                        <x-ui.button size="sm"
                                     variant="ghost"
                                     icon="key-round"
                                     wire:click="resetPassword({{ $user->id }})">
                            {{ __('users.actions.reset_password') }}
                        </x-ui.button>

                        <x-ui.button size="sm"
                                     :variant="$user->is_active ? 'ghost' : 'secondary'"
                                     :icon="$user->is_active ? 'user-x' : 'user-check'"
                                     :disabled="$isSelf"
                                     wire:click="toggle({{ $user->id }})">
                            {{ __($user->is_active ? 'users.actions.deactivate' : 'users.actions.activate') }}
                        </x-ui.button>
                    </span>
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforeach
    </x-ui.table>

    {{-- Shown once, and held only while this dialog is open. --}}
    <x-ui.modal :name="\App\Livewire\Users\Table::DIALOG"
                :title="__('users.password.title')"
                :description="__('users.password.subtitle')"
                size="md"
                :closeable="false">
        @if ($issued !== null && $issuedTo !== null)
            <div class="space-y-4">
                <p class="text-body text-ink">
                    {{ __('users.password.for', ['name' => $issuedTo->name]) }}
                </p>

                <p class="rounded-control border border-line bg-surface-sunken px-4 py-3 text-h3 tracking-wider"
                   dir="ltr"
                   data-numeric>{{ $issued }}</p>

                <x-ui.alert-banner variant="warning">
                    {{ __('users.password.once') }}
                </x-ui.alert-banner>
            </div>
        @endif

        <x-slot:footer>
            <x-ui.button variant="primary" icon="check" wire:click="forget">
                {{ __('users.password.done') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
