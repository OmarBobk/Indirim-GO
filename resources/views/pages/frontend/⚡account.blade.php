<?php

use App\Support\StorefrontShell;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

new #[Layout('layouts::frontend')] class extends Component
{
    public int $activityUnreadCount = 0;

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
        $this->activityUnreadCount = StorefrontShell::unreadNotificationCount();
    }

    #[On('customer-unread-count-updated')]
    public function syncUnreadCount(int $count): void
    {
        $this->activityUnreadCount = $count;
    }

    public function render(): View
    {
        return $this->view()
            ->title(__('main.account'))
            ->with([
                'sections' => StorefrontShell::accountHubSections(),
            ]);
    }
};
?>

@php
    $user = auth()->user();
    $photo = $user->profile_photo ? \Illuminate\Support\Facades\Storage::url($user->profile_photo) : null;
@endphp

<x-storefront.customer-workspace
    :title="__('main.account')"
    :description="__('main.account_hub_intro')"
    :parent-href="route('home')"
    :parent-label="__('main.storefront_store')"
    data-test="account-hub"
    data-zone="account"
>
    <x-storefront.card class="customer-account-identity flex flex-wrap items-center gap-3">
        <div class="customer-account-mark relative flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl text-lg font-bold" aria-hidden="true">
            {{ $user->initials() }}
            @if ($photo)
                <img src="{{ $photo }}" class="absolute inset-0 size-full object-cover" alt="" onerror="this.hidden = true" />
            @endif
        </div>
        <a href="{{ route('profile') }}" class="customer-account-name min-w-0 flex-1" wire:navigate data-test="account-hub-link-profile">
            <span class="block break-words text-base font-bold"><bdi>{{ $user->name }}</bdi></span>
            <span class="customer-page-muted block break-all text-sm"><bdi>{{ $user->email }}</bdi></span>
        </a>
        <flux:button href="{{ route('profile.edit-information') }}" wire:navigate variant="outline" class="customer-account-edit min-h-11" data-test="account-hub-edit">
            {{ __('main.account_hub_edit_profile') }}
        </flux:button>
    </x-storefront.card>

    <div class="customer-account-panels" data-test="account-hub-links">
        <x-storefront.card>
            <h2 class="mb-2 text-lg font-bold">{{ __('main.account_hub_links_title') }}</h2>
            @foreach (collect($sections)->sortBy(fn ($section) => match ($section['key']) {
                'shopping' => 0,
                'account' => 1,
                default => 2,
            }) as $section)
                <section wire:key="account-hub-section-{{ $section['key'] }}"
                    aria-labelledby="account-hub-heading-{{ $section['key'] }}"
                    data-test="account-hub-section-{{ $section['key'] }}">
                    <h3 id="account-hub-heading-{{ $section['key'] }}" @class(['customer-page-muted mt-3 text-xs font-semibold', 'sr-only' => $section['key'] !== 'staff'])>{{ $section['label'] }}</h3>
                    <nav class="customer-account-links" aria-label="{{ $section['label'] }}">
                        @foreach (collect($section['links'])->sortBy(fn ($link) => $link['key'] === 'orders' ? 0 : 1) as $link)
                            @continue($link['key'] === 'profile')
                            @php $count = $link['key'] === 'activity' ? $activityUnreadCount : $link['badge_count']; @endphp
                            <a wire:key="account-hub-{{ $link['key'] }}" href="{{ $link['href'] }}" wire:navigate class="customer-account-row" data-test="account-hub-link-{{ $link['key'] }}">
                                <flux:icon :icon="$link['icon']" class="customer-page-muted size-5 shrink-0" aria-hidden="true" />
                                <span class="min-w-0 flex-1 font-semibold">{{ $link['label'] }}</span>
                                @if ($count > 0)
                                    <span class="storefront-unread-badge" data-test="account-hub-badge-{{ $link['key'] }}" aria-hidden="true">{{ $count > 9 ? '9+' : $count }}</span>
                                    <span class="sr-only">{{ __('main.notifications_unread_aria', ['count' => $count]) }}</span>
                                @endif
                                <flux:icon icon="chevron-right" class="customer-page-muted size-4 shrink-0 rtl:rotate-180" aria-hidden="true" />
                            </a>
                        @endforeach
                    </nav>
                </section>
            @endforeach
        </x-storefront.card>

        <x-storefront.card aria-labelledby="account-hub-heading-settings" data-test="account-hub-section-settings">
            <h2 id="account-hub-heading-settings" class="mb-2 text-lg font-bold">{{ __('main.account_section_settings') }}</h2>
            <div data-test="account-hub-preferences">
                <div class="customer-account-row justify-between">
                    <span class="font-semibold">{{ __('messages.language') }}</span>
                    <livewire:language-switcher :show-current-name="true" />
                </div>
                <div class="customer-account-row justify-between">
                    <span class="font-semibold">{{ __('messages.appearance') }}</span>
                    <button type="button" x-data x-on:click="$flux.dark = ! $flux.dark"
                        x-bind:aria-pressed="String(Boolean($flux.dark))" aria-label="{{ __('main.toggle_theme') }}"
                        class="customer-account-control" data-test="account-hub-theme">
                        <flux:icon icon="moon" class="size-4" aria-hidden="true" />
                        <span x-cloak x-text="$flux.dark ? @js(__('main.account_theme_dark')) : @js(__('main.account_theme_light'))"></span>
                    </button>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="customer-account-signout" data-test="account-hub-logout">
                @csrf
                <flux:button type="submit" variant="ghost"
                    icon="{{ app()->isLocale('ar') ? 'arrow-left-start-on-rectangle' : 'arrow-right-start-on-rectangle' }}"
                    class="min-h-11" data-test="logout-button">
                    {{ __('main.logout') }}
                </flux:button>
            </form>
        </x-storefront.card>
    </div>
</x-storefront.customer-workspace>
