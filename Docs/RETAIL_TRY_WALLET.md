# Retail TRY wallet rollout

## Phase 1: wallet and funding foundation (not activated)

Retail funding credits the exact entered TRY amount, at two decimal places. One account may have one wallet per currency. Existing storefront, API, wholesale wallet selectors and old conversion from PR #67 retain their current behavior. No existing balance, foreign-exchange remainder, order or ledger posting is converted or erased. The internal TRY funding action is not wired to customer routes; do not activate or use it on live data until the complete flow is ready.

## Phase 2: internal purchase and refund settlement (not activated)

The internal checkout validates the confirmed TRY price against server-side pricing and the configured rate, posts in TRY, and freezes the exact refund share for each fulfillment. Orders, supplier accounting and commissions retain their USD basis. The public storefront, instant admin refund, payment methods and mobile APIs are not switched. Nonzero checkout fees are deliberately not supported in the first pilot until their policy is explicit.

## Private web pilot (off by default)

The wallet links to a private web page for one named customer account. The page uses one configured active manual fixed-price product with no player requirements and a dummy payment method. It never instructs a real transfer. The same admin top-up and refund queues process requests; their amounts show the recorded currency. The public storefront/cart, instant operator refund, general wallet balance and mobile app are not switched.

Configuration requires `RETAIL_TRY_PILOT_ENABLED=true` and the three deployment-specific IDs `RETAIL_TRY_PILOT_USER_ID`, `RETAIL_TRY_PILOT_PRODUCT_ID`, and `RETAIL_TRY_PILOT_PAYMENT_METHOD_ID`. Do not set these on a real customer, real payment option or automated supplier product. Verify fixtures and backups before enabling this anywhere outside isolated tests. Turn the flag off (and refresh cached config) to stop new pilot actions without erasing money or ledger history.

## Before broad rollout

1. Eligibility: restrict the first retail pilot to designated customer accounts; use explicit currency selection, not language preference. Validate which payment methods actually accept TRY. No cross-currency transfers, mixed-tender payments or TRY credit facility in this pilot.
2. Checkout: catalog/supplier amounts and commission accounting remain in their recorded currency. Disclose the exact TRY total before any debit; persist the TRY charge, applicable rate snapshot, and allocation per line in the payment record. Reject stale quotes rather than taking a different amount. Use only the owned TRY wallet, fail on insufficient TRY even when USD is available, and keep payment idempotency currency-aware.
3. Refund: use the original posted debit and its wallet and line allocation, not the current rate or account default. Partial refunds must sum exactly to what was paid. Legacy USD refunds stay in USD. Reject duplicate and over-refunds. Verify against both automatic and admin fulfillment paths.
4. Review currency assumptions in the storefront, mobile API, notifications, dashboards, and ledger readers. Report TRY and USD separately or use explicit historical conversion; never sum nominal amounts across currencies. The current mobile client is not switched during the web pilot.
5. Pilot acceptance: deposit TRY 1,000.00; buy for TRY 300.00; balance is TRY 700.00; refund TRY 300.00 after changing the rate; balance is TRY 1,000.00. Verify no movement in USD and one posting per action. Plan rollback before enabling the pilot; never remove a wallet or exchange remainder to roll back a feature.
