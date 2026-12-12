@props(['products', 'pricesVisible'])

@php
    $customMode = \App\Enums\ProductAmountMode::Custom->value;
    $hasCustom = collect($products)->contains(fn (array $product): bool => ($product['amount_mode'] ?? null) === $customMode);
@endphp

<div
    {{ $attributes->class('grid gap-3 lg:gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(15rem,18rem)]') }}
    data-test="desktop-fixed-package-picker"
    x-data="{
        products: @js($products),
        selectedIndex: 0,
        qty: 1,
        get selected() { return this.products[this.selectedIndex]; },
        get isCustom() { return this.selected.amount_mode === @js($customMode); },
        get fixedQuantity() { return Math.max(1, parseInt(this.qty, 10) || 1); },
    }"
    x-init="$watch('selectedIndex', () => qty = 1)"
>
    <section class="customer-store-picker-panel min-w-0 rounded-xl border border-zinc-200 bg-white p-3 sm:p-4 dark:border-zinc-700 dark:bg-zinc-900"
             @if (count($products) === 1) data-mobile-single-option @endif
             aria-labelledby="desktop-package-options">
        <h2 id="desktop-package-options" class="customer-store-panel-title mb-3 text-lg font-bold">{{ __('main.storefront_choose_package') }}</h2>
        <fieldset class="customer-store-picker-options grid gap-2">
            <legend class="sr-only">{{ __('main.storefront_choose_package') }}</legend>
            @foreach ($products as $index => $product)
                <label class="customer-store-picker-option relative flex min-h-12 cursor-pointer items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 font-semibold has-checked:border-amber-400 has-checked:bg-amber-50 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent dark:border-zinc-700 dark:has-checked:border-amber-700 dark:has-checked:bg-amber-950">
                    <input type="radio" name="desktop-package-option" value="{{ $index }}"
                           class="sr-only" x-model.number="selectedIndex" @checked($index === 0) />
                    <span class="flex min-w-0 items-center gap-2">
                        <span aria-hidden="true" class="grid size-4 shrink-0 place-items-center rounded-full border border-current">
                            <span class="size-2 rounded-full bg-current" x-show="selectedIndex === {{ $index }}" x-cloak></span>
                        </span>
                        <bdi class="min-w-0 [overflow-wrap:anywhere]">{{ $product['name'] }}</bdi>
                    </span>
                    @if (($product['amount_mode'] ?? null) === $customMode)
                        <span class="max-w-[40%] shrink-0 text-end text-xs font-medium leading-snug text-zinc-600 dark:text-zinc-400">{{ __('messages.amount_mode_custom') }}</span>
                    @elseif ($pricesVisible)
                        <bdi class="shrink-0 tabular-nums" x-text="$store.cart.format(Number(products[{{ $index }}].price))"></bdi>
                    @endif
                </label>
            @endforeach
        </fieldset>
    </section>

    <section class="customer-store-picker-panel customer-store-picker-summary h-fit rounded-xl border border-zinc-200 bg-white p-3 sm:p-4 dark:border-zinc-700 dark:bg-zinc-900"
             data-mobile-summary
             @if (count($products) > 1) x-bind:data-mobile-fixed-summary="isCustom ? 'false' : 'true'" @endif
             aria-labelledby="desktop-order-summary">
        <h2 id="desktop-order-summary" data-mobile-summary-heading class="customer-store-panel-title mb-3 text-lg font-bold">{{ __('main.storefront_order_summary') }}</h2>
        <div class="space-y-3" aria-live="polite">
            <p class="font-semibold" dir="auto" x-text="selected.name">{{ $products[0]['name'] }}</p>
            @if ($pricesVisible)
                <p x-show="!isCustom" @if (($products[0]['amount_mode'] ?? null) === $customMode) x-cloak @endif class="flex items-center justify-between gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <span class="text-sm">{{ __($hasCustom ? 'messages.unit_price' : 'main.storefront_unit_total') }}</span>
                    <bdi class="customer-store-total text-xl font-bold tabular-nums" x-text="$store.cart.format(Number(selected.price))"></bdi>
                </p>
            @endif
        </div>
        <div x-show="!isCustom" @if (($products[0]['amount_mode'] ?? null) === $customMode) x-cloak @endif class="customer-store-picker-actions mt-3 grid gap-2 lg:mt-4">
            @if ($hasCustom)
                <label class="flex items-center justify-between gap-2 text-sm font-medium">
                    <span>{{ __('messages.quantity') }}</span>
                    <input type="number" min="1" step="1" inputmode="numeric" x-model.number="qty"
                           class="w-24 rounded-lg border border-zinc-200 bg-white px-2 py-2 text-center dark:border-zinc-700 dark:bg-zinc-900">
                </label>
            @endif
            <flux:button type="button" variant="primary" class="customer-store-primary" wire:loading.attr="disabled" wire:target="openBuyNow"
                         x-on:click="$wire.openBuyNow(selected.id, true, fixedQuantity, null)">
                {{ __('main.storefront_continue_order') }}
            </flux:button>
            <flux:button type="button" variant="outline" class="customer-store-secondary" data-test="desktop-package-add-to-cart" x-on:click="$store.cart.add(selected, fixedQuantity)">
                {{ __('main.add_to_cart') }}
            </flux:button>
        </div>
        @if ($hasCustom)
            <div class="mt-3" x-show="isCustom" @if (($products[0]['amount_mode'] ?? null) !== $customMode) x-cloak @endif>
                {{ $slot }}
            </div>
        @endif
    </section>
</div>
