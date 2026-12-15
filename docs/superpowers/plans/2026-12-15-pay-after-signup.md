# Pay After Sign-up Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A plan picked on the pricing table survives sign-up and leads into checkout right after the first container is created; upgrade is offered from the container list and the Billing page.

**Architecture:** The API stores the choice on the user (`intended_plan` JSON) at registration and exposes it on `/me` until a container in the user's workspaces is on a paid plan. The web app carries the choice in query strings (pricing → register; container → `?upgrade=`), and the existing plan picker in `AppPlanPanel` opens pre-set from that query. No change to checkout, gateways or webhooks.

**Tech Stack:** Laravel 12 + Fortify (api/), Nuxt 4 + Vitest + Playwright (web/).

**Spec:** `docs/superpowers/specs/2026-12-15-pay-after-signup-design.md`

## Global Constraints

- Plan codes: `free`, `pro`, `plus`, `business`; intervals `month`, `year`; currencies `BDT`, `USD`.
- A bad or unknown `plan`/`interval`/`currency` at registration is ignored silently; sign-up never fails because of it.
- `free`, non-public or retired plans are never stored as an intended plan.
- If the customer leaves checkout, the container stays on Free; the reminder offers "Pay now" and "Stay on Free". Never block the dashboard.
- Upgrade links/buttons only for people who can manage billing (`auth.canManageBilling`).
- Don't touch the in-progress WordPress plugin files; stage files by path.

## Review Focus

- Verification link opened on another device: the choice must come from `/me`, not the browser. (Task 1 test: `/me` returns it for a fresh session.)
- Customer already on a paid plan elsewhere in the workspace: no reminder. (Task 1 test.)
- Currency with no enabled gateway (e.g. USD picked, only EPS on): picker opens with the first enabled method, never an empty selection. (Task 3 unit test.)
- The API key reveal on container creation must still be shown before moving on to payment. (Task 3: button text only changes, gating on `keySaved` stays.)
- Free-plan buttons still link to plain `/register`. (Task 2 unit test.)

---

### Task 1: API stores and exposes the intended plan

**Files:**
- Create: `api/database/migrations/2026_12_15_100000_add_intended_plan_to_users.php` (nullable `json` column `intended_plan` after `welcomed_at`)
- Modify: `api/app/Models/User.php` (cast `intended_plan` => `array`; method `pendingPlanIntent(): ?array`)
- Modify: `api/app/Actions/Fortify/CreateNewUser.php` (read optional `plan`, `interval`, `currency`)
- Modify: `api/app/Http/Resources/UserResource.php` (`'intended_plan' => $this->pendingPlanIntent()`)
- Modify: `api/app/Http/Controllers/Api/MeController.php` (method `forgetIntendedPlan`), `api/routes/api.php` (`DELETE me/intended-plan`)
- Test: `api/tests/Feature/IntendedPlanTest.php`

**Interfaces:**
- Produces: `/me` → `user.intended_plan: {plan: string, interval: 'month'|'year', currency: 'BDT'|'USD'} | null`; `DELETE /api/v1/me/intended-plan` → 204.

- [ ] Tests (write first, run, see them fail):
  - `test_registering_with_a_paid_plan_remembers_it` — register with `plan=pro, interval=year, currency=BDT` → `/me` `user.intended_plan` equals `['plan'=>'pro','interval'=>'year','currency'=>'BDT']`.
  - `test_free_unknown_or_malformed_choices_are_ignored` — `plan=free`, `plan=nope`, `plan=pro&interval=week`, `plan=pro&currency=EUR` each register (201) with `intended_plan` null.
  - `test_missing_interval_or_currency_default_to_month_and_bdt` — `plan=plus` only → `{plus, month, BDT}`.
  - `test_reminder_ends_once_a_container_is_on_a_paid_plan` — user with intent, container in their workspace moved to `pro` → `/me` `intended_plan` null.
  - `test_stay_on_free_clears_it` — `DELETE /api/v1/me/intended-plan` → 204, column null.
- [ ] Implement; `pendingPlanIntent()` returns null when no intent or when any container in `$this->workspaces()` has a plan whose code isn't `free`.
- [ ] Run: `php artisan test --filter=IntendedPlanTest` → PASS; then `php artisan test` → all pass; `vendor/bin/pint --test`.
- [ ] Commit: `feat: remember the plan a customer picked when they sign up`

### Task 2: Pricing table and registration carry the choice

**Files:**
- Create: `web/app/utils/plan-intent.ts`
- Modify: `web/app/components/landing/Plans.vue` (paid buttons `:to="signupLink(p.code, period, currency)"`)
- Modify: `web/app/pages/register.vue`, `web/app/stores/auth.ts` (register body accepts optional `plan`, `interval`, `currency`), `web/app/utils/types.ts` (`User.intended_plan`, `PlanIntent`)
- Test: `web/tests/unit/plan-intent.test.ts`

**Interfaces:**
- Produces: `type PlanIntent = { plan: string, interval: 'month'|'year', currency: 'BDT'|'USD' }`; `signupLink(code: string, interval, currency): string`; `intentFromQuery(q: Record<string, unknown>): PlanIntent | null`; `afterSignupPath(opts: { redirect?: string, site?: string, intent: PlanIntent | null }): string`.

- [ ] Unit tests first: `signupLink('free', …)` → `/register`; `signupLink('pro','year','USD')` → `/register?plan=pro&interval=year&currency=USD`; `intentFromQuery` rejects `free`, bad interval/currency, non-strings; `afterSignupPath` order: `redirect` wins, then intent → `/app/containers/new`, then site → `/app/containers/new?site=…`, else `/app`.
- [ ] Implement; register sends the intent from the query and navigates with `afterSignupPath`. The verify-email "done" button goes to `/app/containers/new` when `auth.user.intended_plan` is set (label "Continue").
- [ ] Run: `npx vitest run tests/unit/plan-intent.test.ts` → PASS.
- [ ] Commit: `feat: the pricing table's plan choice carries through sign-up`

### Task 3: From the new container straight into checkout

**Files:**
- Modify: `web/app/pages/app/containers/new.vue` (note "You chose Pro · ৳999/month. You'll pay right after this step." when intent is set; after create, the existing "Go to container →" button becomes "Continue to payment →" linking to `/app/containers/<id>?upgrade=<plan>&interval=…&currency=…`)
- Modify: `web/app/components/app/AppPlanPanel.vue` (on mount, read `?upgrade=`; `1` just opens the picker; a plan code opens it with interval and method set and the plan highlighted; remove the query)
- Modify: `web/app/utils/plan-intent.ts` (`upgradeQuery(intent | null): Record<string,string>`, `methodForCurrency(gateways: {key: string, currency: string}[], currency): string | null`)
- Test: `web/tests/unit/plan-intent.test.ts`

- [ ] Unit tests first: `methodForCurrency` picks the first gateway of that currency, else the first gateway, else null; `upgradeQuery(null)` → `{ upgrade: '1' }`.
- [ ] Implement; the price in the note comes from `GET /api/v1/plans` (BDT from `bdt[interval]`, USD from `prices[interval].amount_cents`), hidden if unknown.
- [ ] Run unit tests → PASS.
- [ ] Commit: `feat: open checkout for the chosen plan right after the first container`

### Task 4: Reminder banner and upgrade entry points

**Files:**
- Create: `web/app/components/app/AppPlanReminder.vue` ("Finish paying for <Plan>" with "Pay now" → first container `?upgrade=` intent query, or "Create your container" when there are none; "Stay on Free" → `DELETE /api/v1/me/intended-plan` then `auth.fetchMe()`)
- Modify: `web/app/pages/app/index.vue` (show the reminder when `auth.user?.intended_plan && auth.canManageBilling`; "Upgrade" link beside the plan of each Free container → `?upgrade=1`)
- Modify: `web/app/pages/app/billing.vue` ("Plans" section: each container, its plan, "Upgrade" (Free) / "Change plan" (paid) → container `?upgrade=1`)

- [ ] Run: `npm run typecheck` (or `npx nuxi typecheck`) clean, `npx vitest run` all pass, `npm run test:e2e` all pass (update any pricing assertion that expects a bare `/register` on paid buttons).
- [ ] Check in the browser against the local API: register from "Choose Pro", verify, create container, picker opens with Pro + EPS; leave → banner on the list; Stay on Free clears it.
- [ ] Commit: `feat: upgrade from the container list and Billing page, and a reminder to finish paying`

## Final

- [ ] `php artisan test`, `vendor/bin/pint --test`, `npx vitest run`, `npm run test:e2e` all green; fresh-reviewer pass over the branch.
