@props(['detail' => []])

@php
    $reference = $detail['public_reference'] ?? '';
@endphp

@if (filled($reference))
    <section class="mt-4 border-t border-zinc-200 pt-3 dark:border-zinc-700" data-test="transaction-facts" aria-labelledby="transaction-facts-heading">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1" x-data="{ copyState: '' }">
            <div class="min-w-0 flex-1 basis-40">
                <h2 id="transaction-facts-heading" class="text-sm font-semibold text-zinc-700 dark:text-zinc-200">
                    {{ __('messages.transaction_reference') }}
                </h2>
                <p class="mt-1 break-all font-mono text-sm text-zinc-900 dark:text-zinc-100"><bdi dir="ltr" x-ref="reference">{{ $reference }}</bdi></p>
            </div>
            <button
                type="button"
                class="min-h-11 shrink-0 rounded-lg border border-zinc-200 px-3 text-sm font-semibold text-zinc-800 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-100 dark:hover:bg-zinc-800"
                data-test="transaction-copy-reference"
                x-on:click="
                    const value = $refs.reference.textContent.trim();
                    try {
                        await navigator.clipboard.writeText(value);
                        copyState = 'copied';
                    } catch {
                        const selection = window.getSelection();
                        const range = document.createRange();
                        range.selectNodeContents($refs.reference);
                        selection.removeAllRanges();
                        selection.addRange(range);
                        try {
                            copyState = document.execCommand('copy') ? 'copied' : 'failed';
                        } catch {
                            copyState = 'failed';
                        }
                        if (copyState === 'copied') selection.removeAllRanges();
                    }
                "
            >
                <span x-show="copyState !== 'copied'">{{ __('messages.copy') }}</span>
                <span x-show="copyState === 'copied'" x-cloak>{{ __('messages.copied') }}</span>
            </button>
            <p class="sr-only" role="status"
                x-text="copyState === 'copied' ? @js(__('messages.copied')) : (copyState === 'failed' ? @js(__('messages.transaction_copy_fallback')) : '')"></p>
            <p x-show="copyState === 'failed'" x-cloak class="w-full text-sm text-zinc-600 dark:text-zinc-300">
                {{ __('messages.transaction_copy_fallback') }}
            </p>
        </div>
    </section>
@endif
