@props([
    'href',
    'formattedTotal',
    'orderNumber',
    'formattedDate',
    /** @var array{label: string, color: string, progress: int} $status */
    'status',
    /** @var array{lines: int, units: int} $summary */
    'summary',
    /** @var array<int, array<string, mixed>> $lines */
    'lines',
    'showPrices' => true,
    /** @var array{kind: 'badge', label: string, color: string}|array{kind: 'action', label: string, orderId: int}|null $refundSummary */
    'refundSummary' => null,
])

@php
    $leadLine = $lines[0] ?? [];
    $hasRefundAction = ($refundSummary['kind'] ?? null) === 'action'
        && isset($refundSummary['orderId'], $refundSummary['label']);
@endphp

<article
    class="storefront-card storefront-card--pad-none customer-order-card overflow-hidden"
    data-test="order-card"
    data-section="orders-card"
>
    <div class="customer-order-columns p-3 lg:p-4">
        {{-- 1. Status --}}
        <div class="customer-order-status flex flex-wrap items-center gap-1" data-test="order-card-status">
            <flux:badge color="{{ $status['color'] }}" class="text-xs font-semibold">
                {{ $status['label'] }}
            </flux:badge>
            @if (is_array($refundSummary) && ($refundSummary['kind'] ?? null) === 'badge' && isset($refundSummary['label'], $refundSummary['color']))
                <flux:badge color="{{ $refundSummary['color'] }}" class="text-xs font-semibold">
                    {{ $refundSummary['label'] }}
                </flux:badge>
            @endif
        </div>

        <div class="customer-order-product flex min-w-0 items-center gap-2.5" data-test="order-card-lines">
            <div class="size-10 shrink-0 overflow-hidden rounded-lg lg:hidden">
                <x-storefront.catalog-image :src="filled($leadLine['image'] ?? null) ? asset($leadLine['image']) : null" />
            </div>
            <div class="min-w-0">
                <p class="line-clamp-2 text-sm font-semibold [overflow-wrap:anywhere]"><bdi>{{ $leadLine['title'] ?? '—' }}</bdi></p>
                @if ($summary['lines'] > 1)
                    <p class="customer-page-muted text-xs">{{ __('messages.orders_card_summary', ['lines' => $summary['lines'], 'units' => $summary['units']]) }}</p>
                @elseif (! empty($leadLine['custom_amount']))
                    <p class="customer-page-muted line-clamp-1 text-xs lg:hidden">{{ $leadLine['custom_amount'] }}</p>
                @endif
            </div>
        </div>

        {{-- 3. Time + order number --}}
        <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm" data-test="order-card-meta">
            <p class="customer-order-number font-semibold text-zinc-800 [overflow-wrap:anywhere] dark:text-zinc-200"><bdi>
                {{ $orderNumber }}
            </bdi></p>
            <p class="customer-order-date customer-page-muted text-xs">
                {{ $formattedDate }}
            </p>
        </div>

        {{-- 4. Total / payment --}}
        <div class="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-0.5" data-test="order-card-total">
            <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 lg:hidden dark:text-zinc-400">
                {{ __('messages.total') }}
            </p>
            @if ($showPrices)
                <p class="text-sm font-bold tabular-nums text-zinc-900 [overflow-wrap:anywhere] dark:text-zinc-100" dir="ltr">
                    {{ $formattedTotal }}
                </p>
            @else
                <p class="text-sm font-bold text-zinc-500 dark:text-zinc-400">—</p>
            @endif
        </div>

        <footer @class(['customer-order-actions', 'customer-order-actions--refund' => $hasRefundAction]) data-test="order-card-actions">
            <div class="flex flex-wrap items-center gap-2">
                @if ($hasRefundAction)
                    <flux:button
                        type="button"
                        variant="primary"
                        size="sm"
                        wire:click.stop="requestRefundForOrder({{ (int) $refundSummary['orderId'] }})"
                        wire:loading.attr="disabled"
                        wire:target="requestRefundForOrder"
                        class="relative z-10 min-h-11 !bg-accent !text-accent-foreground hover:!bg-accent-hover"
                        data-test="order-card-request-refund"
                    >
                        {{ $refundSummary['label'] }}
                    </flux:button>
                @endif
                <a
                    href="{{ $href }}"
                    wire:navigate
                    class="customer-order-open inline-flex min-h-11 items-center gap-1 rounded-lg border px-2.5 text-sm font-semibold"
                    aria-label="{{ __('messages.orders_open_number', ['number' => $orderNumber]) }}"
                    data-test="order-card-cta"
                >
                    <span class="hidden lg:inline">{{ __('messages.view_order') }}</span>
                    <flux:icon icon="chevron-right" class="size-4 shrink-0 rtl:rotate-180" aria-hidden="true" />
                </a>
            </div>
        </footer>
    </div>
</article>
