@props([
    'direction' => 'all',
    'type' => 'all',
    'search' => '',
    'dateFrom' => '',
    'dateTo' => '',
    'showCommission' => false,
    'hasActive' => false,
])

@php
    $directionOptions = [
        'all' => __('messages.financial_ledger_filter_all'),
        'credit' => __('messages.financial_ledger_filter_money_in'),
        'debit' => __('messages.financial_ledger_filter_money_out'),
    ];

    $typeOptions = [
        'all' => __('messages.financial_ledger_filter_all_types'),
        'purchase' => __('messages.financial_ledger_filter_purchases'),
        'topup' => __('messages.financial_ledger_filter_topups'),
        'refund' => __('messages.financial_ledger_filter_refunds'),
        'adjustment' => __('messages.financial_ledger_filter_adjustments'),
    ];

    if ($showCommission) {
        $typeOptions['commission_credit'] = __('messages.financial_ledger_filter_commission');
    }
    $applied = array_filter([
        'direction' => $direction !== 'all' ? ($directionOptions[$direction] ?? null) : null,
        'type' => $type !== 'all' ? ($typeOptions[$type] ?? null) : null,
        'dateFrom' => filled($dateFrom) ? __('messages.financial_ledger_date_from').' '.$dateFrom : null,
        'dateTo' => filled($dateTo) ? __('messages.financial_ledger_date_to').' '.$dateTo : null,
    ]);
@endphp

<div class="space-y-3" data-test="financial-ledger-filters" x-data="{ filtersOpen: false }">
    <div class="flex items-end gap-2">
        <div class="min-w-0 flex-1">
            <label for="ledger-search" class="sr-only">{{ __('messages.financial_ledger_search_label') }}</label>
            <flux:input
                id="ledger-search"
                type="search"
                wire:model.live.debounce.400ms="search"
                :placeholder="__('messages.financial_ledger_search_placeholder')"
                data-test="financial-ledger-search"
            />
        </div>
        <button
            type="button"
            class="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800 sm:hidden"
            x-on:click="filtersOpen = !filtersOpen"
            x-bind:aria-expanded="filtersOpen ? 'true' : 'false'"
            aria-expanded="false"
            aria-controls="ledger-advanced-filters"
            data-test="ledger-filters-toggle"
        >
            <flux:icon name="funnel" variant="mini" class="size-4" aria-hidden="true" />
            {{ __('messages.financial_ledger_filter_toggle') }}
        </button>
    </div>
    <div
        id="ledger-advanced-filters"
        class="hidden space-y-3 rounded-xl border border-zinc-200 bg-white/60 p-3 dark:border-zinc-700 dark:bg-zinc-900/60 sm:block sm:p-4"
        x-bind:class="{ 'hidden': !filtersOpen, 'block': filtersOpen }"
        data-test="ledger-advanced-filters"
    >
        <nav
            class="flex flex-wrap gap-2"
            aria-label="{{ __('messages.financial_ledger_filters_label') }}"
            data-test="financial-ledger-direction-filters"
        >
            @foreach ($directionOptions as $value => $label)
                @php $isActive = $direction === $value; @endphp
                <button
                    type="button"
                    wire:click="setDirection('{{ $value }}')"
                    @class([
                        'customer-view-toggle min-h-11 rounded-lg border px-4 py-2 text-sm font-semibold transition data-loading:pointer-events-none data-loading:opacity-60',
                        'border-(--color-accent) bg-(--color-accent) text-(--color-accent-foreground)' => $isActive,
                        'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200' => ! $isActive,
                    ])
                    aria-pressed="{{ $isActive ? 'true' : 'false' }}"
                    data-test="ledger-direction-{{ $value }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        <nav
            class="flex flex-wrap gap-2"
            aria-label="{{ __('messages.financial_ledger_type_filters_label') }}"
            data-test="financial-ledger-type-filters"
        >
            @foreach ($typeOptions as $value => $label)
                @php $isActive = $type === $value; @endphp
                <button
                    type="button"
                    wire:click="setType('{{ $value }}')"
                    @class([
                        'customer-view-toggle min-h-11 rounded-lg border px-3 py-1.5 text-sm font-medium transition data-loading:pointer-events-none data-loading:opacity-60',
                        'border-(--color-accent) bg-(--color-accent)/15 text-zinc-900 dark:text-zinc-100' => $isActive,
                        'border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' => ! $isActive,
                    ])
                    aria-pressed="{{ $isActive ? 'true' : 'false' }}"
                    data-test="ledger-type-{{ $value }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        <div class="grid grid-cols-[repeat(2,minmax(0,1fr))] gap-3 sm:max-w-lg">
            <div class="min-w-0 self-end">
                <label for="ledger-from" class="mb-1 block text-xs">{{ __('messages.financial_ledger_date_from') }}</label>
                <flux:input
                    id="ledger-from"
                    type="date"
                    wire:model.live="dateFrom"
                    data-test="financial-ledger-date-from"
                />
            </div>
            <div class="min-w-0 self-end">
                <label for="ledger-to" class="mb-1 block text-xs">{{ __('messages.financial_ledger_date_to') }}</label>
                <flux:input
                    id="ledger-to"
                    type="date"
                    wire:model.live="dateTo"
                    data-test="financial-ledger-date-to"
                />
            </div>
        </div>
    </div>

    @if ($hasActive)
        <div class="flex flex-wrap items-center gap-2" data-test="ledger-applied-filters">
            @foreach ($applied as $key => $label)
                <button
                    type="button"
                    wire:click="$set('{{ $key }}', '{{ in_array($key, ['direction', 'type'], true) ? 'all' : '' }}')"
                    class="inline-flex min-h-11 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-semibold hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:bg-zinc-800"
                    aria-label="{{ __('messages.financial_ledger_remove_filter', ['name' => $label]) }}"
                    data-test="ledger-remove-{{ $key }}"
                >
                    <bdi>{{ $label }}</bdi>
                    <flux:icon name="x-mark" variant="mini" class="size-4 shrink-0" aria-hidden="true" />
                </button>
            @endforeach
            <button
                type="button"
                wire:click="clearFilters"
                class="min-h-11 px-2 text-sm font-medium text-zinc-800 underline underline-offset-4 dark:text-zinc-200"
                data-test="financial-ledger-clear-filters"
            >
                {{ __('messages.financial_ledger_clear_filters') }}
            </button>
        </div>
    @endif
</div>
