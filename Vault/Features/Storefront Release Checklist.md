---
status: active
feature: storefront-acceptance
---

# Storefront Release Checklist

Every browser-facing storefront batch starts with a customer outcome, not a complete list of edge cases from the owner. The implementer owns the checks below and records what passed, failed, or could not be exercised. The owner decides whether the experience serves the business and resolves genuine product choices.

## Before changing code

1. Walk the existing entry point in a browser and identify the affected states and neighboring routes (including controls, accessibility, and back navigation). Record specific pre-existing failures separately.
2. Use the approved Figma board for visual decisions; use the application and tests for behavior. Preserve authorizations, price visibility, currency, custom amounts, validation, and checkout rules unless the task explicitly changes them.
3. Define the smallest complete customer journey and use synthetic accounts and catalog data. No real checkout, payment, message, or server deployment for smoke tests.

## Before handing off

- Verify the changed path in a live application on a desktop and a phone viewport (around 1440 px and 390 px; add a narrow 320 px check for dense controls). A successful build or an isolated component is not an end-to-end pass. When relevant, check Arabic RTL and a second theme, and keep a representative guest check.
- Follow the actual customer path, not only direct URLs: find a service, open the correct package, compare choices and prices, add to the cart, see confirmation with the dialog still open, and see the expected item, quantity, and total in the cart. Close or navigate back and confirm the UI does not retain stale feedback.
- Check touched alternate states: a longer package list, custom or mixed items, an empty cart, and browser reload/back. On narrow screens, important controls must remain reachable without sideways scrolling or being covered by navigation. A success message must be visible in its active surface and announced; errors must not look like success.
- Run the relevant focused feature tests, the frontend build, and verify that the delivered patch applies to its intended base. State browser, widths, theme, and untested points in the handoff. Do not describe partial verification as complete.

- In search, distinguish no matches from a failed request; clearing or shortening a query must not show an older response. Open a long list of package choices at 320 px and verify the close button and confirmation stay reachable after selecting the last option.
- Use real catalog art with different aspect ratios in visual reviews: square, landscape, portrait, broken URL, and no image. Verify the full art is readable in the home and reorder cards, category grid/list, search, package dialog, and cart. Catalog art uses a neutral fallback and must not crop; decorative category banners are separate.

- Check the homepage in both themes at the same viewport: artwork should dominate its card without a second panel; category and navigation selection should share an accent; keyboard focus and the search placeholder must be readable. Currency rate rounding in the storefront is display-only.

- On narrow home, use accounts with and without order history. Check that search and categories come before the catalog without a large empty reorder card, more categories can be opened and followed, and the last catalog tile can scroll above the fixed nav.

- For category and orders, check category grid and list, fixed and mixed package entry points, every visible order filter, no matches, pagination, detail and back navigation. Do not add delivery dates or payment facts unless the presenter has them.

- On mobile home, check English LTR and Arabic RTL, the returning-customer shortcuts (no clipped items), category labels on narrow displays, and product artwork, title and tap cue together.
- For wallet flows: verify the empty and populated ledger, filters, transaction ownership, and links to the original order or top-up. Check two payment methods, copy, preset/custom amount, optional proof, no method configured, and a pending request that blocks duplicate submission. Use fake payment details and do not approve a real top-up.
