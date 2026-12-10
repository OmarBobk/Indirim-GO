<style>
    .auto-workspace { min-inline-size: 0; --auto-line: #e4e4e7; --auto-fill: #fafafa; --auto-selected: #e0f2fe; --auto-accent: #075985; --auto-warn: #92400e; --auto-danger: #991b1b; }
    .dark .auto-workspace { --auto-line: #3f3f46; --auto-fill: #27272a; --auto-selected: #082f49; --auto-accent: #bae6fd; --auto-warn: #fde68a; --auto-danger: #fca5a5; }
    .auto-workspace .auto-metrics, .auto-workspace .auto-secondary { display: grid; align-items: start; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .625rem; }
    .auto-workspace .auto-metric { min-inline-size: 0; min-block-size: 4.75rem; display: flex; flex-direction: column; justify-content: center; gap: .125rem; border: 1px solid var(--auto-line); border-radius: .75rem; padding: .65rem .85rem; background: var(--auto-fill); font-size: .8125rem; line-height: 1.3; }
    .auto-workspace button.auto-metric:hover { border-color: var(--auto-accent); }
    .auto-workspace .auto-number { font-size: 1.35rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .auto-workspace [data-tone="info"] .auto-number, .auto-workspace .auto-filter[aria-pressed="true"] { color: var(--auto-accent); }
    .auto-workspace [data-tone="warn"] .auto-number, .auto-workspace .auto-warning { color: var(--auto-warn); }
    .auto-workspace [data-tone="danger"] .auto-number { color: var(--auto-danger); }
    .auto-workspace .auto-touch { display: inline-flex; align-items: center; min-block-size: 2.75rem; }
    .auto-workspace .auto-summary { cursor: pointer; font-weight: 600; min-block-size: 2rem; align-content: center; }
    .auto-workspace .auto-panel, .auto-workspace .auto-ops-subject, .auto-workspace .auto-ops-result { min-inline-size: 0; }
    .auto-workspace .auto-count { display: inline-flex; align-items: center; background: var(--auto-fill); border: 1px solid var(--auto-line); border-radius: 999px; padding: .12rem .5rem; font-size: .75rem; font-weight: 600; }
    .auto-workspace .auto-filters, .auto-workspace .auto-refs { display: flex; flex-wrap: wrap; gap: .4rem .65rem; }
    .auto-workspace .auto-filter, .auto-workspace .auto-run-button { border-radius: .5rem; padding-inline: .75rem; border: 1px solid var(--auto-line); font-size: .8125rem; font-weight: 600; }
    .auto-workspace .auto-filter[aria-pressed="true"], .auto-workspace .auto-run-button:hover { background: var(--auto-selected); border-color: var(--auto-accent); }
    .auto-workspace :is(button, a, summary):focus-visible { outline: 2px solid var(--auto-accent); outline-offset: 2px; }
    .auto-workspace .auto-ref { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .auto-workspace .auto-ops-item { display: grid; gap: .65rem; align-items: start; padding-block: .75rem; border-block-start: 1px solid var(--auto-line); overflow-wrap: anywhere; }
    .auto-workspace .auto-ops-item .auto-run-button { justify-self: start; }
    .auto-workspace .auto-tech-row { display: flex; justify-content: space-between; gap: .5rem; overflow-wrap: anywhere; }
    .auto-workspace .auto-tech-row dd { min-inline-size: 0; }
    .auto-workspace .auto-pagination :is(span,a)[aria-current="page"] { background: var(--auto-selected); color: var(--auto-accent); font-weight: 700; border-color: var(--auto-accent); }
    .auto-workspace .auto-history-table { border-collapse: collapse; }
    .auto-workspace .auto-history-customer { overflow-wrap: anywhere; }
    .auto-workspace #automation-run-history { scroll-margin-block-start: 1rem; }
    @media (min-width: 80rem) {
        .auto-workspace .auto-metrics { grid-template-columns: repeat(4,minmax(0,1fr)); }
        .auto-workspace .auto-ops-item { grid-template-columns: minmax(12rem,1.2fr) minmax(10rem,1fr) auto; align-items: center; }
    }
    @media (max-width: 64rem) {
        .auto-workspace .auto-history-table, .auto-workspace .auto-history-table tbody, .auto-workspace .auto-history-table tr:not(.auto-history-row) { display: block; }
        .auto-workspace .auto-history-table thead { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
        .auto-workspace .auto-history-row { display: grid; grid-template-columns: minmax(0,1fr) auto; grid-template-areas: "order status" "customer date" "reason reason" "action action"; padding: .75rem 1rem; gap: .3rem .5rem; }
        .auto-workspace .auto-history-row td { padding: 0; }
        .auto-workspace .auto-history-id, .auto-workspace .auto-history-duration { display: none; }
        .auto-workspace .auto-history-order { grid-area: order; }
        .auto-workspace .auto-history-status { grid-area: status; }
        .auto-workspace .auto-history-customer { grid-area: customer; }
        .auto-workspace .auto-history-date { grid-area: date; white-space: normal; }
        .auto-workspace .auto-history-reason { grid-area: reason; }
        .auto-workspace .auto-history-action { grid-area: action; text-align: start; }
        .auto-workspace .auto-history-row + .auto-history-row { border-block-start: 1px solid var(--auto-line); }
    }
    @media (max-width: 38rem) {
        .auto-workspace .auto-secondary { grid-template-columns: minmax(0,1fr); }
        .auto-workspace .auto-pagination { overflow-x: auto; }
    }
</style>
