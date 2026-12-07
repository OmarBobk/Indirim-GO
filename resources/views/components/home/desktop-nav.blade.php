@props(['activeRoute' => null])

@php
    $activeRoute ??= match (true) {
        request()->routeIs('orders.*') => 'orders.index',
        request()->routeIs('wallet', 'wallet.*') => 'wallet',
        request()->routeIs('account', 'profile', 'profile.*', 'activity.*', 'notifications.*') => 'account',
        request()->routeIs('contact') => 'contact',
        default => 'home',
    };
    $items = [
        ['home', 'squares-2x2', __('main.storefront_store')],
        ['orders.index', 'document-text', __('main.my_orders')],
        ['wallet', 'credit-card', __('main.wallet')],
        ['cart', 'shopping-cart', __('main.my_cart')],
        ['account', 'user', __('main.account')],
        ['contact', 'question-mark-circle', __('main.contact_us')],
    ];
@endphp

<nav class="customer-store-nav hidden self-start rounded-xl border border-zinc-200 bg-white p-2.5 dark:border-zinc-700 dark:bg-zinc-900 lg:grid"
     aria-label="{{ __('main.browse_navigation') }}" data-test="customer-store-desktop-nav">
    @foreach ($items as [$route, $icon, $label])
        <a href="{{ route($route) }}" wire:navigate
           data-test="customer-store-nav-{{ $route }}"
           @if ($route === $activeRoute) aria-current="page" @endif
           @class([
                'customer-store-nav-item flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent',
                'border-amber-400 bg-amber-100 text-zinc-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100' => $route === $activeRoute,
                'border-transparent hover:bg-zinc-100 dark:hover:bg-zinc-800' => $route !== $activeRoute,
           ])>
            <flux:icon :icon="$icon" class="size-4 shrink-0" />
            {{ $label }}
        </a>
    @endforeach
</nav>
