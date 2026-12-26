# Dashboard Charts and Site Refresh Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give the customer dashboard quota, requests, events and purchases charts, and bring the menubar, docs layout, homepage and dashboard screenshots up to the standard of the local leader, in Trackr's own theme.

**Architecture:** The Go gateway counts GA4 event names per container per hour in memory and flushes them to Redis beside the existing request counter. The Laravel API rolls those hashes into `usage_events_hourly` in the existing `usage:rollup` job and serves one workspace usage endpoint. The Nuxt dashboard draws hand-made SVG charts from that endpoint. The marketing site changes are Vue components and locale messages only.

**Tech Stack:** Go (gateway), Laravel 13 / PHP 8.5 / PHPUnit (api), Nuxt 4 / Vue 3 / Tailwind 4 / Vitest / Playwright (web).

**Spec:** `docs/superpowers/specs/2026-12-26-dashboard-charts-and-site-refresh-design.md`

## Global Constraints

- No new dependencies in `gateway/go.mod`, `api/composer.json` or `web/package.json`.
- Theme tokens only: `ink`, `surface`, `surface-2`, `line`, `line-2`, `signal`, `server`, `muted`, `faint`, `fg`, `bad`, `warn`; classes `card`, `btn-primary`, `mono`, `th-label`, `page-title`; component `UiStatCard`.
- Gateway privacy rule: of a request's query, only the GA4 event name (`en`) is kept. No IP, user agent, value or currency.
- Counting an event must never block or fail a proxied request.
- Site copy changes go in both `web/i18n/locales/en.json` and `bn.json`; the dashboard (`web/app/pages/app`, `components/app`) is English only, strings inline.
- Nothing is copied from pixelfly.io: no text, images, class names or layout measurements.
- No published claim the product does not do. Events and purchases copy says: counted from GA4-format hits, from the day counting began, purchases are a count.
- API code follows `api/CLAUDE.md`: PHPUnit via `php artisan test --compact <file>`, `vendor/bin/pint --dirty --format agent` after PHP edits, migrations and classes made with `php artisan make:*`.
- Do not commit; the user commits. Leave changes in the working tree.

## Review Focus

1. A visitor sends thousands of distinct made-up event names: the gateway keeps at most 50 names per container per hour and counts the rest as `(other)`; memory and Redis stay bounded. (Task 1)
2. Redis is down at flush time: event counts are kept and retried, and proxying is unaffected. (Task 1)
3. A member asks for usage with another workspace's container id: 404, no data. (Task 3)
4. A workspace with containers but no events yet: the endpoint returns zero-filled series and `events_since: null`; the dashboard shows the empty states, not broken charts. (Tasks 3, 4)
5. A long event name or one containing `|`: stored whole up to 64 bytes and split from the container id correctly. (Tasks 1, 2)

---

### Task 1: Gateway event counter

**Files:**
- Create: `gateway/internal/events/counter.go`, `gateway/internal/events/counter_test.go`
- Modify: `gateway/internal/proxy/handler.go` (add an `EventCounter` dependency, call it where `h.counter.Add` is called), its test file, `gateway/cmd/gateway/main.go` (construct and flush on the usage flush ticker and at shutdown)

**Interfaces:**
- Produces: Redis hashes `gw:events:<YYYYMMDDHH UTC>`, field `<public id>|<event>`, value count, TTL 7 days. Package API mirrors `gateway/internal/usage`: `events.New(rdb *redis.Client, now func() time.Time) *Counter`, `(*Counter).Add(publicID, event string)`, `(*Counter).Flush(ctx context.Context) error`.
- Constants: `MaxNames = 50` (distinct names per container per hour, in memory), `Other = "(other)"`. Names are capped with `reqlog`'s existing cap (64 bytes); an empty name is not counted.

- [ ] **Step 1: Write failing tests** in `counter_test.go` (same style and Redis test setup as `usage/counter_test.go`): `TestAddCountsPerContainerEventAndHour`; `TestEmptyEventIsNotCounted`; `TestNamesBeyondMaxCountAsOther` (51st distinct name for one container in one hour lands in `(other)`, a second container is unaffected); `TestEventNameWithPipeKeepsContainerID` (field is `<id>|a|b`); `TestFlushKeepsCountsWhenRedisFails` (closed client: `Flush` errors, a later `Flush` with a working client writes the full counts).
- [ ] **Step 2: Run** `cd gateway && go test ./internal/events/` — expect compile failure.
- [ ] **Step 3: Implement `counter.go`.**
- [ ] **Step 4: Wire into the handler:** interface `EventCounter { Add(publicID, event string) }`; call `h.events.Add(route.Container, ga4Event(r))` next to `h.counter.Add`; nil-safe as the recorder is. Add a handler test asserting a `/g/collect?en=purchase` hit records `("<id>", "purchase")` and a hit without `en` records nothing.
- [ ] **Step 5: Wire into `main.go`** beside `meter`: same ticker, same shutdown flush, error logged not fatal.
- [ ] **Step 6: Run** `cd gateway && go test ./... && go vet ./...` — expect PASS.

### Task 2: API rollup of event counts

**Files:**
- Create: migration `create_usage_events_hourly_table`, `api/app/Services/Usage/EventRollup.php`, `api/tests/Feature/EventRollupTest.php`
- Modify: `api/app/Console/Commands/RollupUsage.php` (run `EventRollup` after `UsageRollup`), `api/routes/console.php` only if a separate prune schedule is needed

**Interfaces:**
- Consumes: Task 1's Redis hashes, read through the existing `App\Services\Usage\UsageSource::hour(string $key): array`.
- Produces: table `usage_events_hourly` — `container_id` uuid, `hour` datetime, `event` string(64), `count` unsignedBigInteger default 0, primary key (`container_id`, `hour`, `event`), index on `hour`. `EventRollup::run(CarbonInterface $now): void` copies the last 3 hours (set, not add, like `UsageRollup`), splitting each field on the **first** `|`, skipping unknown containers, and deletes rows older than 100 days.

- [ ] **Step 1: Write failing tests** (follow `UsageLimitsTest` for how the usage source is faked): `test_it_copies_event_counts_for_known_containers`; `test_running_twice_does_not_double_count`; `test_an_event_name_containing_a_pipe_is_kept_whole`; `test_counts_for_unknown_containers_are_skipped`; `test_rows_older_than_100_days_are_pruned`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/EventRollupTest.php` — expect FAIL.
- [ ] **Step 3: Create the migration and `EventRollup`; call it from `RollupUsage`.**
- [ ] **Step 4: Run** the test file and `tests/Feature/UsageLimitsTest.php` — expect PASS. Run pint.

### Task 3: Workspace usage endpoint

**Files:**
- Create: `api/app/Http/Controllers/Api/UsageController.php`, `api/tests/Feature/WorkspaceUsageTest.php`
- Modify: `api/routes/api.php` (inside the `auth:sanctum` group, beside the other `workspaces/{workspace}/…` routes)

**Interfaces:**
- Consumes: `usage_hourly`, `usage_events_hourly`.
- Produces: `GET /api/v1/workspaces/{workspace}/usage?days=7|30|90&container=<container id>` (default `days=30`; other values 422). Authorisation as `WorkspaceController::auditLogs` does for members; any role may read. `container` must belong to the workspace, else 404. Days are UTC. Response:

```json
{"data": {
  "days": 30, "from": "2026-11-27", "to": "2026-12-26",
  "requests": [{"date": "2026-11-27", "count": 0}],
  "requests_total": 0,
  "events": [{"name": "page_view", "count": 0}],
  "events_total": 0,
  "purchases": [{"date": "2026-11-27", "count": 0}],
  "purchases_total": 0,
  "events_since": null
}}
```

`requests` and `purchases` have exactly `days` entries, oldest first, zero-filled. `events` is the 8 most frequent names in the range, most frequent first, then one `(other)` entry summing the rest when there are more. `purchases` counts the event named exactly `purchase`. `events_since` is the earliest `hour` in `usage_events_hourly` for the workspace's containers (ISO 8601) or null.

- [ ] **Step 1: Write failing tests:** `test_a_member_gets_zero_filled_series_for_a_workspace_with_no_traffic` (30 entries, totals 0, `events_since` null); `test_requests_events_and_purchases_are_summed_per_day_across_containers`; `test_the_container_filter_narrows_every_series`; `test_more_than_eight_event_names_fold_into_other`; `test_days_must_be_7_30_or_90`; `test_another_workspaces_container_is_not_found`; `test_a_non_member_is_forbidden`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/WorkspaceUsageTest.php` — expect FAIL.
- [ ] **Step 3: Implement the controller and route.**
- [ ] **Step 4: Run** the file — expect PASS. Run pint.

### Task 4: Dashboard charts

**Files:**
- Create: `web/app/utils/usage-charts.ts`, `web/tests/unit/usage-charts.test.ts`, `web/app/components/ui/UiBarChart.vue`, `web/app/components/app/AppQuotaCard.vue`, `web/app/components/app/AppUsageCharts.vue`
- Modify: `web/app/pages/app/index.vue` (render `AppQuotaCard` and `AppUsageCharts` between the stat cards and the container table, only when the workspace has containers), `web/app/utils/types.ts` (add `WorkspaceUsage`)

**Interfaces:**
- Consumes: Task 3's response as `WorkspaceUsage`; the existing account pool from `accountUsage()` in `web/app/utils/usage.ts`.
- Produces, in `usage-charts.ts`: `projectMonthEnd(requests: number, windowStart: Date, windowEnd: Date, now: Date): number | null` (null before one full day has passed); `barGeometry(values: number[], width: number, height: number, gap?: number): { x: number, y: number, w: number, h: number }[]` (a zero value gets `h: 0`; all zeros gives all `h: 0`, never NaN); `niceMax(max: number): number` (1, 2 or 5 × a power of ten at or above max; 0 → 1); `shortDay(iso: string): string` ("27 Nov").
- `UiBarChart` props: `points: { label: string, value: number }[]`, `tone?: 'signal' | 'server' | 'amber'`, `height?: number`, `ariaLabel: string`; hover or focus on a bar shows its label and value; renders an accessible `<svg role="img">` with a visually hidden data table.

- [ ] **Step 1: Write failing unit tests** for the four helpers, including `projectMonthEnd(1000, d0, d0 + 30 days, d0 + 10 days) === 3000`, the all-zero and single-value geometry cases, and `niceMax(0) === 1`, `niceMax(37) === 50`, `niceMax(1000) === 1000`.
- [ ] **Step 2: Run** `cd web && npx vitest run tests/unit/usage-charts.test.ts` — expect FAIL.
- [ ] **Step 3: Implement helpers, then the three components.** `AppUsageCharts` owns the range (7/30/90, default 30) and container filter, fetches with the project's `api()` helper, and shows three cards: Requests (bars per day), Top events (horizontal bars), Purchases (bars per day with the total). Empty states: no events yet → "Events are counted from GA4-format hits. Counting starts with your next event."; otherwise a line "Counted since {date}". `AppQuotaCard` shows used of limit, percent, reset date and the projection, coloured by the pool's limit state.
- [ ] **Step 4: Run** `npx vitest run` — expect all PASS.
- [ ] **Step 5: Check in the browser** at `/app` on the local stack with a seeded workspace: charts render, range and filter change them, no console errors, layout holds at 375px and 1440px.

### Task 5: Menubar

**Files:**
- Create: `web/app/data/landing/nav.ts`, `web/app/components/landing/NavMenu.vue`
- Modify: `web/app/components/landing/SiteHeader.vue`, `web/i18n/locales/en.json`, `bn.json`, `web/tests/e2e/chrome.spec.ts`, `web/tests/unit/site.test.ts` if it asserts header links

**Interfaces:**
- Produces: `NAV: { id: 'product' | 'compare' | 'resources', items: { id: string, to: { section: string } | { path: string } | { href: string }, icon: string }[] }[]`. Items — product: `journey`, `tour`, `dns`, `wordpress` (home sections); compare: `/pricing#vs-stape` and `/pricing#matrix` (add those ids on the pricing page if absent), home `compare` section; resources: `/docs`, `/downloads/trackr-bd.zip`, home `faq` section. Then a plain Pricing link, the existing language switch, Sign in, Start free.
- Messages under `header.menu.<group>.title` and `header.menu.<group>.items.<id>.{label,hint}` in both locales.

- [ ] **Step 1: Update `chrome.spec.ts`** for the new structure: three menu buttons with `aria-expanded`, a menu opens on click and on focus+Enter, closes on Escape and on outside click, every item href resolves (no 404), mobile shows a menu button that opens a dialog containing all items.
- [ ] **Step 2: Implement.** Keep the existing frosted-on-scroll header; drop the scroll-spy pill. Section links keep the `sectionHref` behaviour (hash on home, home URL + hash elsewhere).
- [ ] **Step 3: Run** `npx vitest run` and `npx playwright test tests/e2e/chrome.spec.ts tests/e2e/i18n.spec.ts` — expect PASS.

### Task 6: Documentation layout

**Files:**
- Modify: `web/app/data/docs/steps.ts` (add `group: 'start' | 'connect' | 'live'` and `updated: 'YYYY-MM-DD'` per step), `web/app/components/docs/DocsLayout.vue`, `web/app/components/docs/DocsBody.vue`, `web/app/pages/docs/index.vue`, `web/app/pages/docs/[slug].vue`, both locale files, `web/tests/unit/docs.test.ts`
- Create: `web/app/utils/docs-nav.ts`, `web/app/components/docs/DocsToc.vue`

**Interfaces:**
- Produces, in `docs-nav.ts`: `groupSteps(steps): { group: string, steps: Step[] }[]` (order start, connect, live; step order preserved); `filterSteps(steps, titles: Record<string,string>, query: string): Step[]` (case-insensitive match on title and summary; empty query returns all); `headingsOf(markdown: string): { id: string, text: string, level: 2 | 3 }[]` with ids matching the ones `DocsBody` renders.
- Messages: `docs.groups.{start,connect,live}`, `docs.search`, `docs.noResults`, `docs.onThisPage`, `docs.updated`, `docs.copy`, `docs.copied`.

- [ ] **Step 1: Write failing unit tests** for `groupSteps`, `filterSteps` (match, no match, Bangla title) and `headingsOf` (ids stable, level 2 and 3 only, none inside code fences).
- [ ] **Step 2: Implement:** grouped sidebar with a search input; right "On this page" rail from `headingsOf` on `xl`; breadcrumb, title and "Last updated {date}" header; copy buttons on code blocks; blockquotes styled as callouts; docs home as a grid of step cards (number, time, title, summary). Previous/next links stay.
- [ ] **Step 3: Run** `npx vitest run` and `npx playwright test tests/e2e/content.spec.ts tests/e2e/seo.spec.ts` — expect PASS; fix specs that assert the old docs markup.

### Task 7: Homepage refresh

**Files:**
- Modify: `web/app/pages/index.vue` (section order), `web/app/components/landing/Hero.vue`, `Problem.vue`, `WordPress.vue`, both locale files, affected e2e specs (`hero.spec.ts`, `content.spec.ts`, `visuals.spec.ts`)

- [ ] **Step 1:** Hero: beside or below the headline, show the dashboard overview (`/screens/dashboard.png`, from Task 8; until then the existing `containers.png`) in `LandingBrowserFrame`, keeping the current headline, lede and calls to action.
- [ ] **Step 2:** Problem section: three cards, each a problem and the fix in one line (ad blockers → your own subdomain; short-lived cookies → first-party; cash-on-delivery orders that never complete → Purchase sent on confirmation, WooCommerce plugin). Copy states only shipped behaviour.
- [ ] **Step 3:** Move the WordPress/WooCommerce section directly after "How it works".
- [ ] **Step 4: Run** `npx vitest run` and the three e2e specs — expect PASS.

### Task 8: Screenshots and tour

**Files:**
- Modify: `api/database/seeders/MarketingDemoSeeder.php` (add 30 days of `usage_hourly` and `usage_events_hourly` rows for the demo containers; deterministic numbers), its test, `web/public/screens/*.png`, `web/app/components/landing/Tour.vue` (add an `overview` tab first, using `dashboard.png`), `HowItWorks.vue` if its image dimensions change, both locale files (`tour.tabs.overview`, `tour.shots.overview.{alt,caption}`)

- [ ] **Step 1:** Extend the seeder and its test; run `php artisan test --compact tests/Feature/MarketingDemoSeederTest.php`.
- [ ] **Step 2:** Seed the local database's demo workspace, sign in as the demo user on the local stack, and capture at 1440×900: `dashboard.png` (`/app`), `containers.png`, `container.png`, `domains.png`, `team.png`, `activity.png`.
- [ ] **Step 3:** Replace the images, update alt text and captions to match what they show, run `npx playwright test tests/e2e/tour.spec.ts tests/e2e/visuals.spec.ts`.

### Task 9: Whole-change check

- [ ] `cd gateway && go test ./...`; `cd api && php artisan test --compact`; `cd web && npx vitest run && npx playwright test`.
- [ ] Open `/`, `/bn`, `/pricing`, `/docs`, `/docs/<first step>`, `/app` at 375px and 1440px; no console errors; no missing-message keys on screen.
