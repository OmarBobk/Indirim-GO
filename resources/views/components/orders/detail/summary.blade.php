@props([
    'orderNumber',
    /** @var array{label: string, color: string} $paymentStatus */
    'paymentStatus',
    'showPrices' => true,
    'formattedTotal' => null,
    'createdLabel',
])

<h2 class="mb-3 font-bold">{{ __('main.storefront_payment_summary') }}</h2>
<div class="grid gap-2 text-sm customer-page-muted">
    <div class="flex items-center justify-between gap-2 border-b pb-2 last:border-0 last:pb-0">
        <span>{{ __('messages.order_number') }}</span>
        <span class="font-medium text-zinc-700 dark:text-zinc-200">
            <bdi class="[overflow-wrap:anywhere]">{{ $orderNumber }}</bdi>
        </span>
    </div>
    <div class="flex items-center justify-between gap-2 border-b pb-2 last:border-0 last:pb-0">
        <span>{{ __('messages.payment_status') }}</span>
        <flux:badge color="{{ $paymentStatus['color'] }}" size="sm">
            {{ $paymentStatus['label'] }}
        </flux:badge>
    </div>
    <div class="flex items-center justify-between gap-2 border-b pb-2 last:border-0 last:pb-0">
        <span>{{ __('messages.total') }}</span>
        @if ($showPrices)
        <span class="font-medium text-zinc-700 dark:text-zinc-200" dir="ltr">
            {{ $formattedTotal }}
        </span>
        @else
        <span class="font-medium text-zinc-500 dark:text-zinc-400">—</span>
        @endif
    </div>
    <div class="flex items-center justify-between gap-2 border-b pb-2 last:border-0 last:pb-0">
        <span>{{ __('messages.created') }}</span>
        <span class="font-medium text-zinc-700 dark:text-zinc-200">
            {{ $createdLabel }}
        </span>
    </div>
</div>
