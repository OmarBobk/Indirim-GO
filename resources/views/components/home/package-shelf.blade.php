@props([
    /** @var list<array{id: int, name: string, image: string, products_count: int}> $packages */
    'packages' => [],
])

@php
    $scrollToSearch = "
        const el = document.getElementById(window.matchMedia('(min-width: 1024px)').matches ? 'desktop-customer-store-search-input' : 'customer-home-package-search-input');
        if (! el) { return; }
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        el.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
        el.focus({ preventScroll: true });
    ";
@endphp

@if ($packages === [])
    <div
        class="rounded-xl bg-zinc-50 px-3 py-4 dark:bg-zinc-800/60"
        data-test="section-of-packages-empty"
    >
        <p class="text-sm font-medium text-zinc-800 dark:text-zinc-100">
            {{ __('main.home_catalog_empty_lead') }}
        </p>
        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
            {{ __('main.home_catalog_empty_hint') }}
        </p>
        <div class="mt-3 flex flex-wrap gap-2">
            <button
                type="button"
                class="inline-flex min-h-10 items-center rounded-lg bg-(--color-accent) px-3.5 py-2 text-sm font-semibold text-(--color-accent-foreground) transition-opacity hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40"
                data-test="home-catalog-empty-search"
                data-event="home-catalog-empty-search"
                x-data
                x-on:click="{!! $scrollToSearch !!}"
            >
                {{ __('main.home_frequently_ordered_empty_search') }}
            </button>
            <a
                href="#customer-home-browse"
                class="inline-flex min-h-10 items-center rounded-lg border border-zinc-200 bg-white px-3.5 py-2 text-sm font-medium text-zinc-700 transition-colors hover:border-(--color-accent) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-200"
                data-test="home-catalog-empty-categories"
                data-event="home-catalog-empty-categories"
            >
                {{ __('main.home_frequently_ordered_empty_categories') }}
            </a>
        </div>
    </div>
@else
    <div
        class="customer-store-grid grid grid-cols-2 gap-x-2.5 gap-y-3 sm:grid-cols-3 sm:gap-x-3 sm:gap-y-4 lg:grid-cols-4 lg:gap-3 xl:grid-cols-6"
        data-test="customer-home-package-shelf-grid"
        x-data="{ expanded: false }"
        x-bind:class="{ 'customer-store-grid-expanded': expanded }"
    >
        @foreach ($packages as $package)
            @php
                $name = strcasecmp(trim($package['name']), 'ball pool 8') === 0 ? '8 Ball Pool' : $package['name'];
            @endphp
            <a
                href="{{ route('home', ['package' => $package['id']]) }}"
                wire:key="home-catalog-pkg-{{ $package['id'] }}"
                data-package-name="{{ $name }}"
                x-on:click="
                    if ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.altKey || $event.button !== 0) { return; }
                    $event.preventDefault();
                    $dispatch('open-package-overlay', { packageId: {{ $package['id'] }}, packageName: $el.dataset.packageName });
                "
                class="customer-store-tile group relative flex cursor-pointer flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white text-start text-zinc-900 shadow-sm transition-[transform,box-shadow,border-color] duration-200 hover:-translate-y-0.5 hover:border-accent hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-accent) active:border-accent motion-reduce:transition-none motion-reduce:hover:translate-y-0 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:border-accent"
                aria-label="{{ __('main.home_open_package_aria', ['name' => $name]) }}"
                title="{{ $name }}"
                data-test="customer-home-catalog-package"
            >
                <div class="customer-store-tile-media flex w-full items-center justify-center px-2 pt-3 lg:pt-4">
                    <div class="customer-mobile-catalog-art aspect-square w-[70%] max-w-28 lg:w-[76%] lg:max-w-32">
                        <x-storefront.catalog-image :src="$package['image']" class="rounded-2xl" />
                    </div>
                </div>
                <div class="customer-mobile-tile-body flex flex-1 flex-col items-center gap-1 px-3 pb-3 pt-2 text-center">
                    <bdi class="customer-store-tile-title line-clamp-2 min-w-0 text-sm font-semibold text-zinc-900 [overflow-wrap:anywhere] dark:text-zinc-100">
                        {{ $name }}
                    </bdi>
                    @if ($package['products_count'] > 1)
                        <div class="customer-store-tile-meta text-xs tabular-nums">
                            {{ trans_choice('main.storefront_option_count', $package['products_count']) }}
                        </div>
                    @endif
                    <span
                        class="customer-store-tile-arrow absolute top-2 end-2 inline-flex lg:hidden"
                        data-test="home-package-open-affordance"
                        aria-hidden="true"
                    >
                        <flux:icon icon="chevron-right" class="size-3.5 rtl:rotate-180" />
                    </span>
                </div>
            </a>
        @endforeach
        @if (count($packages) > 8)
            <div @class(['col-span-full justify-self-center', 'lg:hidden' => count($packages) <= 18])>
                <flux:button class="customer-store-secondary min-h-11" size="sm" variant="outline" x-on:click="expanded = !expanded" x-bind:aria-expanded="expanded.toString()">
                    <span x-text="expanded ? @js(__('main.storefront_show_less')) : @js(__('main.storefront_show_more'))"></span>
                </flux:button>
            </div>
        @endif
    </div>
@endif
