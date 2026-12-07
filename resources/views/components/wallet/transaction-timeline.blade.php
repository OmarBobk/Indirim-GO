@props([
    'timeline' => [],
])

@php
    $timeline = is_array($timeline) ? $timeline : [];
@endphp

@if ($timeline !== [])
    <section
        class="storefront-card storefront-card--pad-md"
        data-test="transaction-timeline"
        aria-labelledby="transaction-timeline-heading"
    >
        <h2 id="transaction-timeline-heading" class="storefront-type-section">
            {{ __('messages.transaction_timeline_heading') }}
        </h2>
        <ol class="mt-4 space-y-3">
            @foreach ($timeline as $step)
                <li wire:key="tx-timeline-{{ $step['key'] ?? $loop->index }}" class="text-sm">
                    <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ $step['label'] ?? '' }}</p>
                    @if (! empty($step['occurred_at']))
                        <x-wallet.transaction-time :value="$step['occurred_at']" class="text-xs text-zinc-600 dark:text-zinc-300" />
                    @endif
                </li>
            @endforeach
        </ol>
    </section>
@endif
