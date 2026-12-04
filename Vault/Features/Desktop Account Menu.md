---
status: shipped
created: 2026-10-08
feature: Desktop Account Menu
---

# Desktop Account Menu

## Goal

On a desktop screen, a signed-in customer opens the user icon and reaches Account, Orders, Wallet, or Profile in one click. Staff who can open the dashboard see that link in the same menu.

## Constraints

- Stack: Laravel 12, Livewire 4, Tailwind 4, Flux FREE only
- Category browse row stays the shopping navigation
- Wallet balance chip stays in the header

## Non-goals

- Mobile bottom nav (already one tap)
- Replacing categories with account links
- Duplicating the notification bell inside the menu

## Affected areas

- `app/Support/StorefrontShell.php`
- `resources/views/layouts/frontend/header.blade.php`
- Tests: `tests/Feature/StorefrontShellTest.php`

## Acceptance criteria

- [x] Desktop account menu lists Account, Orders, Wallet, Profile first
- [x] Dashboard appears only when the user can open it
- [x] Loyalty, referral, sales, and contact sit after a divider
- [x] Category browse row is unchanged
- [x] Tests: `php artisan test --compact tests/Feature/StorefrontShellTest.php tests/Feature/AccountHubTest.php`

## Shipped

- **Date:** 2026-10-08
- **Key files:** `StorefrontShell::desktopAccountMenu()`, desktop header account dropdown
- **Tests:** StorefrontShellTest + AccountHubTest, 15 passed

## Gotchas

- Activity stays on the bell. The account hub page still lists it.
- Blade `@if` inside a Flux component tag breaks the compiler. Conditional classes are built in `@php` before the tag.
- Logout stays a form button after the quieter links.
