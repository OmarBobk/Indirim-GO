@props([
    'inputId' => 'storefront-package-search-input',
    'placeholder' => null,
    'size' => 'default',
])
@php
    $pricesVisible = \App\Models\WebsiteSetting::getPricesVisible();
    $placeholderText = $placeholder ?? __('main.search_packages_placeholder');
    $isHero = $size === 'hero';
    $listboxId = 'storefront-package-search-results-'.$inputId;
@endphp
<div
    class="relative w-full"
    x-data="storefrontPackageSearch({
        searchUrl: @js(route('api.storefront.packages.search')),
        minLength: 2,
        pricesVisible: @js($pricesVisible),
        inputId: @js($inputId),
        homeUrl: @js(route('home')),
        strings: {
            noResults: @js(__('main.package_search_no_results')),
            error: @js(__('main.package_search_error')),
            typeMore: @js(__('main.package_search_type_more')),
            loading: @js(__('main.package_search_loading')),
            optionsLabel: @js(__('main.package_search_options')),
            fromPrice: @js(__('main.package_search_from_price')),
            resultsCount: @js(__('main.package_search_results_count')),
        },
    })"
    x-on:keydown.escape.window="closePanel()"
    x-on:click.outside="closePanel()"
    x-on:focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) closePanel()"
>
    <div class="relative">
        <flux:icon
            icon="magnifying-glass"
            aria-hidden="true"
            @class([
                'pointer-events-none absolute start-3.5 top-1/2 z-10 -translate-y-1/2 text-zinc-400',
                'size-6' => $isHero,
                'size-5' => ! $isHero,
            ])
        />
        <input
            id="{{ $inputId }}"
            type="search"
            x-bind:value="query"
            x-on:focus="onFocus()"
            x-on:input="updateQuery($event.target.value)"
            x-on:keydown="onKeydown($event)"
            autocomplete="off"
            autocorrect="off"
            spellcheck="false"
            placeholder="{{ $placeholderText }}"
            @class([
                'storefront-package-search-input w-full border bg-white text-zinc-900 transition-[border-color,box-shadow] focus:outline-none dark:bg-zinc-800 dark:text-zinc-100',
                'rounded-xl border-zinc-300 py-3.5 ps-12 pe-12 text-base shadow-md focus:border-(--color-accent) focus:ring-2 focus:ring-(--color-accent)/30 dark:border-zinc-500' => $isHero,
                'rounded-lg border-zinc-200 py-2.5 ps-10 pe-10 text-sm shadow-sm focus:border-(--color-accent) focus:ring-2 focus:ring-(--color-accent)/30 dark:border-zinc-600' => ! $isHero,
            ])
            aria-label="{{ $placeholderText }}"
            aria-expanded="false"
            x-bind:aria-expanded="panelOpen ? 'true' : 'false'"
            aria-controls="{{ $listboxId }}"
            x-bind:aria-activedescendant="activeDescendantId"
            role="combobox"
            aria-autocomplete="list"
            aria-haspopup="listbox"
            data-event="package-search-input"
            @if ($isHero) data-search-size="hero" @endif
        />
        <button
            type="button"
            x-show="query.length > 0"
            x-on:click="clear(); document.getElementById(inputId)?.focus()"
            x-cloak
            @class([
                'absolute end-2 top-1/2 z-10 flex -translate-y-1/2 cursor-pointer items-center justify-center rounded-full text-zinc-500 transition-colors hover:bg-zinc-100 hover:text-zinc-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40 dark:hover:bg-zinc-700 dark:hover:text-zinc-200',
                'size-10' => $isHero,
                'size-8' => ! $isHero,
            ])
            aria-label="{{ __('main.package_search_clear') }}"
        >
            <flux:icon icon="x-mark" class="size-5" aria-hidden="true" />
        </button>
    </div>

    <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="statusMessage"></div>

    <div
        x-show="panelOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-150 motion-reduce:transition-none"
        x-transition:enter-start="opacity-0 translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        class="absolute start-0 end-0 top-full z-[60] mt-2"
    >
        <div
            id="{{ $listboxId }}"
            class="max-h-[min(52dvh,26rem)] overflow-y-auto overscroll-contain rounded-2xl border border-zinc-200 bg-white p-1.5 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
            role="listbox"
            aria-label="{{ $placeholderText }}"
        >
            <template x-if="loading">
                <p class="px-2 py-6 text-center text-sm text-zinc-500 dark:text-zinc-400" x-text="strings.loading"></p>
            </template>

            <template x-if="!loading && hint">
                <p class="px-2 py-6 text-center text-sm text-zinc-500 dark:text-zinc-400" x-text="hint"></p>
            </template>

            <template x-if="!loading && !hint && results.length > 0">
                <div role="presentation" class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    <template x-for="(pkg, index) in results" :key="pkg.id">
                        <div role="presentation" class="py-0.5">
                            <a
                                role="option"
                                tabindex="-1"
                                :id="optionId(pkg.id)"
                                :href="packageHref(pkg.id)"
                                :aria-selected="activeIndex === index ? 'true' : 'false'"
                                :class="activeIndex === index ? 'bg-zinc-100 ring-1 ring-inset ring-(--color-accent)/60 dark:bg-zinc-800' : ''"
                                class="flex min-h-14 items-center gap-2.5 rounded-xl px-2 py-1.5 text-start hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-(--color-accent) dark:hover:bg-zinc-800"
                                data-test="package-search-option"
                                x-on:click="selectPackage(pkg, $event)"
                                x-on:mouseenter="activeIndex = index"
                            >
                                <div class="size-11 shrink-0 overflow-hidden rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                    <x-storefront.catalog-image source-expression="pkg.image" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="line-clamp-2 text-sm font-semibold text-zinc-900 [overflow-wrap:anywhere] dark:text-zinc-100">
                                        <bdi x-text="pkg.name"></bdi>
                                    </div>
                                    <div class="mt-0.5 flex flex-wrap items-baseline gap-x-2 gap-y-0.5 text-xs text-zinc-600 dark:text-zinc-300">
                                        <span x-text="strings.optionsLabel + ' ' + pkg.products_count"></span>
                                        <span x-show="pricesVisible && pkg.from_price_label && !pkg.has_custom_amount" class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">
                                            <span x-show="pkg.products_count > 1" x-text="strings.fromPrice"></span>
                                            <bdi x-text="pkg.from_price_label"></bdi>
                                        </span>
                                    </div>
                                </div>
                                <flux:icon icon="chevron-right" aria-hidden="true" class="size-4 shrink-0 text-zinc-500 rtl:rotate-180 dark:text-zinc-400" />
                            </a>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </div>
</div>
