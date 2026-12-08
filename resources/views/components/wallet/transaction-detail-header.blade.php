@props(['detail' => []])

@php
    $amount = $detail['amount'] ?? [];
    $isCredit = (bool) ($amount['is_credit'] ?? false);
@endphp

<section
    class="transaction-detail-header"
    data-test="transaction-detail-header"
    aria-labelledby="transaction-detail-heading"
>
    <h1 id="transaction-detail-heading" class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
        {{ $detail['heading'] ?? __('messages.transaction_detail_title') }}
    </h1>
    <div class="mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-2">
        <p class="text-3xl font-bold tracking-tight tabular-nums sm:text-4xl {{ $isCredit ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400' }}" data-test="transaction-hero-amount">
            <bdi dir="ltr">{{ $amount['formatted'] ?? '—' }}</bdi>
            <span class="sr-only">{{ $detail['direction_label'] ?? '' }}</span>
        </p>
        <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-200">{{ $detail['type_label'] ?? '' }}</p>
    </div>
    <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
        @if (! empty($detail['status_label']))
            <span class="rounded-md bg-zinc-100 px-2 py-0.5 font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">{{ $detail['status_label'] }}</span>
        @endif
        <x-wallet.transaction-time :value="$detail['posted_at'] ?? null" class="text-zinc-600 dark:text-zinc-300" data-test="transaction-posted-time" />
    </div>
</section>
