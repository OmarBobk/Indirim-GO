@props(['orderNumber', 'formattedDate'])

<div class="space-y-1">
    <p class="customer-page-muted text-sm">{{ __('messages.orders') }} / <bdi>{{ $orderNumber }}</bdi></p>
    <h1 class="customer-store-title text-2xl font-bold lg:text-3xl">{{ __('messages.order_details') }}</h1>
    <p class="customer-page-muted text-sm"><bdi>{{ $orderNumber }}</bdi> <span aria-hidden="true">·</span> {{ $formattedDate }}</p>
</div>
