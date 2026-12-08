@props([
    /** @var list<array{id: int, name: string, image: string, products_count: int, times_ordered: int}> $items */
    'items' => [],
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

<section
    class="mx-auto w-full max-w-7xl scroll-mt-24 px-3 sm:px-0"
    data-section="customer-home-frequently-ordered"
    data-test="customer-home-frequently-ordered"
    aria-labelledby="customer-home-frequently-ordered-heading"
    x-data="{ allRecent: false }"
>
    <div class="space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-x-3 lg:block">
            <h2
                id="customer-home-frequently-ordered-heading"
                class="text-base font-semibold tracking-tight text-pretty text-zinc-900 dark:text-zinc-50 sm:text-lg"
            >
                {{ __('main.home_frequently_ordered') }}
            </h2>
            @if (count($items) > 2)
                <button type="button" class="customer-mobile-recent-toggle lg:hidden"
                    aria-expanded="false" x-bind:aria-expanded="allRecent.toString()"
                    aria-controls="customer-mobile-recent-items" x-on:click="allRecent = !allRecent"
                    data-test="customer-home-more-recent">
                    <span x-text="allRecent ? @js(__('main.storefront_show_less')) : @js(__('main.storefront_show_more'))">{{ __('main.storefront_show_more') }}</span>
                    <flux:icon icon="chevron-down" class="size-4" x-bind:class="{ 'rotate-180': allRecent }" />
                </button>
            @endif
            <p class="hidden text-sm text-zinc-600 lg:block dark:text-zinc-300">
                {{ __('main.home_frequently_ordered_hint') }}
            </p>
        </div>

        @if ($items === [])
            <div
                class="rounded-xl bg-zinc-50 px-3 py-4 dark:bg-zinc-800/60"
                data-test="customer-home-frequently-ordered-empty"
            >
                <p class="text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('main.home_frequently_ordered_empty_lead') }}
                </p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400 sm:text-sm">
                    {{ __('main.home_frequently_ordered_empty_hint') }}
                </p>
                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                    <button
                        type="button"
                        class="inline-flex min-h-10 w-full items-center justify-center rounded-lg bg-(--color-accent) px-3.5 py-2 text-sm font-semibold text-(--color-accent-foreground) transition-opacity hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40 sm:w-auto"
                        data-test="customer-home-freq-empty-search"
                        data-event="home-freq-empty-search"
                        x-data
                        x-on:click="{!! $scrollToSearch !!}"
                    >
                        {{ __('main.home_frequently_ordered_empty_search') }}
                    </button>
                    <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300">
                        <a
                            href="#customer-home-browse"
                            class="font-medium underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40 rounded-sm"
                            data-test="customer-home-freq-empty-categories"
                            data-event="home-freq-empty-categories"
                        >
                            {{ __('main.home_frequently_ordered_empty_categories') }}
                        </a>
                        <span class="text-zinc-300 dark:text-zinc-600" aria-hidden="true">·</span>
                        <a
                            href="#homepage-section-of-packages"
                            class="font-medium underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40 rounded-sm"
                            data-test="customer-home-freq-empty-packages"
                            data-event="home-freq-empty-packages"
                        >
                            {{ __('main.home_frequently_ordered_empty_packages') }}
                        </a>
                    </p>
                </div>
            </div>
        @else
            {{-- No edge-fade overlay: patterned page bg never matches a solid gradient, so fades read as a stuck shadow bar while swiping (esp. RTL). --}}
            <div class="relative" data-test="customer-home-frequently-ordered-rail">
                <div
                    id="customer-mobile-recent-items"
                    role="region"
                    aria-roledescription="{{ __('main.home_horizontal_rail') }}"
                    aria-label="{{ __('main.home_frequently_ordered') }}"
                    class="-mx-1 flex gap-3 overflow-x-auto px-1 pb-1 scrollbar-hide snap-x snap-proximity scroll-ps-1 sm:scroll-ps-1"
                    data-test="customer-home-frequently-ordered-scroller"
                >
                    @foreach ($items as $item)
                        <a
                            href="{{ route('home', ['package' => $item['id']]) }}"
                            wire:key="home-freq-{{ $item['id'] }}"
                            x-data
                            data-package-name="{{ $item['name'] }}"
                            x-on:click="
                                if ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.altKey || $event.button !== 0) { return; }
                                $event.preventDefault();
                                $dispatch('open-package-overlay', { packageId: {{ $item['id'] }}, packageName: $el.dataset.packageName });
                            "
                            class="group flex w-40 shrink-0 snap-start cursor-pointer items-center gap-2 px-2 lg:w-40 lg:flex-col lg:items-stretch lg:gap-0 lg:px-0 overflow-hidden rounded-xl border border-zinc-200 bg-white text-start shadow-sm transition-[border-color,box-shadow] hover:border-(--color-accent) focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-accent) active:border-(--color-accent) motion-reduce:transition-none dark:border-zinc-700 dark:bg-zinc-800 sm:w-40"
                            aria-label="{{ __('main.home_open_package_aria', ['name' => $item['name']]) }}"
                            title="{{ $item['name'] }}"
                            @if ($loop->index >= 2)
                                x-bind:data-mobile-recent-collapsed="allRecent ? null : ''"
                            @endif
                            data-test="customer-home-frequently-ordered-item"
                            data-event="home-frequently-ordered-item"
                            data-package-id="{{ $item['id'] }}"
                        >
                            <div class="size-9 shrink-0 overflow-hidden lg:aspect-square lg:size-auto lg:w-full lg:bg-zinc-100 dark:lg:bg-zinc-900">
                                <x-storefront.catalog-image :src="$item['image']" class="rounded-2xl lg:rounded-none" />
                            </div>
                            <div class="flex min-w-0 flex-1 flex-col gap-1 py-2 lg:px-2.5">
                                <span class="line-clamp-2 text-xs font-semibold text-zinc-900 dark:text-zinc-100 sm:text-sm">
                                    {{ $item['name'] }}
                                </span>
                                <span class="hidden text-xs tabular-nums text-zinc-600 lg:block dark:text-zinc-300">
                                    {{ trans_choice('main.home_ordered_times', $item['times_ordered'], ['count' => $item['times_ordered']]) }}
                                </span>
                                <span
                                    class="mt-auto hidden items-center lg:inline-flex gap-0.5 text-xs font-semibold text-(--color-accent-content) dark:text-(--color-accent)"
                                    data-test="home-package-open-affordance"
                                    aria-hidden="true"
                                >
                                    {{ __('main.home_open') }}
                                    <flux:icon icon="chevron-right" class="size-3.5 rtl:rotate-180" />
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
