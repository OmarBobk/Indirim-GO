@props(['src' => null, 'sourceExpression' => null, 'eager' => false])

@php
    $fallback = asset('images/icons/category-placeholder.svg');
@endphp

<img
    @if ($sourceExpression)
        x-bind:src="{{ $sourceExpression }} || $el.dataset.catalogFallback"
    @else
        src="{{ filled($src) ? $src : $fallback }}"
    @endif
    {{ $attributes->class('block size-full object-contain') }}
    width="160"
    height="160"
    loading="{{ $eager ? 'eager' : 'lazy' }}"
    decoding="async"
    alt=""
    data-catalog-fallback="{{ $fallback }}"
    onerror="if (this.getAttribute('src') !== this.dataset.catalogFallback) this.src = this.dataset.catalogFallback"
/>
