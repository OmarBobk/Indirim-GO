@props([
    'detail' => [],
])

@php
    $detail = is_array($detail) ? $detail : [];
    $source = is_array($detail['source'] ?? null) ? $detail['source'] : [];
@endphp

<section
    class="storefront-card storefront-card--pad-md"
    data-test="transaction-source"
    aria-labelledby="transaction-source-heading"
>
    <h2 id="transaction-source-heading" class="storefront-type-section">
        {{ $source['heading'] ?? __('messages.transaction_source_heading') }}
    </h2>

    @if (! empty($source['unavailable']))
        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-300" data-test="transaction-source-unavailable">
            {{ $source['unavailable_label'] ?? __('messages.transaction_related_unavailable') }}
        </p>
    @else
        <dl class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800">
            @if (! empty($source['title']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_related_source') }}</dt>
                    <dd class="min-w-0 break-words text-start text-sm text-zinc-900 dark:text-zinc-100">{{ $source['title'] }}</dd>
                </div>
            @endif
            @if (! empty($source['order_number']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_related_order') }}</dt>
                    <dd class="min-w-0 break-words text-start font-mono text-sm text-zinc-900 dark:text-zinc-100"><bdi dir="ltr">{{ $source['order_number'] }}</bdi></dd>
                </div>
            @endif
            @if (! empty($source['topup_public_ref']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_related_topup') }}</dt>
                    <dd class="min-w-0 break-words text-start font-mono text-sm text-zinc-900 dark:text-zinc-100"><bdi dir="ltr">{{ $source['topup_public_ref'] }}</bdi></dd>
                </div>
            @endif
            @if (! empty($source['refund_public_ref']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_related_refund') }}</dt>
                    <dd class="min-w-0 break-words text-start font-mono text-sm text-zinc-900 dark:text-zinc-100"><bdi dir="ltr">{{ $source['refund_public_ref'] }}</bdi></dd>
                </div>
            @endif
            @if (! empty($source['payment_method']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_payment_method') }}</dt>
                    <dd class="min-w-0 break-words text-start text-sm text-zinc-900 dark:text-zinc-100">{{ $source['payment_method'] }}</dd>
                </div>
            @endif
            @if (! empty($source['product_label']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_product_summary') }}</dt>
                    <dd class="min-w-0 break-words text-start text-sm text-zinc-900 dark:text-zinc-100">{{ $source['product_label'] }}</dd>
                </div>
            @endif
            @if (! empty($source['customer_reason']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.transaction_adjustment_reason') }}</dt>
                    <dd class="min-w-0 break-words text-start text-sm text-zinc-900 dark:text-zinc-100">{{ $source['customer_reason'] }}</dd>
                </div>
            @endif
            @if (! empty($source['description']))
                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 py-2">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('messages.details') }}</dt>
                    <dd class="min-w-0 break-words text-start text-sm text-zinc-900 dark:text-zinc-100">{{ $source['description'] }}</dd>
                </div>
            @endif
        </dl>

        @if (! empty($source['href']) && ! empty($source['destination_label']))
            <p class="mt-4 transaction-detail-no-print">
                <a
                    href="{{ $source['href'] }}"
                    wire:navigate
                    class="inline-flex min-h-11 items-center rounded-lg border border-zinc-200 px-3 text-sm font-semibold text-zinc-800 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-100 dark:hover:bg-zinc-800"
                    data-test="transaction-source-link"
                >
                    {{ $source['destination_label'] }}
                </a>
            </p>
        @endif
    @endif
</section>
