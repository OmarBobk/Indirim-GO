@php
    $overlayPid = (int) $product['id'];
    $overlayQuote = $packageOverlayLivePrices[$overlayPid] ?? [];
    $overlayError = $overlayQuote['error'] ?? null;
    $overlayPerUnit = $overlayQuote['per_unit'] ?? null;
    $overlayRowStep = max(1, (int) ($product['custom_amount_step'] ?? 1));
    $overlayRowEstimateConfig = [
        'rate' => $overlayPerUnit !== null ? (float) $overlayPerUnit : null,
        'pricingContext' => $packageOverlayClientPricingContexts[$overlayPid] ?? null,
        'serverError' => $overlayError,
        'amountMin' => $product['custom_amount_min'] ?? null,
        'amountMax' => $product['custom_amount_max'] ?? null,
        'amountStep' => $overlayRowStep,
        'maskDec' => $bnMaskDec,
        'maskThousands' => $bnMaskThousands,
        'initialAmount' => (int) ($product['custom_amount_min'] ?? $product['custom_amount_step'] ?? 1),
        'messages' => [
            'enter_amount' => __('messages.buy_now_estimate_enter_amount'),
            'below_min' => __('messages.buy_now_estimate_below_min', ['min' => $product['custom_amount_min'] ?? 0]),
            'above_max' => ($product['custom_amount_max'] ?? null) !== null
                ? __('messages.buy_now_estimate_above_max', ['max' => $product['custom_amount_max']])
                : '',
            'bad_step' => __('messages.buy_now_estimate_bad_step', [
                'step' => $overlayRowStep,
                'step2' => $overlayRowStep * 2,
                'step3' => $overlayRowStep * 3,
            ]),
            'price_unavailable' => __('messages.buy_now_estimate_price_unavailable'),
        ],
        'product' => $product,
    ];
@endphp
<div
    x-data="packageOverlayCustomAmountRow({!! \Illuminate\Support\Js::from($overlayRowEstimateConfig)->toHtml() !!})"
    @class(['flex flex-col gap-3 text-sm text-zinc-900 dark:text-zinc-100',
        'rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-800' => ! $summaryLayout])
    wire:key="package-product-{{ $product['id'] }}"
>
    @unless ($summaryLayout)
        <div class="text-base font-semibold leading-snug text-zinc-900 dark:text-zinc-100">
            {{ $product['name'] }}
        </div>
    @endunless
    <div @class(['flex flex-col gap-3', 'lg:flex-row lg:items-start lg:gap-6' => ! $summaryLayout])>
        <div class="w-full min-w-0 max-w-xs space-y-1">
            <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400" for="package-overlay-amount-{{ $overlayPid }}">
                {{ __('messages.quantity').(! empty($product['amount_unit_label']) ? ' ('.$product['amount_unit_label'].')' : '') }}
            </label>
            <input
                id="package-overlay-amount-{{ $overlayPid }}"
                type="text"
                inputmode="numeric"
                aria-describedby="package-overlay-quantity-limits-{{ $overlayPid }}"
                dir="{{ $bnHtmlDir }}"
                class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 shadow-sm outline-none transition focus:border-(--color-accent) dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                x-mask:dynamic="$money($input, '{{ $bnMaskDec }}', '{{ $bnMaskThousands }}', 0)"
                x-model="amountInputStr"
            />
            <p id="package-overlay-quantity-limits-{{ $overlayPid }}" class="text-[11px] leading-relaxed text-zinc-500 dark:text-zinc-400">
                <bdi>{{ isset($product['custom_amount_min']) ? number_format($product['custom_amount_min'], 0, '', $bnMaskThousands) : '—' }}–{{ isset($product['custom_amount_max']) ? number_format($product['custom_amount_max'], 0, '', $bnMaskThousands) : '—' }}</bdi>
                @if ($overlayRowStep > 1)
                    · {{ __('messages.custom_amount_step') }} <bdi>{{ number_format($overlayRowStep, 0, '', $bnMaskThousands) }}</bdi>
                @endif
            </p>
        </div>
        @if(\App\Models\WebsiteSetting::getPricesVisible())
            <div
                data-mobile-quote
                class="flex w-full min-w-0 flex-1 gap-3 rounded-xl border px-4 py-3 transition-[box-shadow,border-color,background-color] duration-200 lg:max-w-sm"
                x-bind:class="{
                    'border-zinc-200 bg-zinc-50/80 dark:border-zinc-700 dark:bg-zinc-800/50': estimateCardEmphasis === 'neutral' || estimateCardEmphasis === 'success',
                    'border-rose-400/90 bg-gradient-to-br from-rose-50 via-white to-rose-50/80 shadow-md shadow-rose-200/40 ring-2 ring-rose-300/70 dark:border-rose-700 dark:from-rose-950/50 dark:via-zinc-900/60 dark:to-rose-950/30 dark:shadow-rose-950/30 dark:ring-rose-800/60': estimateCardEmphasis === 'attention',
                    'border-red-400/90 bg-gradient-to-br from-red-50 via-white to-red-50/80 shadow-md shadow-red-200/40 ring-2 ring-red-300/70 dark:border-red-800 dark:from-red-950/45 dark:via-zinc-900/60 dark:to-red-950/30 dark:shadow-red-950/30 dark:ring-red-900/50': estimateCardEmphasis === 'error',
                }"
            >
                <span
                    class="mt-0.5 shrink-0"
                    x-show="estimateCardEmphasis === 'attention'"
                    x-cloak
                    aria-hidden="true"
                >
                    <flux:icon icon="exclamation-triangle" class="size-5 text-rose-600 dark:text-rose-400" />
                </span>
                <span
                    class="mt-0.5 shrink-0"
                    x-show="estimateCardEmphasis === 'error'"
                    x-cloak
                    aria-hidden="true"
                >
                    <flux:icon icon="exclamation-circle" class="size-5 text-red-600 dark:text-red-400" />
                </span>
                <div class="min-w-0 flex-1 space-y-3" data-mobile-quote-values>
                    <div data-mobile-quote-line>
                        <div
                            class="text-[10px] font-semibold uppercase tracking-wide"
                            x-bind:class="{
                                'text-zinc-500 dark:text-zinc-400': estimateCardEmphasis === 'neutral' || estimateCardEmphasis === 'success',
                                'text-rose-800 dark:text-rose-200': estimateCardEmphasis === 'attention',
                                'text-red-800 dark:text-red-200': estimateCardEmphasis === 'error',
                            }"
                        >
                            {{ __('messages.unit_price') }}
                        </div>
                        <div class="mt-0.5 tabular-nums text-sm font-semibold text-zinc-900 dark:text-zinc-100" dir="{{ $bnNumericDir }}">
                            <span
                                x-show="! serverError && payableRate !== null && payableRate !== undefined"
                                class="inline-flex flex-wrap items-baseline gap-x-1"
                            >
                                <span x-text="formatPerUnitRate(payableRate)"></span>
                                @if (! empty($product['amount_unit_label']))
                                    <span class="text-xs font-normal text-zinc-500 dark:text-zinc-400">/ {{ $product['amount_unit_label'] }}</span>
                                @endif
                            </span>
                            <span
                                x-show="serverError || payableRate === null || payableRate === undefined"
                                class="text-sm font-normal text-zinc-500 dark:text-zinc-400"
                            >—</span>
                        </div>
                    </div>
                    <div data-mobile-quote-total data-mobile-quote-line>
                        <div
                            class="text-[10px] font-semibold uppercase tracking-wide"
                            x-bind:class="{
                                'text-zinc-500 dark:text-zinc-400': estimateCardEmphasis === 'neutral' || estimateCardEmphasis === 'success',
                                'text-rose-800 dark:text-rose-200': estimateCardEmphasis === 'attention',
                                'text-red-800 dark:text-red-200': estimateCardEmphasis === 'error',
                            }"
                        >
                            {{ __('messages.estimated_total') }}
                        </div>
                        <div class="mt-1 min-h-[2rem] tabular-nums text-xl font-bold text-(--color-accent)" dir="{{ $bnNumericDir }}">
                            <span
                                x-show="serverError"
                                x-text="serverError"
                                class="block text-sm font-semibold text-red-700 dark:text-red-300"
                            ></span>
                            <span
                                x-show="! serverError && estimatedFinal !== null"
                                x-text="formatMoney(estimatedFinal)"
                                class="block"
                            ></span>
                            <span
                                x-show="! serverError && estimatedFinal === null"
                                x-text="estimateHintText"
                                class="block text-sm leading-snug"
                                x-bind:class="{
                                    'font-normal text-zinc-500 dark:text-zinc-400': estimateCardEmphasis === 'neutral',
                                    'font-semibold text-rose-800 dark:text-rose-200': estimateCardEmphasis === 'attention',
                                }"
                            ></span>
                        </div>
                    </div>
                    <p
                        data-mobile-quote-note
                        class="text-[10px] leading-relaxed"
                        x-bind:class="{
                            'text-zinc-500 dark:text-zinc-400': estimateCardEmphasis === 'neutral' || estimateCardEmphasis === 'success',
                            'text-rose-700/90 dark:text-rose-300/90': estimateCardEmphasis === 'attention',
                            'text-red-700/85 dark:text-red-300/90': estimateCardEmphasis === 'error',
                        }"
                    >
                        {{ __('messages.live_price_checkout_hint') }}
                    </p>
                </div>
            </div>
        @endif
        <div @class(['flex w-full gap-2', 'flex-col-reverse customer-store-picker-actions' => $summaryLayout, 'flex-wrap items-center lg:w-auto lg:flex-col lg:items-stretch' => ! $summaryLayout])>
            <flux:button
                type="button"
                variant="outline"
                size="sm"
                @class(['min-h-11 flex-1 lg:flex-none', 'customer-store-secondary' => $summaryLayout])
                x-on:click="
                    $store.cart.add(product, qty);
                    const item = $store.cart.items.find((entry) => entry.id === product.id);
                    if (item && digitsParsed > 0) {
                        item.quantity = 1;
                        item.requested_amount = digitsParsed;
                        item.requested_amount_input = $store.cart.formatGroupedIntegerForAmount(digitsParsed);
                        delete $store.cart.customAmountErrors[product.id];
                        if (estimatedFinal !== null) {
                            item.price = Number(estimatedFinal);
                            if (digitsParsed > 0) {
                                item.custom_unit_rate = Math.round((Number(estimatedFinal) / digitsParsed) * 1e8) / 1e8;
                            }
                        }
                        $store.cart.persist();
                        $wire.repriceCustomAmount(product.id, digitsParsed);
                    }
                    qty = 1;
                "
            >
                {{ __('main.add_to_cart') }}
            </flux:button>
            <flux:button
                type="button"
                variant="primary"
                size="sm"
                wire:loading.attr="disabled"
                wire:target="openBuyNow"
                @class(['min-h-11 flex-1 lg:flex-none', 'customer-store-primary' => $summaryLayout])
                x-on:click="$wire.openBuyNow({{ $product['id'] }}, true, 1, digitsParsed)"
            >
                {{ __($summaryLayout ? 'main.storefront_continue_order' : 'main.buy_now') }}
            </flux:button>
        </div>
    </div>
</div>
