@props([
    /**
     * @var array{
     *     command: array{},
     *     personal: array{items: list<array{id: int, name: string, image: string, products_count: int, times_ordered: int}>},
     *     browse: array{categories: list<array{id: int, name: string, slug: string, image: string}>},
     *     catalog: array{packages: list<array{id: int, name: string, image: string, products_count: int}>},
     *     merch: array{visible: false}
     * } $view
     */
    'view',
])

{{--
    Authenticated home composition.
    Compact catalog first on desktop; retain the existing shopping tools.
--}}
<main
    id="customer-home-main"
    class="storefront-page storefront-page--browse customer-store mx-auto flex w-full flex-col gap-5 sm:gap-6"
    data-section="customer-home"
    data-test="customer-home-workspace"
    data-storefront-page="browse"
>
    <x-home.desktop-nav />

    <div class="customer-store-content flex min-w-0 flex-col gap-5">
        <h1 class="customer-store-title hidden text-3xl font-bold lg:block">{{ __('main.storefront_store') }}</h1>

        <div
            class="customer-store-shopping-lead flex flex-col gap-1.5 sm:gap-2.5"
            data-section="customer-home-shopping-lead"
            data-test="customer-home-shopping-lead"
        >
            <div class="customer-mobile-shop-intro lg:hidden">
                <div class="customer-mobile-shop-heading">
                    <div>
                        <h1 class="customer-store-title font-bold">{{ __('main.storefront_store') }}</h1>
                        <p>{{ __('main.storefront_mobile_intro') }}</p>
                    </div>
                    <span class="customer-mobile-shop-mark" aria-hidden="true">
                        <flux:icon icon="shopping-bag" class="size-5" />
                    </span>
                </div>
                <x-home.command />
            </div>

            <x-home.operational-placeholder />

        </div>

        <x-home.browse :categories="$view['browse']['categories']" />

        <div @class(['customer-store-personal', 'hidden lg:block' => $view['personal']['items'] === []])>
            <x-home.personal :frequently-ordered="$view['personal']['items']" />
        </div>

        <div data-section="customer-home-discover" data-test="customer-home-discover">
            <x-home.catalog :packages="$view['catalog']['packages']" />
        </div>

        <x-home.merch-placeholder />
    </div>
</main>
