---
status: review
created: 2026-12-04
feature: desktop-customer-storefront
---

# Desktop Customer Storefront

## Goal

A signed-in desktop customer can find a service and see the selected fixed package and its price before adding it to the cart or continuing.

## Scope

- Desktop home: compact service shelf, search in the header, and shortcuts to orders, wallet, cart, account, and contact. Category links use the existing category pages.
- Fixed package options and one-unit summary use the existing package overlay, cart, and buy-now action. A custom or mixed package keeps the existing purchase controls.
- Guest storefront, native app, payment and pricing rules, and deployment are outside this batch.

## Review

- Build: `npm run build` succeeded in the isolated preview.
- Targeted regressions: 29 passed (178 assertions). Command: `php artisan test --compact tests/Feature/CustomerHomeTest.php tests/Feature/BuyNowModalTest.php`.
- Arabic desktop browser check at 1440 px passed on synthetic catalog data: 18 visible services, search for PUBG, switch between 325 UC and 60 UC, verify each displayed total, and confirm 60 UC is visible in the cart. No order or payment was submitted. Custom-package fallback was covered by the targeted tests.
- The existing notification bell emitted an Alpine expression error independently of this flow; it was left unchanged.
- An illustrative price in Figma is not a pricing rule. Keep using the server-supplied quote and the storefront's price-visibility and currency behavior.

## Related

- [[Orders & Checkout]]

- [[Storefront Release Checklist]]
