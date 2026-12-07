<div
    class="contents"
    x-data="packageCartFeedback"
    x-on:cart-item-added.window="show($event)"
    x-on:close.window.capture="if ($event.target === $el.closest('dialog')) clear()"
    data-test="package-cart-feedback"
>
    <span class="sr-only" role="status" aria-live="polite" aria-atomic="true" x-text="announcement"></span>
    <div class="pointer-events-none sticky top-0 z-10 mb-3 me-12 flex items-center gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2.5 text-sm font-semibold text-emerald-950 shadow-sm dark:border-emerald-400 dark:bg-emerald-950 dark:text-emerald-50"
         x-cloak x-show="message" aria-hidden="true" data-test="package-cart-feedback-message">
        <flux:icon icon="check-circle" class="size-5 shrink-0" />
        <span dir="auto" class="min-w-0 break-words" x-text="message"></span>
    </div>
</div>
