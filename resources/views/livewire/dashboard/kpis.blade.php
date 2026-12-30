{{-- One tray, four figures, and the month is the one it is about. --}}
<div class="grid grid-cols-1 gap-1.5 rounded-modal border border-line-strong bg-surface-sunken p-1.5 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($cards as $card)
        {{--
            The card is the way into the rows it counts: the period it
            reads is the period the expenses table opens on. Nothing is
            said twice for a screen reader — the link's own text is the
            label, the figure and how it moved.

            `invert` is set on every card because every figure here is
            money going out: a rise is a rise and a problem at once.
        --}}
        <a href="{{ route('expenses.index', ['period' => $card['period']->value]) }}"
           class="group block h-full rounded-card">
            <x-ui.stat-card :label="$card['label']"
                            :value="$card['metric']->value"
                            :money="true"
                            :invert="true"
                            :change="$card['metric']->changePercent"
                            :change-label="$card['against']"
                            :series="$card['series']"
                            :icon="$card['icon']"
                            :featured="$loop->index === 1"
                            class="h-full transition group-hover:brightness-110" />
        </a>
    @endforeach
</div>
