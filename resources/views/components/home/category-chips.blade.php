@props([
    /** @var list<array{id: int, name: string, slug: string, image: string}> $categories */
    'categories' => [],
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
    class="mx-auto w-full max-w-7xl px-3 sm:px-0"
    data-section="customer-home-category-chips"
    data-test="customer-home-category-chips"
    aria-labelledby="customer-home-categories-heading"
    aria-describedby="customer-home-categories-hint"
    x-data="{ showAll: false }"
>
    <div class="space-y-2.5 sm:space-y-3 lg:flex lg:items-center lg:gap-4 lg:space-y-0">
        <div class="flex min-w-0 items-center justify-between gap-2">
            <h2
                id="customer-home-categories-heading"
                class="text-base font-semibold tracking-tight text-pretty text-zinc-900 dark:text-zinc-50 sm:text-lg"
            >
                {{ __('messages.categories') }}
            </h2>
            @if (count($categories) > 2)
                <button type="button" x-cloak
                    class="customer-store-category-toggle inline-flex min-h-11 items-center gap-1 rounded-lg text-sm font-semibold lg:hidden"
                    x-on:click="showAll = !showAll"
                    x-bind:aria-expanded="showAll.toString()"
                    aria-expanded="false"
                    aria-controls="customer-home-category-options"
                    data-test="customer-home-more-categories">
                    <span x-text="showAll ? @js(__('main.storefront_fewer_categories')) : @js(__('main.storefront_more_categories'))">{{ __('main.storefront_more_categories') }}</span>
                    <flux:icon icon="chevron-down" class="size-4" aria-hidden="true" x-bind:class="{ 'rotate-180': showAll }" />
                </button>
            @endif
            <p
                id="customer-home-categories-hint"
                class="sr-only"
            >
                {{ __('main.home_browse_hint') }}
            </p>
        </div>

        @if ($categories === [])
            <div
                class="rounded-xl bg-zinc-50 px-3 py-4 dark:bg-zinc-800/60"
                data-test="customer-home-categories-empty"
            >
                <p class="text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('main.home_browse_empty_lead') }}
                </p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400 sm:text-sm">
                    {{ __('main.home_browse_empty_hint') }}
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                    <button
                        type="button"
                        class="inline-flex min-h-10 items-center rounded-lg bg-(--color-accent) px-3.5 py-2 text-sm font-semibold text-(--color-accent-foreground) transition-opacity hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40"
                        data-test="customer-home-browse-empty-search"
                        data-event="home-browse-empty-search"
                        x-data
                        x-on:click="{!! $scrollToSearch !!}"
                    >
                        {{ __('main.home_frequently_ordered_empty_search') }}
                    </button>
                    <a
                        href="#homepage-section-of-packages"
                        class="inline-flex min-h-10 items-center rounded-lg border border-zinc-200 bg-white px-3.5 py-2 text-sm font-medium text-zinc-700 transition-colors hover:border-(--color-accent) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--color-accent)/40 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-200"
                        data-test="customer-home-browse-empty-packages"
                        data-event="home-browse-empty-packages"
                    >
                        {{ __('main.home_frequently_ordered_empty_packages') }}
                    </a>
                </div>
            </div>
        @else
            <div
                class="min-w-0 flex-1"
                data-test="customer-home-category-rail"
            >
                <div
                    role="navigation"
                    aria-label="{{ __('messages.categories') }}"
                    class="flex flex-wrap gap-2 sm:gap-2.5 lg:gap-3"
                    id="customer-home-category-options"
                    data-test="customer-home-category-scroller"
                >
                    <a href="#homepage-section-of-packages" aria-current="true"
                       class="customer-store-chip flex min-h-11 max-w-full items-center rounded-full border px-3.5 text-sm font-semibold lg:min-h-9 lg:rounded-lg"
                       data-test="customer-home-all-categories">
                        {{ __('main.storefront_all_categories') }}
                    </a>
                    @foreach ($categories as $category)
                        @php
                            $categoryLabel = preg_replace('/^قسم\s+/u', '', $category['name']);
                            $categoryLabel = $categoryLabel === 'الإشتراكات' ? 'الاشتراكات' : $categoryLabel;
                        @endphp
                        <a
                            href="{{ route('categories.show', ['category' => $category['slug']]) }}"
                            wire:navigate
                            wire:key="home-cat-chip-{{ $category['id'] }}"
                            class="customer-store-chip inline-flex min-h-11 max-w-full items-center rounded-full border border-zinc-200/90 bg-white px-3 py-2 text-sm font-medium text-zinc-800 shadow-sm transition-[border-color,box-shadow,transform] hover:border-(--color-accent) hover:shadow focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-accent) active:scale-[0.98] active:border-(--color-accent) motion-reduce:transition-none motion-reduce:active:scale-100 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100 lg:min-h-9 lg:rounded-lg lg:px-3 lg:py-1.5 lg:shadow-none"
                            @if ($loop->index >= 2)
                                x-bind:data-mobile-category-collapsed="showAll ? null : ''"
                            @endif
                            data-test="customer-home-category-chip"
                            data-event="home-category-chip"
                            title="{{ $category['name'] }}"
                        >
                            <bdi class="min-w-0 [overflow-wrap:anywhere]">{{ $categoryLabel }}</bdi>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
