# Plan lineup implementation plan

> For agentic workers: REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkboxes.

**Goal:** ship the lineup in the spec on every surface. **Spec:** `docs/superpowers/specs/2026-12-14-plan-lineup-design.md`

## Global constraints
- Values exactly as the spec's table; taka in poisha in the DB (`price_bdt_*`), USD in cents (`plan_prices.amount_cents`).
- en and bn locale keys stay in step; Latin digits in Bangla; no `@` or `|` in messages.

## Review focus
- Running the migration twice, or on a DB with no plans, changes nothing extra.
- A plan admins already changed (prices with Paddle IDs) keeps its history: old prices deactivated, never deleted.
- Homepage before the price list loads shows the same taka as after.
- Request log older than 11 days survives for Business (TTL 31 days).

### Task 1: API catalog and migration
- [ ] Test `PlanLineupTest`: seeder gives the four plans with the table's values; the migration applied to the old lineup (Pro 500k/$20, Business 5M/$100) yields the new values, creates Plus, deactivates old prices; running it twice adds no rows. Watch it fail.
- [ ] Update `CatalogSeeder`; add migration `2026_12_14_120000_set_plan_lineup.php` (direct DB writes, no Paddle calls). Run API suite; fix tests that pinned old values.
### Task 2: Gateway TTL 31 days
- [ ] Change the reqlog test's TTL expectation to 31 days, watch it fail, set `keyTTL`.
### Task 3: Homepage
- [ ] Unit tests: `PLANS` mirrors the seeder (existing plans-price test, extended to taka); `bdtPer1k` gives 3.33/2.00/1.00; `recommendPlan` gives plus for 500k and contact above 5M; compare row shows Plus at ৳1,999.
- [ ] `plans.ts` (Plus, taka and dollar fields, Enterprise constant), `Plans.vue` (taka headline, dollars small, ৳/1k row, Most popular badge, Enterprise card with support links), `compare.ts`, i18n en+bn.
### Task 4: App and guide copy
- [ ] Unit test on the Requests panel upgrade sentence built from `PLANS`; guide test step mentions Plus. Update `AppRequestsPanel.vue`, locales.
### Task 5: Verify
- [ ] API, gateway, vitest, Playwright desktop; browser check of homepage (en, bn) and plan picker.
