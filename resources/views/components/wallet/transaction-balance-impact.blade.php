@props([
    'detail' => [],
])

@php
    $detail = is_array($detail) ? $detail : [];
    $before = is_array($detail['balance_before'] ?? null) ? $detail['balance_before'] : [];
    $after = is_array($detail['balance_after'] ?? null) ? $detail['balance_after'] : [];
    $hasSnapshots = (bool) ($detail['has_balance_snapshots'] ?? false);
@endphp

<section
    class="storefront-card storefront-card--pad-md"
    data-test="transaction-balance-impact"
    aria-labelledby="transaction-balance-heading"
>
    <h2 id="transaction-balance-heading" class="storefront-type-section">
        {{ __('messages.transaction_balance_impact') }}
    </h2>

    @if ($hasSnapshots)
        <dl class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800">
            <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_balance_before') }}</dt>
                <dd class="min-w-0 break-words text-start text-sm font-medium tabular-nums text-zinc-900 dark:text-zinc-100"><bdi dir="ltr">
                    {{ $before['formatted'] ?? '—' }}
                </bdi></dd>
            </div>
            <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_balance_after') }}</dt>
                <dd class="min-w-0 break-words text-start text-sm font-medium tabular-nums text-zinc-900 dark:text-zinc-100"><bdi dir="ltr">
                    {{ $after['formatted'] ?? '—' }}
                </bdi></dd>
            </div>
        </dl>
    @else
        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-300" data-test="transaction-balances-unavailable">
            {{ $detail['balances_unavailable_label'] ?? __('messages.transaction_balances_unavailable') }}
        </p>
    @endif
</section>
