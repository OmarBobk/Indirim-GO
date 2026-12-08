@props([
    'item' => [],
])

@php
    $item = is_array($item) ? $item : [];
    $isCredit = (bool) ($item['amount']['is_credit'] ?? false);
    $amountClass = $isCredit
        ? 'text-emerald-700 dark:text-emerald-400'
        : 'text-red-700 dark:text-red-400';
    $href = $item['href'] ?? null;
    $sourceHref = $item['source_href'] ?? null;
@endphp

<li
    {{ $attributes->class(['grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2 gap-y-1 py-3 sm:gap-x-3']) }}
    data-test="financial-ledger-row"
    data-tx-type="{{ $item['type'] ?? '' }}"
    data-tx-direction="{{ $item['direction'] ?? '' }}"
>
    <div class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" aria-hidden="true">
        <flux:icon :name="$item['icon'] ?? 'banknotes'" variant="mini" class="size-4" />
    </div>

    <div class="min-w-0 break-words">
        <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
            @if (is_string($href) && $href !== '')
                <a href="{{ $href }}" wire:navigate class="underline-offset-4 hover:underline"
                    data-test="financial-ledger-detail-link">{{ $item['type_label'] ?? '' }}</a>
            @else
                {{ $item['type_label'] ?? '' }}
            @endif
        </p>
        <p class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-300">
            <x-wallet.transaction-time :value="$item['occurred_at'] ?? null" />
            <span class="mt-1 block break-all font-mono"><bdi dir="ltr">{{ $item['public_reference'] ?? '' }}</bdi></span>
        </p>
        @if (! empty($item['description']))
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $item['description'] }}</p>
        @endif
        @if (is_string($sourceHref) && $sourceHref !== '' && ! empty($item['source_destination_label']))
            <a href="{{ $sourceHref }}" wire:navigate class="customer-wallet-link mt-1 inline-block text-xs"
                data-test="financial-ledger-source-destination">{{ $item['source_destination_label'] }}</a>
        @endif
    </div>

    <div class="max-w-28 break-all text-end sm:max-w-48">
        <p class="text-sm font-semibold tabular-nums {{ $amountClass }}">
            <bdi dir="ltr">{{ $item['amount']['formatted'] ?? '—' }}</bdi>
            <span class="sr-only">{{ $item['direction_label'] ?? '' }}</span>
        </p>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            {{ $item['status_label'] ?? '' }}
        </p>
    </div>
</li>
