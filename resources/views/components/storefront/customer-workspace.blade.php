@props(['title', 'description' => null, 'parentHref' => null, 'parentLabel' => null, 'activeNav' => 'account'])

<div {{ $attributes->class([
    'storefront-page storefront-page--browse customer-inner-page customer-account-workspace mx-auto w-full',
    'customer-store' => auth()->check(),
    'customer-account-workspace--guest' => auth()->guest(),
]) }} data-storefront-page="browse">
    @auth
        <x-home.desktop-nav :active-route="$activeNav" />
    @endauth

    <section class="customer-inner-content space-y-4">
        <header class="space-y-1">
            @if ($parentHref && $parentLabel)
                <a href="{{ $parentHref }}" wire:navigate class="customer-workspace-back" data-test="back-button">
                    <flux:icon icon="chevron-left" class="size-4 rtl:rotate-180" aria-hidden="true" />
                    {{ $parentLabel }}
                </a>
            @endif
            <h1 class="customer-store-title text-2xl font-bold lg:text-3xl">{{ $title }}</h1>
            @if ($description)
                <p class="customer-page-muted text-sm">{{ $description }}</p>
            @endif
        </header>

        {{ $slot }}
    </section>
</div>
