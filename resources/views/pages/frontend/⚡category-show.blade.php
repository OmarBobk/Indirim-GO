<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Package;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::frontend')] class extends Component
{
    public Category $category;

    public string $placeholderImage;

    public function mount(Category $category): void
    {
        abort_if(! $category->is_active, 404);

        $this->category = $category;
        $this->placeholderImage = asset('images/icons/category-placeholder.svg');
    }

    public function getPackagesProperty(): Collection
    {
        return Package::query()
            ->select(['id', 'category_id', 'name', 'description', 'image', 'order'])
            ->where('category_id', $this->category->id)
            ->where('is_active', true)
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('order')
            ->orderBy('name')
            ->get()
            ->map(fn (Package $package): array => [
                'id' => $package->id,
                'name' => $package->name,
                'description' => (string) ($package->description ?? ''),
                'image' => filled($package->image) ? asset($package->image) : $this->placeholderImage,
                'products_count' => $package->products_count,
            ]);
    }

    public function render(): View
    {
        return $this->view()->title($this->category->name);
    }
};
?>

<main @class(['storefront-page storefront-page--browse mx-auto w-full', 'customer-store customer-inner-page' => auth()->check()])
      x-data="{ viewMode: 'grid' }" data-storefront-page="browse" data-test="category-page">
    @auth <x-home.desktop-nav /> @endauth

    <div class="customer-inner-content space-y-5">
        <header class="space-y-2">
            <nav aria-label="{{ __('main.breadcrumb_categories') }}" class="customer-page-muted flex flex-wrap items-baseline gap-2 text-sm">
                <a href="{{ route('home') }}" wire:navigate class="hover:underline">{{ __('main.breadcrumb_home') }}</a>
                <span aria-hidden="true">/</span>
                <span>{{ __('main.breadcrumb_categories') }}</span>
            </nav>
            <h1 class="customer-store-title text-2xl font-bold lg:text-3xl"><bdi>{{ $category->name }}</bdi></h1>
            <p class="customer-page-muted text-sm">{{ __('main.storefront_catalog_help') }}</p>
        </header>

        <section class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="customer-store-chip rounded-lg border px-3 py-2 text-sm font-semibold" aria-current="page">{{ $category->name }}</span>
                    <a href="{{ route('home') }}#customer-home-browse" wire:navigate class="customer-store-secondary inline-flex min-h-11 items-center rounded-lg border px-3 text-sm font-semibold">
                        {{ __('main.storefront_all_categories') }}
                    </a>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="customer-page-muted text-sm" data-test="category-page-package-count-chip">{{ __('main.category_packages_count', ['count' => $this->packages->count()]) }}</span>
                    <button type="button" class="customer-view-toggle min-h-11 rounded-lg border px-3 text-sm" x-bind:aria-pressed="(viewMode === 'grid').toString()" x-on:click="viewMode = 'grid'">{{ __('main.view_mode_grid') }}</button>
                    <button type="button" class="customer-view-toggle min-h-11 rounded-lg border px-3 text-sm" x-bind:aria-pressed="(viewMode === 'list').toString()" x-on:click="viewMode = 'list'">{{ __('main.view_mode_list') }}</button>
                </div>
            </div>

        @if ($this->packages->isEmpty())
            <div class="rounded-xl border border-dashed border-zinc-200 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                {{ __('messages.no_packages_yet') }}
            </div>
        @else
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-6" x-show="viewMode === 'grid'" data-test="category-package-grid">
                @foreach ($this->packages as $package)
                    <button
                        type="button"
                        wire:key="category-grid-package-{{ $package['id'] }}"
                        data-package-name="{{ $package['name'] }}"
                        x-on:click="$dispatch('open-package-overlay', { packageId: {{ $package['id'] }}, packageName: $el.dataset.packageName })"
                        class="customer-store-tile group flex cursor-pointer flex-col items-center overflow-hidden rounded-xl border border-zinc-200 bg-white text-start text-zinc-900 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-accent hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-accent) dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:border-accent"
                    >
                        <div class="customer-mobile-catalog-art mt-3 aspect-square w-[70%] max-w-28 overflow-hidden rounded-2xl">
                            <x-storefront.catalog-image :src="$package['image']" class="rounded-2xl" />
                        </div>
                        <div class="flex flex-1 flex-col gap-1 px-3 pb-3 pt-2 text-center">
                            <bdi class="text-sm font-semibold [overflow-wrap:anywhere]">{{ $package['name'] }}</bdi>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ trans_choice('main.storefront_option_count', $package['products_count']) }}
                            </div>
                        </div>
                    </button>
                @endforeach
            </div>

            <div class="space-y-2" x-show="viewMode === 'list'" data-test="category-package-list" x-cloak>
                @foreach ($this->packages as $package)
                    <button
                        type="button"
                        wire:key="category-list-package-{{ $package['id'] }}"
                        data-package-name="{{ $package['name'] }}"
                        x-on:click="$dispatch('open-package-overlay', { packageId: {{ $package['id'] }}, packageName: $el.dataset.packageName })"
                        class="customer-store-tile group flex w-full cursor-pointer items-center gap-3 rounded-xl border border-zinc-200 bg-white p-3 text-start shadow-sm transition hover:border-accent hover:shadow-md dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-accent"
                    >
                        <div class="size-14 shrink-0 overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-900">
                            <x-storefront.catalog-image :src="$package['image']" class="rounded-2xl" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $package['name'] }}
                            </div>

                        </div>
                        <div class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ trans_choice('main.storefront_option_count', $package['products_count']) }}
                        </div>
                    </button>
                @endforeach
            </div>
        @endif
        </section>
    </div>
</main>
