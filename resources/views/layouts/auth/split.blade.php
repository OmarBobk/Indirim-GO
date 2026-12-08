@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-[#f8f8f4] font-[Cairo,ui-sans-serif,system-ui,sans-serif] text-zinc-950 antialiased dark:bg-[#171717] dark:text-zinc-100 {{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
        <header class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-[#1c1c1c]" data-test="storefront-auth-header">
            <div class="mx-auto flex min-h-16 w-full max-w-6xl flex-wrap items-center justify-between gap-x-2 gap-y-1 px-4 py-2 sm:px-8">
                <x-app-brand-logo wire:navigate />
                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                    <livewire:language-switcher />
                    <button
                        type="button"
                        x-data
                        x-on:click="$flux.appearance = $flux.dark ? 'light' : 'dark'"
                        x-bind:aria-pressed="String(Boolean($flux.dark))"
                        aria-label="{{ __('main.toggle_theme') }}"
                        data-test="auth-theme-toggle"
                        class="inline-flex size-11 items-center justify-center rounded-lg text-zinc-700 hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-yellow-600 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    >
                        <flux:icon icon="moon" class="size-5 dark:hidden" aria-hidden="true" />
                        <flux:icon icon="sun" class="hidden size-5 dark:block" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </header>

        <main class="mx-auto grid w-full max-w-6xl items-start gap-8 px-4 py-6 sm:px-8 sm:py-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:gap-14 lg:py-14" data-test="storefront-auth-workspace">
            <aside class="hidden min-w-0 flex-col gap-6 rounded-2xl border border-[#e7e3cf] bg-[#fffcef] p-8 dark:border-zinc-700 dark:bg-[#211f18] lg:flex lg:p-10">
                <div class="flex size-12 items-center justify-center rounded-2xl bg-[#ffda32] text-zinc-950">
                    <flux:icon icon="shopping-bag" class="size-6" aria-hidden="true" />
                </div>
                <div class="space-y-2">
                    <p class="text-2xl font-bold leading-snug">{{ __('main.auth_storefront_title') }}</p>
                    <p class="max-w-sm text-sm leading-7 text-zinc-700 dark:text-zinc-300">{{ __('main.auth_storefront_description') }}</p>
                </div>
                <a href="{{ route('home') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 self-start rounded-lg px-1 text-sm font-bold text-amber-900 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-yellow-600 dark:text-[#ffda32]">
                    {{ __('main.auth_back_to_store') }}
                    <flux:icon icon="chevron-right" class="size-4 rtl:rotate-180" aria-hidden="true" />
                </a>
            </aside>
            <div class="mx-auto w-full min-w-0 max-w-xl">
                <a href="{{ route('home') }}" wire:navigate class="mb-3 inline-flex min-h-11 items-center gap-1.5 rounded-lg text-sm font-semibold text-zinc-700 hover:underline focus-visible:outline-2 focus-visible:outline-yellow-600 dark:text-zinc-200 lg:hidden">
                    <flux:icon icon="chevron-left" class="size-4 rtl:rotate-180" aria-hidden="true" />
                    {{ __('main.auth_back_to_store') }}
                </a>
                <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-7 dark:border-zinc-700 dark:bg-[#1c1c1c]">
                    {{ $slot }}
                </div>
            </div>
        </main>
        @RegisterServiceWorkerScript
        @fluxScripts
    </body>
</html>
