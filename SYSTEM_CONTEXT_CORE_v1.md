# karman.store — AI Feature Delivery Context

Primary prompt context for Claude, Cursor, and other agents that plan or implement work in this repo. Refreshed from the codebase on **2026-10-02**. When this file and older notes disagree, trust the code and the files named here.

**Obsidian vault (`Vault/`):** feature briefs, domain notes, and the Ask → Plan → Agent pipeline. Start at `Vault/Karman Index.md` (legacy title; `Vault/İndirimGo Index.md` if present). ChatGPT setup: `Docs/CHATGPT_PROJECT_PROMPT.md`. Layout companion: `Docs/PROJECT_STRUCTURE.md` (July 2026 map — verify routes against `routes/web.php`). Permission companion: `database/seeders/RolesAndPermissionsSeeder.php` + `config/permission.php` (`Docs/roles.md` lags and omits clawback permissions).

**Flutter** is a separate repo. This repository is the Laravel app, the mobile HTTP contract, and the Node automation worker.

---

## 0. AI operator contract (read first)

- **Financial truth:** `wallet_transactions` + `wallets.balance` are authoritative. `system_events` is a mirror/timeline only.
- **Pricing truth:** server-side pricing is authoritative (`app/Domain/Pricing/*`, `CustomerPriceService`, `PriceCalculator`). Never trust client totals.
- **Cart model:** cart state is client-side (`localStorage` key `karman.cart.v1`), but checkout always revalidates and recalculates on server.
- **Access model:** backend routes are hidden by `backend` middleware and permission checks (404 on denial by design).
- **Mutation safety:** financial writes must stay transactional and idempotent (`lockForUpdate`, idempotency keys, `DB::afterCommit` side effects).
- **Financial realtime (M6.7):** workflow Actions emit after-commit allowlisted reason sets through `CustomerFinancialBroadcaster`; `WalletLedger` stays broadcast-unaware; payloads contain no financial values/record IDs; clients reconcile server truth.
- **Mobile auth:** customer-only `/api/v1` requires real Sanctum bearer PATs (web-session fallback rejected) with `mobile:access`, explicit 30-day expiry, no refresh token, and Fortify-backed 2FA challenges. Contract: `docs/api/v1/openapi.yaml`.
- **Mobile catalog (M2.1–M2.3, closed):** authenticated read endpoints `GET /api/v1/catalog/home`, `GET /api/v1/packages`, `GET /api/v1/packages/{id}` under `mobile-catalog` throttle. Package detail includes sanitized `requirements` (M3.1 additive). Final customer prices are server-calculated USD decimal strings plus trusted `FrontendMoney` display; Flutter must never compute authoritative prices. No shared public cache for priced responses. Flutter M2.2 discovery UI is on mobile `main`; local emulator base URL remains `http://10.0.2.2:8000/api/v1`.
- **Mobile purchase + orders (this repo):** single-line wallet checkout under `/api/v1` — `GET /wallet/summary`, `POST /checkout/quote`, `POST /checkout` (+ `Idempotency-Key`), `GET /checkout/status`, `GET /orders`, `GET /orders/{order_number}`. Quotes are informational with signed fingerprints; checkout revalidates via `CheckoutFromPayload`. When `prices_visible=false`, quote/checkout return `409 purchasing_unavailable` without ending the session. No multi-line/server cart. `GET /orders` accepts optional `q` and `customer_state` (`needs_attention|in_progress|delivered|refunded`). OpenAPI **1.4.0** at `docs/api/v1/openapi.yaml`. Config: `config/mobile_api.php`. See `Vault/Features/Mobile M3.0 — Purchasing Architecture.md` and `Vault/Features/Mobile M4.5.1 — Laravel Order Search.md`.
- **Optional realtime isolation:** authentication, fulfillment, and other authoritative flows must not fail when optional Reverb/Pusher publication fails. Use after-commit safe broadcasters (`ActivityLogBroadcaster`, `FulfillmentListBroadcaster`, `AdminOpsBroadcaster`, `BroadcastAutomationRunChanged`); durable state remains.
- **Agent rules:** follow `.cursor/rules/laravel-boost.mdc` for stack versions, conventions, and karman.store financial guardrails.
- **Track B (M7):** commission clawbacks M7.0–M7.2.4 are ancestral on `local/track-c1` / integrated release trees (routes `/admin/commission-clawbacks*`). Feature brief: `Vault/Features/M7 — Financial Risk and Admin Operations.md`. Permissions: `Docs/roles.md`.
- **Track C / C1:** **Production release complete** (2026-09-10) on `local/track-c1` @ `ecb3683` (+ staging FF). Worker `2026-09-09-c1.4b-artifact-privacy`; probe healthy; circuits enabled. Do not invent `wasim-ui-v2`. Canonical: `Vault/Features/C1 — Automation Reliability and Supplier UI Resilience.md`. Runbook: `Docs/AUTOMATION_OPERATIONS_RUNBOOK.md`.
- **Mobile:** customer API in this repo is OpenAPI **1.4.0** (auth, catalog, purchase, owned order list/search/detail). Flutter UI lives outside this repo.

---

## 1. Project identity

- **Repo:** karman.store.
- **Owner:** Omar.
- **Frontend brand:** İndirimGo.
- **Product type:** Laravel commerce + wallet operations platform (catalog, wallet, orders, fulfillments, topups, refunds, settlements, loyalty, bug ops, referral commissions, commission wallet payouts).

---

## 2. Stack baseline

- **PHP/Laravel:** PHP 8.4.x, Laravel 12, Livewire 4, Sanctum 4 (mobile PATs only).
- **Frontend:** Blade + Alpine + **Tailwind CSS 4.1** + Flux **FREE** components only (no Pro).
- **Flux overrides:** published views under `resources/views/flux/` (including modal); project CSS in `resources/css/app.css` (e.g. `.admin-themed-modal`).
- **Auth/ACL:** Laravel Fortify + Spatie permissions/roles. Username is the login key (`lowercase_usernames`).
- **Installed app packages (composer.json):** `laravel/ai`, `laravel/fortify`, `laravel/reverb`, `laravel/sanctum`, `livewire/flux`, `livewire/livewire`, `erag/laravel-pwa`, `maatwebsite/excel` (user export), `masmerise/livewire-toaster`, `power-components/livewire-powergrid`, `spatie/laravel-activitylog`, `spatie/laravel-backup`, `spatie/laravel-data`, `spatie/laravel-permission`. Dev: Boost, Pint, Pest, Telescope, Sail, Debugbar.
- **Not in this repo:** Browsershot, GA4 analytics, a Flutter app. Do not add packages unless Omar asks.
- **AI/MCP:** `laravel/ai` (Ops Assistant) + MCP route `POST /mcp/ops-assistant` when the MCP facade exists (`routes/ai.php`, loaded from `bootstrap/app.php`).
- **Realtime:** Reverb + Echo. Push: Firebase FCM (`FirebasePushService`, `config/firebase.php`).
- **Testing/style:** Pest + PHPUnit, Pint (`vendor/bin/pint --dirty` before finishing PHP edits).
- **PWA:** `erag/laravel-pwa`; install button gated by `install_pwa_app`.
- **Local dev:** `composer run dev` runs `php artisan serve`, queue listen, and Vite together. Health check: `GET /up`.

---

## 3. Architecture map (where to implement changes)

- **Routes:** `routes/web.php`, `routes/api.php`, `routes/settings.php`, `routes/automation.php`, `routes/ai.php`, `routes/channels.php`, `routes/console.php`. Wired in `bootstrap/app.php` (no HTTP Kernel).
- **Livewire pages:** single-file components `resources/views/pages/**/⚡*.blade.php`, registered with `Route::livewire('/path', 'pages::…')`. Class-based widgets stay in `app/Livewire/`. Layouts: `layouts::frontend` / backend sidebar layout.
- **Catalog shape:** `Category` → `Package` → `Product`. Products are `fixed` or `custom` amount (`ProductAmountMode`). Customer price is server-side (`CustomerPriceService`, `PriceCalculator`, `app/Domain/Pricing/*`, pricing rules, per-user overrides). `WebsiteSetting.prices_visible` hides storefront/mobile prices; it does not rewrite historical order money.
- **Domain actions:** `app/Actions/*` (Orders, Fulfillments, Topups, Refunds, Pricing, Users, Commissions, Packages, SupplierPrices, Dashboard, …).
- **Pricing domain:** `app/Domain/Pricing/PricingEngine.php`, `CustomAmountValidator.php`, `PriceQuoteDTO.php`.
- **Registration security domain:** `app/Domain/Security/*` (Turnstile, honeypot, registration rate limits) — public self-register only.
- **Financial services:** `SystemEventService`, `OperationalIntelligenceService`, `WalletSpendPolicy`, `WalletLedger`.
- **Fulfillment automation:** `FulfillmentAutomationService`, `app/Actions/Fulfillments/*Automation*`, `app/Jobs/DispatchFulfillmentAutomationJob.php`, worker callbacks in `FulfillmentAutomationCallbackController`.
- **Supplier price scans:** `SupplierPriceScanService`, `app/Actions/SupplierPrices/*`, admin UI `/price-drift`, worker price-scan callbacks.
- **Browser worker (Node/Playwright):** `automation-worker/` — executes supplier drivers + price scans; Laravel owns all business state.
- **UI/state boundary:** Livewire for server state; Alpine for UI/cart state. Dashboard UI uses Blade components under `resources/views/components/dashboard/*` plus service-built payloads. Customer order “delivered” display uses `CustomerDeliveredPayload` (filters automation internals, extracts image URLs).
- **Observability:** Spatie activity log + `system_events` + push logs + fulfillment automation run records/artifacts; admin exception badge counts via `GetAdminExceptionCounts`.

---

## 4. Critical invariants (do not break)

1. Every wallet balance mutation corresponds to one posted wallet transaction and one financial system event.
2. Never derive balances from `system_events` or Activity. Posted money uses `LedgerMoney` (BCMath scale 2).
3. Payment/refund/topup/settlement/clawback writes run inside DB transactions with row locks.
4. Idempotency on money paths is mandatory (`purchase:order:{id}`, `refund:*`, `settlement:{id}`, `commission_credit:{commission_id}`). Mobile checkout stores only a hash of `Idempotency-Key` (72-hour retention, `mobile_checkout_attempts`).
5. Notification/realtime emissions happen after commit (`DB::afterCommit`).
6. Custom-amount lines remain quantity-1 semantic lines with `requested_amount`.
7. Pricing-rule coverage must include computed custom-amount entry totals.
8. Backend visibility must remain permission-based (no role-only shortcuts). Missing backend permission returns **404**, not 403.
9. Commission payouts are wallet credits (`commission_credit`) and must be idempotent by `commission_credit:{commission_id}`.
10. Customer wallet balance **may be negative** under an Active credit facility; spend checks use `WalletSpendPolicy` / `availableToSpend()`, not raw `balance >= total`. Platform wallets never overdraft. Salesperson clawback debt is a separate floor (`allowClawbackDebt` on `commission_reversal` only) and must not reuse the customer credit facility.
11. **Not every posted write goes through `WalletLedger`.** Ledger posts: wallet adjustments, profit settlements, commission reversals, clawback waivers, reversal corrections. Direct balance mutation still used by: `PayOrderWithWallet` (purchase debit), `ApproveTopupRequest`, `ApproveRefundRequest`, `CreatePayoutBatch` (commission credit). Do not “migrate” a path onto the ledger unless that is the task.

---

## 5. Authentication, permissions, and roles

- **Fortify config reality:** `username` auth key, `lowercase_usernames=true`, `home='/'`, registration currently enabled in features array.
- **Public registration security (self-register only):** `App\Http\Controllers\Auth\RegisteredUserController` runs `GuardRegistrationAttempt` before `CreateNewUser`. Controls: honeypot (`config('security.registration.honeypot_field')`), IP/email rate limits (`config/security.php` / `REGISTRATION_*` env), Cloudflare Turnstile (`config('services.turnstile')` / `TURNSTILE_*`). Local: set `TURNSTILE_ENABLED=false`. Admin/salesperson-created users bypass these guards.
- **Backend gate:** `EnsureBackendAccess` checks `config('permission.backend_permissions')` and returns 404 when blocked.
- **Session gate:** `EnsureAccountCanUseSession` logs the user out when the account is blocked or deactivated after login.
- **Backend-entry permissions** (`config/permission.php` `backend_permissions` — need at least one): `view_dashboard`, `manage_users`, `manage_sections`, `manage_products`, `manage_topups`, `adjust_wallets`, `manage_wallet_credit`, `view_referrals`, `create_orders`, `edit_orders`, `delete_orders`, `view_orders`, `view_fulfillments`, `manage_fulfillments`, `view_refunds`, `process_refunds`, `view_activities`, `manage_settlements`, `view_commission_clawbacks`, `process_commission_clawbacks`, `waive_commission_clawbacks`, `manage_commission_clawback_disputes`, `correct_commission_clawbacks`, `view_historical_commission_exposure`, `manage_bugs`, `update_product_prices`.
- **Seeded but not backend-entry:** `manage_user_prices` (per-user price overrides), `manage_loyalty_tiers`, `manage_referred_users` (salesperson `/salesperson/users` — route `can:` still applies), `customer_profile`, `install_pwa_app`.
- **Seeded role defaults** (`RolesAndPermissionsSeeder`): admin = all; salesperson = `view_referrals`, `manage_referred_users`, `view_orders`, `create_orders`, `edit_orders`; supervisor = `view_dashboard`, `view_referrals`, `view_orders`, `create_orders`; customer = `customer_profile`. Ops pages are extra permission grants, not implied by the supervisor role name.
- **Roles:** admin, supervisor, salesperson, customer.

---

## 6. Role-based feature surface

- **Customer:** browse catalog, cart, buy-now/custom amount, wallet (balance may be negative when credit facility is Active), orders/details, loyalty, Activity, locale switch. Referral link only with `view_referrals`.
- **Supervisor/operations:** fulfillment queues and claim workflow, refunds, topups, customer funds, settlements, bugs inbox; credit facility when granted `manage_wallet_credit`; clawback inbox when granted the matching clawback permissions.
- **Salesperson:** `/salesperson-dashboard` and `/referral-link` (`view_referrals`); referred-user list `/salesperson/users` (`manage_referred_users`); earnings at `/wallet/earnings` when that route is registered.
- **Admin:** ops pages + system events + user management (including Excel export) + commissions + payout requests + commission clawbacks + website settings + **credit facility** + **fulfillment automation** (`/admin/automation`, `admin` middleware) + **Ops Assistant** (`/admin/assistant`) + **Wasim price drift** (`/price-drift`, `update_product_prices`).

---

## 7. Pricing and checkout flow

- **Buy-now quote API is active (not a stub):** `POST /api/pricing/buy-now-custom-amount-quote` via `BuyNowCustomAmountQuoteController`.
- **Checkout orchestration:** `CheckoutFromPayload` -> `CreateOrderFromCartPayload` -> `PayOrderWithWallet` -> `CreateFulfillmentsForOrder`.
- **Checkout result:** `CheckoutFromPayload::handle()` returns `CheckoutResult` (`order` + `reusedExistingOrder`) for honest UI messaging.
- **Cart idempotency (`cart_hash` in order meta):**
  - **`PendingPayment`** orders with the same cart fingerprint are always reused (resume abandoned checkout).
  - **`Paid`** orders are reused only within **`config('billing.checkout_paid_idempotency_minutes')`** (default 5; env `BILLING_CHECKOUT_PAID_IDEMPOTENCY_MINUTES`) — double-submit protection, not lifetime dedup.
  - Older paid orders with the same cart allow **repurchase** (fixes ghost success when admin failed fulfillments without refund).
  - Cart + buy-now show `checkout_order_already_placed` when reusing a recent paid order; otherwise `payment_successful_order_processing`.
- **Custom amount validation:** min/max/step/hard-cap rules; server reprices via pricing domain + services.
- **Order snapshots:** `pricing_meta` persists decision inputs/results for auditability.

---

## 8. Financial core (wallet, topup, refund, settlement, credit facility)

- **Wallet ledger:** posted tx sum mirrors stored balance; reconcile command validates and fixes drift.
- **Transaction types** (`WalletTransactionType`): `topup`, `purchase`, `refund`, `adjustment`, `settlement`, `commission_credit`, `commission_reversal`, `commission_clawback_waiver`, `commission_reversal_correction`.
- **Public refs:** wallet tx `WTX-*`, topup request `TUP-*`, clawback `CLB-*`, clawback decision `CLD-*`, orders `ORD-*` (`order_number`). Generators live in `app/Support/*PublicRef.php`.
- **Topup creation:** `CreateTopupRequestAction` atomically creates topup request + pending wallet tx.
- **Topup conversion behavior:** TRY-entered topups are converted to USD ledger values using configured rate.
- **Topup proof UI behavior:** wallet page gates file requirement with `attachProof`; proof optional when disabled.
- **Refund posting:** `ApproveRefundRequest` enforces duplicate-refund protection before posting credit.
- **Settlement:** `profit:settle` posts platform settlement transactions idempotently.

### Credit facility / overdraft (customer wallets)

- **Model:** one customer wallet per user; `wallets.balance` **may go negative** when a credit facility is granted and Active. Platform wallets never have a credit facility (effective limit always `0`).
- **Debt repayment:** topups/credits increase balance via normal arithmetic — there is **no** separate repayment flow. Paying down debt is just posting credits.
- **Fields (keep both grant + operational status):**
  - `credit_enabled` — facility granted (bool)
  - `credit_limit` — max overdraft ceiling (decimal)
  - `payment_terms_days` — Net N terms (nullable when not granted)
  - `credit_status` — nullable `Active`/`Suspended` when granted; **must be `null` when not granted**
- **Invalid combos forbidden:** disabled ⇒ `credit_status` null; enabled ⇒ `Active`|`Suspended` only. Do **not** consolidate `credit_enabled` into status.
- **Wallet helpers:** `effectiveCreditLimit()`, `minimumAllowedBalance()`, `availableToSpend()`, `availableCredit()`, `outstandingDebt()`, `isOverdrawn()`. Effective limit requires customer type + `credit_enabled` + status `Active` (Suspended / disabled / platform ⇒ `0.00`).
- **Spend gate:** `WalletSpendPolicy` + `WalletSpendDecision` + `WalletSpendFailureReason` + `WalletSpendDeniedException`. `PayOrderWithWallet` calls the policy after wallet lock (`assertCanDebit` vs `availableToSpend`), then posts with a direct balance decrement + `WalletTransaction` (not `WalletLedger`).
- **`WalletLedger` floor:** debits use `Wallet::minimumAllowedBalance()` after lock (Active credit facility can be below zero). Callers cannot forge a lower floor unless `allowClawbackDebt` is set. That flag is only for `postCommissionReversal`. Generic adjustments must not forgive clawback debt.
- **Admin UI:** `/credit-facility` (`can:manage_wallet_credit`) — ops list with filters (relevant/granted/active/suspended/overdrawn/not_granted), review-before-save confirm, `UpdateCreditFacility` action. Limit cannot be set below outstanding debt. Audit: activity + system event `wallet.credit_facility.updated` with `previous_*` / `new_*` props (limit, terms, enabled, status).
- **Customer UX:** `CustomerWalletDisplay` — stacked header balance (green positive / red debt), Limit/Available secondary when facility Active; mobile header chip surfaces limit/available without opening wallet. Wallet timeline humanized via `CustomerSystemEventPresenter` when timeline `audience="customer"`.
- **Config:** `billing.wallet_credit_limit_max`, `billing.wallet_payment_terms_days` (`config/billing.php`).
- **Out of scope unless the task says so:** debt forgiveness / write-off; migrating purchase, topup, refund, or commission-credit posts onto `WalletLedger`.

### Customer Financial Centre (M6)

Overview, posted ledger, top-up workflow, refund workflow, salesperson earnings, and invalidation-only realtime. Canonical note: `Vault/Features/Customer Financial Centre.md` and `Vault/Domains/Wallet & Ledger.md`.

- **Intended routes:** `/wallet`, `/wallet/transactions`, `/wallet/transactions/{WTX-*}`, `/wallet/topups`, `/wallet/topups/{TUP-*}`, `/wallet/topup`, `/wallet/refunds`, `/wallet/refunds/{WTX-*}`, `/wallet/earnings` (`can:view_referrals`).
- **Route gap (code as of 2026-10-02):** the Livewire pages exist under `resources/views/pages/frontend/⚡wallet-*.blade.php`, and presenters/tests call `wallet.transactions.*`, `wallet.topups.*`, `wallet.refunds.*`, `wallet.earnings.index`. `routes/web.php` currently registers only `/wallet` and `/wallet/topup`. Do not treat the other paths as live until they are registered again.
- **Realtime:** `CustomerFinancialBroadcaster` after commit. Reasons: `TransactionPosted`, `BalanceChanged` (repair only), `CreditFacilityChanged`, `TopupStateChanged`, `RefundStateChanged`, `CommissionStateChanged`, `PayoutRequestStateChanged`. Payload has no amounts or record ids. Client: `resources/js/customer-financial-invalidation.js`. `WalletLedger` does not broadcast.

---

## 9. Fulfillment operations

- **Claim model:** explicit `claimed_by` / `claimed_at`; claim only when queued/unclaimed.
- **Task cap:** claim flow enforces max active processing tasks per actor.
- **Ownership semantics:** non-admin updates tied to claim ownership; policies enforce boundaries.
- **Custom amount fulfillment:** one fulfillment per custom amount order line.

### Browser fulfillment automation

- **Provider assignment:** packages store `fulfillment_provider` (`null` = manual, `browser:{supplier}` = automated). Packages admin table has a pill toggle (`TogglePackageFulfillment`); edit form selects supplier + optional `package_api`.
- **Eligibility:** `FulfillmentAutomationService::isEligible()` — requires env config + `WebsiteSetting::automation_enabled` + queued unclaimed browser fulfillment on paid order, no active/succeeded run, no blocking refund, **and Wasim purchase circuit enabled**. Separate **`isEligibleForReconcile()`** for Wasim reconcile phase (requires reconcile circuit enabled).
- **Run lifecycle (purchase):** `ReserveFulfillmentAutomationRun` → `DispatchFulfillmentAutomationRun` (HMAC-signed POST to worker) → worker callbacks → `IngestFulfillmentAutomationResult`.
- **Ingest outcomes:** `success`, `failed`, `needs_review`, **`submitted`** (Wasim purchase accepted at supplier — fulfillment stays processing), **`pending_reconcile`** (order not terminal yet on supplier orders page).
- **Wasim two-phase flow:**
  1. **Purchase** (`automation_phase: purchase`) — worker submits order on product page; popup `Processing_OK_wait` + supplier order id → `submitted` → schedule reconcile.
  2. **Reconcile** (`automation_phase: reconcile`) — worker opens Wasim customer orders page, checks Cancelled → Completed → New tabs; outcomes map to failed (cancelled + auto-refund path), success (complete fulfillment), or `pending_reconcile` (retry with backoff).
  - Jobs: `ScheduleWasimOrderReconcile`, `DispatchWasimReconcileJob`, `ReserveFulfillmentAutomationReconcileRun`.
- **Run statuses:** `reserved`, `dispatched`, `running`, `succeeded`, `failed`, `needs_review`, `cancelled` (`FulfillmentAutomationRunStatus`).
- **Circuits (C1.3):** `automation_supplier_circuits` per supplier+capability (`purchase` / `reconcile` / `price_scan`); states `enabled` / `paused_auto` / `paused_manual` / `probe_required`. Open circuit blocks new dispatch only — does not fail queued, refund, or cancel submitted supplier orders. Policy: `AutomationCircuitPolicy` (Laravel). Observe: `ObserveAutomationSafetySignal`.
- **Scheduled dispatch:** `fulfillment:dispatch-automation` (every minute when enabled); stale sweep: `fulfillment:sweep-stale-automation-runs`.
- **Admin UI:** `/admin/automation` (admin role) — **C1.1–C1.3 operations board** (health cards incl. probe + three circuit cards, working now, waiting recovery, waiting supplier, scheduled reconcile, needs attention, recent outcomes) + runs inbox (Reverb), needs-review queue, worker health/build check, Wasim credentials, **clear browser session**, **run health probe**, **pause/resume circuits**, progress timeline, retry/cancel.
- **Progress (C1.1):** worker HMAC `POST /internal/automation/runs/{uuid}/progress`; snapshot columns + bounded events; heartbeats do not create event rows or flood broadcasts. C1.2 adds UI/contract version fields + `ui_*` / `page_contract_*` steps.
- **Wasim credentials:** `website_settings.wasim_automation_username` / `wasim_automation_password` (encrypted) override env; saving credentials calls worker **`POST /v1/sessions/clear`** for `wasim-main` session. Worker stores credential fingerprint per session and invalidates stale Playwright `storageState` when credentials change.
- **Intervention actions:** `CancelFulfillmentAutomationRun`, `RetryFulfillmentAutomation`, admin claim cancels active runs (`ClaimFulfillment`).
- **Worker:** `automation-worker/` Playwright; Wasim **`wasim-ui-v1` adapter** + detection/contracts; build `2026-08-05-c1.2-ui-adapters`; progress reporter; suppliers in `config/fulfillment_automation.php`.
- **Callbacks:** `POST /internal/automation/runs/{uuid}/result|progress|artifacts` (HMAC). Worker: `POST /v1/runs`, **`POST /v1/sessions/clear`**, **`POST /v1/price-scans`**, **`POST /v1/suppliers/wasim/probe`** (HMAC, non-mutating). Artifacts at `admin/fulfillment-automation/runs/{run}/artifact`.
- **Wasim health probe (C1.2/C1.3):** Laravel `RunWasimHealthProbe` + `WasimHealthProbeStore` (cache); scheduled `fulfillment:probe-wasim-health`; never clicks buy or mutates money. Healthy probe may move `paused_auto` → `probe_required`; does **not** itself enable dispatch or complete fulfillments. Failed probe may open relevant circuit via typed codes. Does not toggle `automation_enabled`.

### Supplier price scanning (Wasim)

- **Purpose:** Compare catalog entry prices vs live Wasim product prices; surface drift for staff with `update_product_prices`.
- **UI:** `/price-drift` (`pages::backend.price-drift.index`) — start scan, review drift, apply scanned entry prices; related display helpers on `/product-entry-prices`.
- **Orchestration:** `StartSupplierPriceScan` → `DispatchSupplierPriceScan` → worker `POST /v1/price-scans` → `IngestSupplierPriceScanResult` (`POST /internal/automation/price-scans/{uuid}/result`). Stale sweep: `wasim:sweep-stale-price-scans`. Start gated by Wasim **price_scan** circuit (C1.3); typed scan failures may observe that circuit only.
- **Reactive flags:** fulfillment ingest can flag products (`FlagProductSupplierPriceFromFulfillment`) when supplier price/margin issues appear; optional notifications to `update_product_prices` holders.
- **Config:** `config('fulfillment_automation.price_scan')` (enabled, schedule, drift tolerance, notify flags) + `config('fulfillment_automation.circuits')`. Requires automation enabled + worker.

---

## 10. Referral and commissions domain

- **Referral attribution:** query param `?ref=` captured by `CaptureReferralFromQuery` middleware to signed cookie.
- **Config:** `config/referral.php` (`cookie_name`, `cookie_ttl_minutes`).
- **User fields:** referral code + referred-by linkage (`referral_code`, `referred_by_user_id`).
- **Commission model:** `commissions` table, `CommissionStatus` enum (`pending`, `credited`, `failed`), commission rate snapshots, optional `payout_batch_id`, and unique `wallet_transaction_id`.
- **Creation trigger:** commissions are generated in `PayOrderWithWallet` after order payment/fulfillment creation.
- **Failure interaction:** refund approval marks related pending commissions as failed.
- **Payout flow:** admins use `CreatePayoutBatch` through `/admin/commissions` (`can:manage_settlements`) to credit eligible completed/aged commissions to salesperson wallets. It creates `payout_batches`, posts `commission_credit` wallet transactions, records `wallet.commission.credited`, marks commissions `credited`, and notifies recipients after commit.
- **Eligibility:** commission must be pending, not already batched/credited, order paid older than `WebsiteSetting::getCommissionPayoutWaitDays()`, and related fulfillment(s) completed; payout total must meet `WebsiteSetting::getCommissionPayoutMinAmount()` unless explicitly bypassed for a single admin credit.
- **Salesperson dashboard:** `/salesperson-dashboard` (`can:view_referrals`) uses `SalespersonDashboardService` + `resources/views/components/dashboard/*`. Frontend `/referral-link` also requires `can:view_referrals`. Referred customers: `/salesperson/users` (`manage_referred_users`).
- **Payout requests:** salesperson request via `RequestSalespersonPayout`; admin queue `/admin/payout-requests` (`can:manage_settlements`). Blocked while clawback debt remains.
- **Clawbacks (M7, shipped):** late refund of a credited commission creates a `CommissionClawback` obligation (`CLB-*`). `ProcessCommissionClawback` posts `commission_reversal` through `WalletLedger::postCommissionReversal` (salesperson wallet may go negative; customer credit facility is not reused). Admin inbox `/admin/commission-clawbacks` and `{CLB-*}` (`view_commission_clawbacks`). Retry does not post money. Waiver (`waive_commission_clawbacks`): unposted full → status `waived` with no wallet tx; posted full/partial → credit `commission_clawback_waiver`. Disputes pause unposted processing (`manage_commission_clawback_disputes`). Corrections credit `commission_reversal_correction` (`correct_commission_clawbacks`) under a shared cap with waivers. Historical exposure `/admin/commission-clawbacks/historical-exposure` is read-only (`view_historical_commission_exposure`) and must not create clawbacks or wallet posts. Stale sweep: `commission-clawbacks:sweep-stale`. Canonical: `Vault/Features/M7 — Financial Risk and Admin Operations.md`.

---

## 11. Realtime, notifications, Activity, and bugs

- **User private channel:** `private-App.Models.User.{id}` (notifications + `CustomerActivityInvalidated`).
- **Admin channels:** `admin.fulfillments`, `admin.topups`, `admin.activities`, `admin.system-events`, `admin.bugs`, `admin.automation`, **`admin.ops-dashboard`** (`view_dashboard`). Channel auth is in `routes/channels.php`. Some admin channels still check `hasRole('admin')` (topups, activities, system-events, automation); fulfillments and bugs check permissions. Do not widen a role check into a permission check without an explicit task.
- **Customer notifications = delivery + authoritative unread truth** (`notifications` table / `unreadNotifications()`).
- **Customer Activity = projection only** (not financial/ops truth). Canonical route `/activity` (`activity.index`); `/notifications` is a compatibility alias to the same Livewire page.
- **Read model:** `GetCustomerActivity` orchestrates `NotificationActivityReader` + `TopupActionRequiredReader` + `RefundActionRequiredReader` + `OrderActionRequiredReader` → `CustomerActivityMerger` → DTOs → `CustomerActivityPresenter` (typed destinations; never trust stored notification URLs).
- **Activity filters:** `all` | `unread` | `action_required` (+ optional category). Action-required rows use domain unresolved state; unread never means unresolved.
- **Home:** authenticated home keeps Command → Personal → Browse → Catalog; Operational zone is a hidden placeholder (Needs attention island not mounted on Home). Action-required items surface on `/activity`.
- **Realtime invalidation:** domain/notification → after-commit broadcast → private user channel → JS coalescer (~600ms) → Livewire `customer-activity-invalidate`. Activity page 1 refreshes feed; page 2+ sets pending-refresh banner + `skipRender()` (zero feed reads until Refresh). Coordinator owns one unread COUNT and dispatches `customer-unread-count-updated`.
- **Bell:** notifications only; latest-five lazy until dropdown open; unread badge from coordinator. Mobile top bar shows wallet chrome + bell.
- **Perf notes:** request-local Activity fetch memo; `WebsiteSetting::instance()` request-attribute memo; fulfillments `order_id` / `order_item_id` indexes (`2026_07_28_183808_add_fulfillments_order_indexes_if_missing`).
- **Deploy:** `BROADCAST_CONNECTION=reverb`, Reverb app/Vite keys, restrict `allowed_origins`, `SESSION_SECURE_COOKIE` + HTTPS + `SESSION_DOMAIN`, run migration, `npm run build`, keep Reverb/queue workers healthy.
- **Bug operations:** quick report flow + `/admin/bugs` inbox + attachment access route.
- **Push hygiene:** dedup by notification id, invalid token cleanup, telemetry in `push_logs`.

---

## 11b. Ops Assistant (admin AI)

- **Page:** `/admin/assistant` — `App\Livewire\Admin\AssistantChat` (admin role + `throttle:20,1`).
- **Sidebar:** Operations group link **Ops Assistant** (`chat-bubble-left-right` icon) for `@role('admin')`.
- **Agent:** `App\Ai\Agents\OpsAssistant` — read-only lookups via Laravel AI tools (`LookupOrderTool`, `LookupWalletTool`, `LookupFulfillmentTool`) backed by `app/Actions/AiAssistant/Fetch*Data.php`.
- **Persistence:** per-admin conversation key `ops_assistant.conversation.{user_id}` (Laravel AI conversations).
- **Config:** `OPENAI_API_KEY`, `OPENAI_MODEL`, `OPENAI_BASE_URL` in `.env`; UI errors when missing/invalid/quota.
- **MCP (optional):** `routes/ai.php` — `POST /mcp/ops-assistant` (`OpsAssistantServer`) for external MCP clients; admin-authenticated.

---

## 12. Localization and currency presentation

- **Locales:** en/ar; session + persisted user preference (`locale`, `locale_manually_set`).
- **Language switch route:** `language/{locale}` updates session and authenticated user preference lock.
- **Login locale sync:** coordinated through `SyncAuthenticatedUserLocale` and `SupportedLocale`.
- **Currency display parity:** use `FrontendMoney` to keep Blade formatting aligned with JS behavior.

---

## 13. AI-safe implementation checklist

- Read first: `routes/web.php` or `routes/api.php`, the target Action, relevant Policy, and a nearby Pest test before editing.
- Preserve invariants in sections 4 and 8 for any money/order/fulfillment change.
- For pricing changes, verify both fixed and custom-amount paths.
- For permission changes, verify route middleware + policy + UI gating together.
- For realtime changes, ensure no event is emitted before transaction commit.
- For automation changes, preserve HMAC callback verification, idempotent run ingestion, and eligibility guards; do not move financial truth into worker callbacks.
- Prefer Actions over new Services unless orchestration/IO warrants it; keep Livewire thin.
- Add/update tests in `tests/Feature` for regression-prone behavior (`FulfillmentAutomationTest`, `AutomationAdminTest`, `CheckoutFlowTest`, `AiAssistant/*`, `PackagesPageTest`, `SupplierPriceScanTest`, `Auth/RegistrationTest`).

---

## 14. Milestone index

Current product truth is §§0–13 and §15. Vault feature notes hold acceptance detail. Commit-by-commit history is in git, not here.

- **Pricing / checkout:** server pricing domain, buy-now quote API, `cart_hash` reuse for `PendingPayment` plus a short paid window (`CheckoutResult`).
- **Wallet:** credit facility / overdraft, Financial Centre read models (M6), `WalletLedger` for adjustments, settlements, and clawback money. Purchase, topup approval, refund approval, and commission credit still mutate balance directly.
- **Commissions:** referral cookie, payout batches, salesperson dashboard, M7 clawbacks through historical exposure (`Vault/Features/M7 — Financial Risk and Admin Operations.md`).
- **Activity:** `/activity` projection + realtime invalidation (`Vault/Features/Customer Activity.md`). Home “needs attention” island is not mounted.
- **Automation:** Wasim purchase → reconcile, circuits, health probe, price scans, `/admin/automation`, `/price-drift` (`Vault/Features/C1 — Automation Reliability and Supplier UI Resilience.md`).
- **Mobile API in this repo:** auth + 2FA challenge, catalog, single-line checkout, owned orders with `q` / `customer_state`. Contract 1.4.0.
- **Ops Assistant:** `/admin/assistant` read-only lookups.

---

## 15. Routes quick reference

- **Public:** `/`, `/categories/{category:slug}`, `/cart`, `/contact`, `/404`, `language/{locale}`, `GET /api/storefront/packages/search`, `GET /up`.
- **Auth+verified (storefront), registered in `routes/web.php`:** `/account`, `/profile`, `/profile/edit`, `/wallet`, `/wallet/topup`, `/loyalty`, `/referral-link` (`can:view_referrals`), `/orders`, `/orders/{order_number}`, `/activity`, `/notifications` (alias of Activity), `/topup-proofs/{proof}`, `/bug-attachments/{attachment}`, `POST /api/pricing/buy-now-custom-amount-quote`.
- **Financial Centre pages exist but are not registered in `routes/web.php` today:** transactions, transaction detail, topup list/detail, refunds list/detail, earnings. See §8.
- **Settings** (`routes/settings.php`): `/settings/profile`, `/settings/password`, `/settings/appearance`, `/settings/two-factor`.
- **Backend:** `/dashboard`, `/salesperson-dashboard`, `/salesperson/users`, `/salesperson/users/{user}`, `/categories`, `/packages`, `/products`, `/product-entry-prices`, `/price-drift`, `/pricing-rules`, `/loyalty-tiers`, `/admin/orders`, `/admin/orders/{order}`, `/admin/activities`, `/admin/system-events`, `/admin/users`, `/admin/users/export`, `/admin/users/{user}`, `/admin/users/{user}/audit`, `/fulfillments`, `/refunds`, `/topups`, `/customer-funds`, `/wallet-adjustments`, `/credit-facility`, `/settlements`, `/admin/commissions`, `/admin/payout-requests`, `/admin/commission-clawbacks`, `/admin/commission-clawbacks/historical-exposure`, `/admin/commission-clawbacks/{clawback}`, `/admin/notifications`.
- **Bugs:** `/admin/bugs`, `/admin/bugs/{bug}` (`can:manage_bugs`).
- **Admin middleware (role, not a permission):** `/admin/website-settings`, `/admin/automation`, `/admin/assistant` (`throttle:20,1`).
- **Mobile API (`routes/api.php`, prefix `/api/v1`):** `POST auth/login`, `POST auth/two-factor-challenge`, then Sanctum + `mobile:access` + `mobile.account`: `POST auth/logout`, `GET me`, catalog (`catalog/home`, `packages`, `packages/{id}`), purchase reads (`wallet/summary`, `checkout/quote`, `checkout/status`, `orders`, `orders/{order_number}`), `POST checkout`. Locale: `Accept-Language` via `SetApiLocale` (`en`/`ar`).
- **Automation (internal):** `POST /internal/automation/runs/{uuid}/result|progress|artifacts`, `POST /internal/automation/price-scans/{uuid}/result` (HMAC, CSRF exempt). Admin artifact: `GET /admin/fulfillment-automation/runs/{run}/artifact`. Worker (`automation-worker/`): `POST /v1/runs`, `/v1/sessions/clear`, `/v1/price-scans`, `/v1/suppliers/wasim/probe`.
- **AI/MCP:** `POST /mcp/ops-assistant`.
- **Schedule** (`routes/console.php`): `fulfillment:dispatch-automation` (every minute when enabled), stale automation sweep, `loyalty:evaluate` daily, `backup:run|clean|monitor`, artifact prune, `commission-clawbacks:sweep-stale` every five minutes, `mobile-checkout:prune-attempts` hourly, Wasim price scan + stale sweep, Wasim health probe.

---

## 16. Primary source files for AI prompts

- `routes/web.php`, `routes/api.php`, `routes/settings.php`, `routes/automation.php`, `routes/channels.php`, `routes/console.php`, `routes/ai.php`, `bootstrap/app.php`
- `config/permission.php`, `config/fortify.php`, `config/referral.php`, `config/fulfillment_automation.php`, `config/billing.php`, `config/security.php`, `config/mobile_api.php`, `config/services.php` (`turnstile`, `openai`), `config/loyalty.php`, `config/storefront.php`
- `database/seeders/RolesAndPermissionsSeeder.php`
- `docs/api/v1/openapi.yaml` (mobile contract 1.4.0)
- `app/Actions/Orders/CheckoutFromPayload.php`, `CheckoutResult.php`, `CreateOrderFromCartPayload.php`, `PayOrderWithWallet.php`
- `app/Actions/MobilePurchase/*`, `app/Actions/MobileOrders/ListMobileOrders.php`, `app/Actions/MobileCatalog/*`, `app/Actions/MobileAuth/*`
- `app/Actions/Wallets/UpdateCreditFacility.php`, `AdjustWallet.php`
- `app/Services/WalletSpendPolicy.php`, `WalletLedger.php`, `app/Support/LedgerMoney.php`
- `app/Models/Wallet.php`, `app/Enums/CreditFacilityStatus.php`, `WalletTransactionType.php`, `WalletSpendFailureReason.php`
- `app/Actions/Financial/*`, `app/Actions/Earnings/GetSalespersonEarnings.php`, `app/Support/CustomerFinancialPresenter.php`, `app/Support/Financial/*`, `app/Support/CustomerFinancialBroadcaster.php`
- `app/Actions/Commissions/CreatePayoutBatch.php`, `RequestSalespersonPayout.php`, `ProcessCommissionClawback.php`, `WaiveCommissionClawback.php`, `CorrectCommissionClawback.php`, `GetAdminCommissionClawbacks.php`
- `app/Actions/Refunds/ApproveRefundRequest.php`, `app/Actions/Topups/ApproveTopupRequest.php`, `CreateTopupRequestAction.php`
- `app/Actions/Fulfillments/ClaimFulfillment.php`, `CreateFulfillmentsForOrder.php`, `DispatchFulfillmentAutomationRun.php`, `IngestFulfillmentAutomationResult.php`, `ScheduleWasimOrderReconcile.php`, `RetryFulfillmentAutomation.php`
- `app/Actions/Packages/TogglePackageFulfillment.php`, `UpsertPackage.php`
- `app/Actions/SupplierPrices/*`, `app/Services/SupplierPriceScanService.php`
- `app/Actions/Dashboard/GetAdminExceptionCounts.php`
- `app/Actions/AiAssistant/FetchOrderData.php`, `FetchWalletData.php`, `FetchFulfillmentData.php`
- `app/Actions/Activity/GetCustomerActivity.php`, `app/Support/Activity/*`, `app/Support/CustomerActivityPresenter.php`, `app/Support/CustomerActivityBroadcaster.php`
- `app/Livewire/CustomerNotificationCoordinator.php`, `app/Livewire/NotificationBellDropdown.php`
- `resources/js/customer-activity-invalidation.js`, `resources/js/customer-financial-invalidation.js`, `resources/js/echo.js`
- `app/Domain/Security/*`, `app/Http/Controllers/Auth/RegisteredUserController.php`
- `app/Support/CustomerDeliveredPayload.php`
- `app/Services/FulfillmentAutomationService.php`, `SystemEventService.php`, `OperationalIntelligenceService.php`
- `app/Services/SalespersonDashboardService.php`, `resources/views/components/dashboard/*`
- `app/Domain/Pricing/*`
- `app/Ai/Agents/OpsAssistant.php`, `app/Mcp/Servers/OpsAssistantServer.php`, `app/Livewire/Admin/AssistantChat.php`, `app/Livewire/Admin/AutomationMonitor.php`, `CommissionClawbacksIndex.php`, `CommissionClawbackShow.php`
- `app/Models/FulfillmentAutomationRun.php`, `SupplierPriceScan.php`, `CommissionClawback.php`, `WebsiteSetting.php`
- **Agent rules:** `.cursor/rules/laravel-boost.mdc`, `.cursor/rules/000-core.mdc`, `.cursor/rules/050-vault-sync.mdc`
- **Vault:** `Vault/Karman Index.md`, `Vault/Domains/*`, `Vault/Features/*`, `Vault/Workflow/Ask → Plan → Agent Pipeline.md`
- **Ops runbook:** `Docs/AUTOMATION_OPERATIONS_RUNBOOK.md`. Backlog scratchpad `Docs/doc.md` is not authoritative.

---

## 17. Working agreement for Claude

- Read the feature note in `Vault/Features/` when one exists, then the Action, policy, route, and a nearby Pest test before editing.
- Keep Livewire thin. Business rules belong in Actions. Alpine is presentation-only (cart lives in `localStorage` key `karman.cart.v1`).
- Prefer `wire:model` deferred / submit actions. Do not add `wire:model.live` on typing fields unless the task needs it.
- Form Requests for HTTP controllers. Livewire validates in the component or a dedicated validator, matching the surrounding page.
- Financial and fulfillment side effects stay inside the transaction or `DB::afterCommit`. Worker callbacks never become the financial source of truth.
- Tests: Pest feature tests next to the behavior (`tests/Feature`, `tests/Feature/Api` for mobile). Run the smallest related file with `php artisan test --compact`.
- After meaningful behavior changes, update the feature note (Shipped / Gotchas). Global wallet, auth, routing, or stack rule changes belong in §0 or §16 of this file.
- Do not rewrite this file’s history section into a changelog. §14 is a milestone index, not a task list.
