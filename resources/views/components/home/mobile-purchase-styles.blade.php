@once
    <style>
        @media (max-width: 47.99rem) {
            html[data-storefront-purchase-locked] {
                overflow: hidden;
                overscroll-behavior: none;
            }
            html[data-storefront-purchase-locked] body {
                position: fixed;
                inset-inline: 0;
                top: var(--storefront-purchase-page-top, 0px);
                width: 100%;
            }
            dialog[data-mobile-package-pending],
            ui-modal[data-mobile-purchase] > dialog:has([data-mobile-purchase-content]) {
                overscroll-behavior: contain;
                overflow-x: hidden;
                overflow-y: auto;
                scroll-padding-block: 3.5rem 1rem;
            }
            ui-modal[data-mobile-purchase] > dialog:has([data-mobile-purchase-content]) {
                box-sizing: border-box;
                width: min(36rem, calc(100% - 1rem));
                min-width: 0;
                max-height: calc(var(--storefront-purchase-height, 100dvh) - 1rem - env(safe-area-inset-top, 0px) - env(safe-area-inset-bottom, 0px));
                padding: 1rem 0.75rem 0.75rem;
            }
            [data-storefront-purchase-keyboard] ui-modal[data-mobile-purchase] > dialog {
                position: fixed;
                inset-block-start: calc(var(--storefront-purchase-top, 0px) + 0.5rem);
                inset-block-end: auto;
                margin-block: 0;
                transition-property: opacity, transform;
            }
            ui-modal[data-mobile-purchase] :is(input:not([type="radio"]):not([type="checkbox"]), select, textarea) {
                /* Keep editable controls readable without disabling pinch zoom. */
                font-size: max(16px, 1em);
                scroll-margin-block: 3.5rem 1rem;
            }
            ui-modal[data-mobile-purchase] [data-mobile-checkout-form] {
                max-height: none;
            }
            ui-modal[data-mobile-purchase] [data-mobile-checkout-scroll] {
                overflow: visible;
            }
            ui-modal[data-mobile-purchase] .customer-store-picker-options.customer-store-picker-options {
                max-height: none;
                overflow: visible;
                padding: 0;
                margin: 0;
            }
            ui-modal[data-mobile-purchase] :is([data-mobile-single-option], [data-mobile-summary-heading]) {
                display: none;
            }
            ui-modal[data-mobile-purchase] [data-mobile-summary] {
                padding: 0.75rem;
            }
            [data-test="buy-now-overlay-host"]:not([data-storefront-purchase-keyboard]) ui-modal[data-mobile-purchase] [data-mobile-fixed-summary="true"] {
                position: sticky;
                bottom: 0;
                z-index: 2;
            }
            ui-modal[data-mobile-purchase] [data-mobile-quote] {
                padding: 0.625rem 0.75rem;
            }
            ui-modal[data-mobile-purchase] [data-mobile-quote-values] {
                display: grid;
                gap: 0.25rem 0.75rem;
            }
            ui-modal[data-mobile-purchase] [data-mobile-quote-values] > * {
                margin-block: 0;
            }
            ui-modal[data-mobile-purchase] [data-mobile-quote-total] {
                grid-row: 1;
            }
            ui-modal[data-mobile-purchase] [data-mobile-quote-line] {
                display: flex;
                flex-wrap: wrap;
                align-items: baseline;
                justify-content: space-between;
                gap: 0.125rem 0.5rem;
            }
            ui-modal[data-mobile-purchase] [data-mobile-quote-note] {
                margin-block-start: 0.25rem;
            }
        }
    </style>
@endonce
