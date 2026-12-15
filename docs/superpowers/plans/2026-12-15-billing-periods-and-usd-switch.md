# Billing periods and USD switch Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Taka plans for 1, 3, 6 and 12 months priced from the monthly price with admin-set discounts, and a switch that hides USD.

**Architecture:** One API helper (`App\Support\BillingPeriods`) owns period lengths, which are on, their discounts and the taka maths; everything else asks it. The public `/api/v1/platform` response carries `billing.usd` and `billing.periods`, which the pricing table and plan picker use.

**Tech Stack:** Laravel 12 (PHPUnit), Nuxt 4 (Vitest, Playwright).

**Spec:** docs/superpowers/specs/2026-12-15-billing-periods-and-usd-switch-design.md

## Global Constraints
- Interval codes: `month` (1), `quarter` (3), `half` (6), `year` (12).
- Settings keys: `billing.usd_enabled` (bool, default true), `billing.periods.{quarter,half,year}.enabled` (bool, default true), `billing.periods.{quarter,half,year}.discount` (int 0–90, defaults 5, 10, 17).
- Taka price of a period = round(monthly_taka × months × (100 − discount) / 100) whole taka, stored/charged in poisha.
- USD gateways (Paddle, Stripe) accept only `month` and `year`.
- Never commit api/public/css, fonts or js; plugin work in the tree is not ours.

## Review Focus
- A period switched off after customers bought it: renewal must still price and issue the invoice.
- Discount 0%: price is exactly monthly × months; badge hidden.
- USD off but a container already has a Paddle/Stripe subscription: its billing view still works (only new checkouts are refused).
- Sign-up link with `interval=quarter&currency=USD` while USD off: intent kept as taka, not dropped.
- Pricing table rendered on the server before the platform facts load: no USD switch flash, monthly prices correct.

---

### Task 1: BillingPeriods helper and settings
**Files:** Create `api/app/Support/BillingPeriods.php`; Modify `api/app/Support/SettingsRegistry.php`; Test `api/tests/Feature/BillingPeriodsTest.php`.

**Produces:** `BillingPeriods::MONTHS` (array code ⇒ months), `ALL` (codes), `USD = ['month','year']`, `enabled(): list<string>`, `discount(string): int`, `months(string): int`, `takaPoisha(int $monthPoisha, string $interval): int`, `usdEnabled(): bool`, `forPublic(): list<array{interval,months,discount}>`, `label(string): string` ("monthly", "every 3 months", "every 6 months", "yearly").

- [ ] Tests: pricing of 99900 poisha → quarter 284700, half 539500, year 995000; discount 0 → exact multiple; enabled() drops a switched-off period and always keeps month; forPublic lists months and discounts; usdEnabled default true.
- [ ] Run, watch fail; implement; run, pass; commit.

### Task 2: Prices, catalog and platform facts
**Files:** `api/app/Models/Plan.php` (`bdtPrice` uses `BillingPeriods::takaPoisha` from `price_bdt_month`; null for unknown interval), `api/app/Support/BdtPrice.php` (`all(Plan)` over enabled periods; `both` removed), `api/app/Http/Resources/PlanResource.php`, `api/app/Http/Controllers/Api/PlatformController.php` (`billing: {usd, periods}`), `api/app/Http/Controllers/Api/BillingController.php` state (`bdt`, `bdt_estimate` over enabled periods; USD gateways dropped when USD off). Tests in `tests/Feature/BillingPeriodsTest.php` plus existing catalog/billing tests updated.

- [ ] Tests: `/api/v1/plans` Pro `bdt` = {month 999, quarter 2847, half 5395, year 9950}; switched-off half absent; `/api/v1/platform` billing block; container billing `gateways` has no paddle when USD off.
- [ ] Fail → implement → pass → commit.

### Task 3: Checkout, plan change, sign-up, renewal
**Files:** `BillingController` (checkout interval rule: taka → `enabled()`, USD → `USD`; USD gateway refused when off; `validated()` takes the allowed list: Paddle/USD subscriptions `USD`, taka subscriptions `enabled()`), `api/app/Actions/Fortify/CreateNewUser.php` (interval in `enabled()`; USD while off becomes BDT; USD with quarter/half dropped to month), `api/app/Services/Payments/LocalBilling.php` (period_end = start + months), `api/app/Notifications/InvoiceIssued.php` (label), admin `InvoiceAdminController`/`SubscriptionAdminController` rules → `ALL`.

- [ ] Tests: EPS checkout with `quarter` creates an invoice for 284700 poisha ending start+3 months; Stripe with `quarter` → 422; Paddle/Stripe when USD off → 422; taka renewal of a `half` subscription while half is off issues the next invoice for 6 months; sign-up intent `quarter`/BDT stored, `USD` while off stored as BDT.
- [ ] Fail → implement → pass → full API suite → commit.

### Task 4: Admin pages
**Files:** `web/app/pages/admin/settings.vue` (Billing: Offer USD switch; three period rows with on/off and discount %; one Save), `web/app/pages/admin/plans/[id].vue` (drop the Annual taka box; a line saying longer periods come from Settings → Billing discounts).
- [ ] Manual check in the local browser; `npx vitest run` green; commit.

### Task 5: Pricing table and plan picker
**Files:** `web/app/data/landing/plans.ts` (`BillingPeriod` 4 codes, `PERIOD_MONTHS`, `DEFAULT_PERIODS` mirroring the API defaults, `takaFor(monthly, period, periods)`, `shownPrice` taking periods; `yearlySavingPercent` removed; `bdtYear` removed from PLANS), `web/app/components/landing/Plans.vue` (period buttons from platform periods with "-X%"; currency switch only when `billing.usd`), `web/app/composables/usePlatform.ts` (types), `web/app/utils/plan-price.ts` (period wording), `web/app/utils/plan-intent.ts` (interval type), `web/app/components/app/AppPlanPanel.vue` (period switch: taka → platform periods, USD → month/year), `web/app/utils/types.ts`, `web/i18n/locales/{en,bn}.json` (3 months, 6 months, billed every N months).
- [ ] Unit tests (`tests/unit/plans-price.test.ts` and a new `billing-periods.test.ts`): taka maths equals the API's; shownPrice for quarter gives ৳949 per month and "৳2,847" billed; USD offers only month/year.
- [ ] Fail → implement → pass; e2e pricing tests updated; local browser check; commit.

### Task 6: Finish
- [ ] Full API suite, web unit suite, pint on changed files, fresh review of the branch.
- [ ] Deploy on the owner's OK: back up DB, deploy, set `billing.usd_enabled` off in production, check pricing page and picker.
