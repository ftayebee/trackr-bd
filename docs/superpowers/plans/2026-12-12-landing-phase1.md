# Landing page phase 1 (content and structure): implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rebuild `/` into the complete, prerendered marketing page from the design, with every section in HTML/SVG, real dashboard screenshots, limits-only pricing and full SEO. The page must be shippable without any new WebGL work.

**Architecture:**
- Each section is one component in `web/app/components/landing/`.
- Section content that could change (facts, comparisons, FAQ, plans, limit policy) lives in typed data modules in `web/app/data/landing/`, so a copy change never touches a template.
- Pure logic (domain normalisation, request estimation, tab keyboard handling) lives in `web/app/utils/landing/` and is unit-tested with Vitest. Page behaviour is tested with Playwright against a production build.

**Tech Stack:**
- Already in place: Nuxt 4.7, Vue 3.5, Tailwind 4 (`@theme` tokens), three r187 (existing hero only).
- New dev dependencies: Vitest, Playwright with `@axe-core/playwright`, `@lhci/cli`.
- New runtime dependencies: `@nuxt/image`, `@nuxtjs/seo`, `simple-icons`.

**Spec:** [`docs/superpowers/specs/2026-12-12-landing-page-design.md`](../specs/2026-12-12-landing-page-design.md). Competitor facts: [`docs/research/03-competitor-landing-pages.md`](../../research/03-competitor-landing-pages.md). Stape facts: [`docs/research/01-stape-public-research.md`](../../research/01-stape-public-research.md).

**Phase 1 scope** (spec §11, step 1):
- **Included:** sections 1–13, 15–17 and 19 of spec §6 as static or lightly interactive HTML. Prerendering, SEO, OG image, screenshots.
- **Deferred:**
  - WebGL changes (the hero toggle, the shared stage, the scroll story): phases 2–3.
  - The free tools (§6.14) and `/compare/*` pages: phase 4.
  - Bangla: phase 5. ৳ prices and bKash/Nagad badges are **on hold**: the billing design (Paddle) charges in USD only. See spec decision 5.
  - The announcement bar (§6.0): it needs prices.
  - The trade licence and company details: open decision 4.
  - The 3-step simulator autoplay (§6.6) and the type-in animation on the DNS strip: phase 3.
  - The status dot in the header: no status page exists yet.
  - Section art rendered from the WebGL scenes (§8): phases 2–3.
  - The "GPU idle when hidden" acceptance check (§12): phase 2, together with the shared stage.
  - The Bangla problem copy (§6.4): phase 5.

---

## Global Constraints

- **Where to work:** main has unrelated uncommitted changes (the Filament removal, staged deletions). Create a git worktree on a new branch `landing-phase1` from `HEAD` and run `npm ci` in `web/` there. Commit by path only.
- **Claims:** the page may only state the facts listed in spec §3 "Product facts the page may claim today".
  - Anything from spec §3 "Planned" is labelled exactly **"at launch"** (metering and limits) or **"coming soon"** (request logs).
  - No customer logos, testimonials, customer counts, certifications or partner badges.
  - No countdowns.
  - Every percentage or numeric claim about the market (ad blockers, ITP) carries a source link.
- **Limit policy** (open decision 3):
  - All limit wording comes from the one exported constant `LIMIT_POLICY` (Task 7). The values follow the owner's decisions in `docs/superpowers/specs/2026-12-12-admin-billing-design.md` ("Limit evaluation"): warnings at **80%** and **100%**; at **110%** Free is soft-blocked at once and paid plans get a **3-day** grace period first; nothing is deleted; there are no overage charges; `status: 'at launch'`. **Trackr has no auto-upgrade**, so the landing page never says "auto-upgrade off".
  - No template may hard-code these numbers. (Today `Differentiators.vue` says "100% → soft block"; this plan removes that.)
- **Visual tokens:** use only the colours, fonts, `.card`, `.btn-*` and `.mono` utilities in `web/app/assets/css/main.css`. Add no new colour tokens.
- **Motion:** every CSS animation is wrapped in `motion-safe:` or `@media (prefers-reduced-motion: no-preference)`. No new JS animation libraries in this phase.
- **Sections and anchors:** each section is a `<section id=… aria-labelledby=… class="scroll-mt-20 …">`. Ids, in page order:

  | Id | Component |
  |---|---|
  | `top` | Hero |
  | `proof` | ProofStrip |
  | `problem` | Problem |
  | `journey` | Journey |
  | `how` | HowItWorks |
  | `dns` | DnsShowcase |
  | `limits` | Limits |
  | `tour` | Tour |
  | `integrations` | Integrations |
  | `who` | Personas |
  | `compare` | Compare |
  | `migrate` | Migration |
  | `plans` | Plans |
  | `security` | Security |
  | `faq` | Faq |
  | `start` | FinalCta |

  `SectionHeading` `index` values are `01`… in this order, starting at `problem` (`problem` = 01 … `faq` = 13). Hero, ProofStrip and FinalCta have no index.
- **Copy rules:**
  - Sentence-case headings.
  - At most 2 sentences per card body.
  - Example values are always visibly labelled **"example data"**.
  - Example hosts use reserved domains only: `example.com`, `example.org`, `*.example`. Change the existing `data.shop.com` to `data.example.com`.
- **Data modules:** these live in `web/app/data/landing/`, which Nuxt does not auto-import. Import them explicitly as `~/data/landing/<file>`.
- **Accessibility:** WCAG 2.2 AA. Every interactive control works by keyboard, every image has meaningful `alt` (or `alt=""` if it is decorative), and there is one `h1` per page.

## Review Focus

1. **Junk in the hero domain field** (`https://www.Shop.com/path?x=1`, a leading or trailing space, an email address, `localhost`, Unicode such as `দোকান.বাংলা`). The visitor still lands on `/register` with a clean `site` value, or sees an inline error. The page must never crash and never pass the raw input through. *Tests: Task 1 unit tests.*
2. **Narrow phones (320 px).**
   - The 5-column comparison table and the DNS tab list scroll inside their own container.
   - The page itself never scrolls horizontally.
   - *Test: Task 14, `no horizontal overflow at 320px`.*
3. **Before hydration or with JS disabled.**
   - The first tab panel of every tab group is visible.
   - FAQ answers open (native `<details>`).
   - Nav anchors jump to their sections.
   - *Test: Task 3, `first panel visible with javaScriptEnabled:false`.*
4. **Sticky header covering section headings after an anchor jump.** The heading stays below the 64 px header. *Test: Task 4, `anchor jump keeps heading below header`.*
5. **Layout shift from screenshots and logos.** Every `<NuxtPicture>` and `<svg>` has fixed `width`/`height` or `aspect-ratio`. *Test: Task 14, Lighthouse CLS ≤ 0.05.*

---

### Task 1: Test harness and the hero domain hand-off

**Files:**
- Modify: `web/package.json` (devDependencies `vitest`; scripts `"test:unit": "vitest run"`)
- Create: `web/vitest.config.ts` (environment `node`, include `tests/unit/**/*.test.ts`, alias `~` → `./app`)
- Create: `web/app/utils/landing/site.ts`
- Create: `web/tests/unit/site.test.ts`
- Modify: `web/app/pages/register.vue`
- Modify: `web/app/pages/app/containers/new.vue`

**Interfaces:**
- Produces: `normalizeSite(input: string): { ok: true; site: string } | { ok: false; reason: 'empty' | 'email' | 'invalid' }`. On success, `site` is the bare lower-cased hostname: no scheme, no `www.`, no path, query, port or trailing dot. Unicode hostnames are converted to punycode with `new URL('http://' + host).hostname`.
- Produces: the query contract `/register?site=<site>`. After sign-up, `register.vue` navigates to `/app/containers/new?site=<site>` (only when `site` is present and no explicit `redirect` query was given). `new.vue` pre-fills `form.name` with `site` when the field is empty.

- [ ] **Step 1: Write the failing tests** in `web/tests/unit/site.test.ts`:

```ts
import { describe, expect, it } from 'vitest'
import { normalizeSite } from '~/utils/landing/site'

describe('normalizeSite', () => {
  it.each([
    ['shop.com', 'shop.com'],
    ['  Shop.COM  ', 'shop.com'],
    ['https://www.shop.com/path?x=1', 'shop.com'],
    ['http://shop.com:8080/', 'shop.com'],
    ['data.shop.co.uk.', 'data.shop.co.uk'],
    ['দোকান.বাংলা', 'xn--b5bq1b0a8b.xn--54b7fta0cc'],
  ])('%s → %s', (input, site) => expect(normalizeSite(input)).toEqual({ ok: true, site }))

  it.each([
    ['', 'empty'], ['   ', 'empty'],
    ['me@shop.com', 'email'],
    ['localhost', 'invalid'], ['shop', 'invalid'], ['http://', 'invalid'], ['sh op.com', 'invalid'], ['192.168.1.1', 'invalid'],
  ])('%s → %s', (input, reason) => expect(normalizeSite(input)).toEqual({ ok: false, reason }))
})
```

  Before committing the expected punycode for `দোকান.বাংলা`, confirm it once in Node with `new URL('http://দোকান.বাংলা').hostname` and paste that value in.

- [ ] **Step 2:** Run `cd web; npx vitest run tests/unit/site.test.ts`. Expected: FAIL (module not found).
- [ ] **Step 3: Implement `normalizeSite`.**
  - Trim the input.
  - An `@` anywhere means `email`.
  - If there is no scheme, prepend `http://` and parse with `URL`. A parse failure means `invalid`.
  - Strip a leading `www.` and a trailing `.`.
  - The result is `invalid` if:
    - there is no dot,
    - it is an IPv4 address,
    - or it contains characters other than `[a-z0-9.-]` after punycode conversion.
- [ ] **Step 4:** Run the test again. Expected: PASS.
- [ ] **Step 5: Wire up the hand-off.**
  - `register.vue` reads `route.query.site` through `normalizeSite`; an invalid value is ignored.
  - Its success navigation is `route.query.redirect || (site ? '/app/containers/new?site=' + site : '/app')`.
  - `new.vue` sets `form.name ||= normalizeSite(route.query.site).site` in `onMounted`, but only when the result is ok.
- [ ] **Step 6:** Commit:
  ```bash
  git add -- web/package.json web/package-lock.json web/vitest.config.ts web/app/utils/landing/site.ts web/tests/unit/site.test.ts web/app/pages/register.vue web/app/pages/app/containers/new.vue
  git commit -m "web: normalise the hero domain and carry it through sign-up"
  ```

### Task 2: E2E harness and prerendered `/`

**Files:**
- Modify: `web/package.json`:
  - devDependencies `@playwright/test`, `@axe-core/playwright`
  - script `"test:e2e": "playwright test"`
- Create: `web/playwright.config.ts`
- Create: `web/tests/e2e/smoke.spec.ts`
- Modify: `web/nuxt.config.ts`: add `routeRules['/'] = { prerender: true }`
- Modify: `web/.gitignore`: add `test-results/`, `playwright-report/`, `.lighthouseci/`

**Interfaces:**
- Produces: the Playwright config, with `webServer` set to `{ command: 'npm run build && node .output/server/index.mjs', port: 3100, env: { PORT: '3100', NITRO_PORT: '3100' }, reuseExistingServer: !process.env.CI, timeout: 300_000 }` and `use.baseURL = 'http://localhost:3100'`. Projects:

  | Project | Settings |
  |---|---|
  | `desktop` | Desktop Chrome |
  | `mobile` | 360×780, `isMobile: true` |
  | `no-webgl` | Desktop Chrome, `launchOptions.args: ['--disable-webgl', '--disable-3d-apis']` |
  | `reduced-motion` | Desktop Chrome, `contextOptions.reducedMotion: 'reduce'` |

  All later e2e specs run in all four projects unless a test calls `test.skip` for a project.
- Produces: the helper `web/tests/e2e/helpers.ts` with `collectConsoleErrors(page): string[]` (pushes every `console` message of type `error` and every `pageerror`).

- [ ] **Step 1: Write the failing smoke test.** `/` returns 200. It has exactly one `h1`, matching `/Your tags, on your domain/`. It has zero console errors. The prerendered HTML (from `request.get('/')`) already contains the hero `h1` text, which proves it was rendered on the server.
- [ ] **Step 2:** Run `npx playwright install chromium; npm run test:e2e -- tests/e2e/smoke.spec.ts`. Expected: it fails only if prerendering or SSR is broken. If it passes against today's page, keep it as the baseline and move on.
- [ ] **Step 3:** Add the `prerender` route rule. Then confirm that `npm run build` logs `/` as prerendered and that `.output/public/index.html` exists.
- [ ] **Step 4:** Run all four projects. Expected: PASS.
- [ ] **Step 5:** Commit by path: config, spec, helper, `nuxt.config.ts`, `.gitignore`, `package.json`, lockfile.

### Task 3: Accessible tabs component

**Files:**
- Create: `web/app/utils/landing/tabs.ts`
- Create: `web/tests/unit/tabs.test.ts`
- Create: `web/app/components/landing/Tabs.vue`
- Create: `web/tests/e2e/tabs.spec.ts`
- Create: `web/app/pages/__tabs-fixture.vue`, a test-only page.
  - Add `runtimeConfig.public.testFixtures: false` to `nuxt.config.ts`. The Playwright `webServer.env` sets `NUXT_PUBLIC_TEST_FIXTURES=1`.
  - The page's `<script setup>` begins with `if (!import.meta.dev && !useRuntimeConfig().public.testFixtures) throw createError({ statusCode: 404, fatal: true })`.
  - Task 13 keeps it out of the sitemap and robots.

**Interfaces:**
- Produces: `nextTabIndex(current: number, key: string, count: number): number | null`.
  - `ArrowRight` / `ArrowDown` move to the next tab, and `ArrowLeft` / `ArrowUp` to the previous one; both wrap around.
  - `Home` goes to 0 and `End` to `count - 1`.
  - Any other key returns `null`.
- Produces: `<LandingTabs :tabs="{ id: string; label: string }[]" label="…" v-model="activeId">`, with one named slot per tab id (`#<id>`).
  - Renders `role="tablist"` (horizontally scrollable, `overflow-x-auto`), `role="tab"` buttons with roving `tabindex`, `aria-selected`, `aria-controls`, and `role="tabpanel"` with `aria-labelledby`.
  - Inactive panels get the `hidden` attribute. Before hydration the first panel is the only one without `hidden`, so the server renders it as active.
  - `v-model` defaults to the first id.
  - It is used by Tasks 6, 8 and 9.

- [ ] **Step 1: Write the unit tests.**
  - `nextTabIndex(2, 'ArrowRight', 3) === 0`
  - `nextTabIndex(0, 'ArrowLeft', 3) === 2`
  - `nextTabIndex(1, 'Home', 3) === 0`
  - `nextTabIndex(1, 'End', 3) === 2`
  - `nextTabIndex(1, 'a', 3) === null`
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement `nextTabIndex` and `Tabs.vue`. Pressing a key moves the selection and the focus together (automatic activation).
- [ ] **Step 4:** Write the e2e test on the `/__tabs-fixture` page, which has 3 tabs:
  - Clicking tab 2 shows panel 2 and hides panel 1.
  - Focusing tab 1 and pressing ArrowRight focuses and selects tab 2.
  - `first panel visible with javaScriptEnabled:false`: in a new context with JS disabled, panel 1 is visible and panels 2 and 3 are not.
- [ ] **Step 5:** Run the unit and e2e tests. Expected: PASS.
- [ ] **Step 6:** Commit by path.

### Task 4: Header and hero

**Files:**
- Create: `web/app/components/landing/DomainForm.vue`
- Modify: `web/app/components/landing/SiteHeader.vue`
- Modify: `web/app/components/landing/Hero.vue`
- Create: `web/tests/e2e/hero.spec.ts`

**Interfaces:**
- Consumes: `normalizeSite` (Task 1).
- Produces: `<LandingDomainForm id-prefix="hero" />`, reused by FinalCta in Task 12.
  - A `<form>` with a labelled input: visually hidden label "Your website", placeholder `yourstore.com`, `inputmode="url"`, `autocomplete="url"`, `required`.
  - Submit button "Start free".
  - On submit it calls `normalizeSite`. When ok, it runs `navigateTo('/register?site=' + site)`. Otherwise it shows the inline error in `aria-live="polite"`:

    | Reason | Error text |
    |---|---|
    | empty | "Enter your website's domain." |
    | email | "That looks like an email address. Enter your website's domain, like yourstore.com." |
    | invalid | "Enter a domain like yourstore.com." |

**Header:**
- Nav links: How it works `#journey` · Product `#tour` · Compare `#compare` · Plans `#plans`.
- The existing Sign in and Start free buttons stay on the right.

**Hero copy (exact):**
- Eyebrow pill: "Server-side GTM hosting · pre-launch" (unchanged).
- H1: unchanged.
- Sub: "Hosted server-side Google Tag Manager on your own subdomain. Fewer sales lost to ad blockers and Safari, cleaner signals for Meta, Google and TikTok, and limits that never surprise you."
- CTA row: `<LandingDomainForm>`, then a ghost link "See how it works" → `#journey`.
- Microcopy: "Free 10k requests/mo · No card · No overage charges".
- Keep `<LandingHeroScene>` and the DNS strip. In the strip, Host becomes `data.example.com`.

- [ ] **Step 1: Write the e2e tests.**
  - Typing `https://www.Shop.com/x` and submitting lands on `/register?site=shop.com`.
  - Submitting `me@shop.com` shows the email error text and stays on `/`.
  - `anchor jump keeps heading below header`: after clicking the "Plans" nav link, `#plans-title`'s `boundingBox().y` is ≥ 64. Run this on `desktop` only; the nav is hidden on mobile.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement the changes above.
- [ ] **Step 4:** Run them. Expected: PASS.
- [ ] **Step 5:** Commit by path.

### Task 5: Proof strip, the problem, and the static journey

**Files:**
- Create: `web/app/data/landing/sources.ts`
- Create: `web/app/components/landing/ProofStrip.vue`
- Create: `web/app/components/landing/Problem.vue`
- Create: `web/app/components/landing/Journey.vue`
- Create: `web/tests/e2e/content.spec.ts`

**Interfaces:**
- Produces: `SOURCES: Record<'itp' | 'easyprivacy' | 'thirdPartyJs', { label: string; url: string }>`:
  - `itp`: WebKit, "Intelligent Tracking Prevention 2.1", https://webkit.org/blog/8613/intelligent-tracking-prevention-2-1/
  - `easyprivacy`: "EasyPrivacy filter list", https://easylist.to/
  - `thirdPartyJs`: web.dev, "Loading third-party JavaScript", https://web.dev/articles/optimizing-content-efficiency-loading-third-party-javascript

  Before committing, open each URL once and confirm it still supports the sentence that cites it. If one doesn't, replace it and note the replacement in the commit message.

**ProofStrip** (`#proof`): one row of mono chips.
- "Runs Google's official server-side GTM image"
- "GA4"
- "Meta CAPI"
- "TikTok Events"
- "Google Ads"
- "LinkedIn"
- "Any HTTP API"

**Problem** (`#problem`):
- Title: "Why browser tracking misses sales".
- Three cards, each ending with a numbered footnote link to its source:
  - Ad blockers block requests to well-known tracking hosts → `easyprivacy`.
  - Safari caps cookies set by JavaScript at 7 days → `itp`.
  - Every client-side tag adds JavaScript the page has to load → `thirdPartyJs`.

**Journey** (`#journey`):
- Title: "Where a hit goes".
- An ordered list of 5 steps, a vertical rail on mobile and horizontal from `lg`. Each step has a small inline SVG glyph and a two-line body:
  1. "Browser": "A page view is sent to data.example.com, your own subdomain."
  2. "Your domain": "Your CNAME points at Trackr, and the TLS certificate is issued automatically."
  3. "Gateway": "Routes each request by host to your container."
  4. "Your sGTM container": "Google's server-side GTM, isolated per customer, runs your clients and tags."
  5. "Vendors": "Your tags forward the event to GA4, Meta CAPI, TikTok, Google Ads or any HTTP API."
- This static version stays as the reduced-motion and no-WebGL fallback in phase 3.

- [ ] **Step 1: Write the e2e tests.**
  - `#problem` contains 3 links whose `href`s equal the 3 `SOURCES` URLs.
  - `#journey ol > li` count is 5.
  - Every `<section>` on `/` has an `id` and an `aria-labelledby` that resolves to an existing element. This is a generic check, kept for later tasks.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement the three components.
- [ ] **Step 4:** Add them to `index.vue` in the Global Constraints order. Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit by path.

### Task 6: Setup steps with timings, and DNS scenarios

**Files:**
- Modify: `web/app/components/landing/HowItWorks.vue`
- Create: `web/app/data/landing/dns-scenarios.ts`
- Modify: `web/app/components/landing/DnsShowcase.vue`
- Extend: `web/tests/e2e/content.spec.ts`

**Interfaces:**
- Consumes: `<LandingTabs>` (Task 3).
- Produces: `DNS_SCENARIOS: DnsScenario[]`, where:

  ```ts
  type Tone = 'ok' | 'warn' | 'bad'
  interface DnsScenario {
    id: 'wrong-target' | 'proxied' | 'caa' | 'propagation' | 'blocked-name'
    label: string
    resolvers: { name: 'Cloudflare' | 'Google'; ip: string; sees: string; tone: Tone }[]
    check: { label: string; tone: Tone; detail: string; fix: string }
  }
  ```

  It holds exactly 5 scenarios, in the order above. Reuse the wording in today's `DnsShowcase.vue` for `wrong-target`, `proxied` and `caa`. The two new ones:
  - `propagation`: Cloudflare sees the correct target and Google still sees the old one; the fix says to wait, and that we re-check every minute.
  - `blocked-name`: host `tracking.example.com`; both resolvers are correct, tone `warn`; the fix is to pick a neutral name such as `data.`.

**HowItWorks:**
- Each step's right-hand label becomes a time:
  - "about 1 min"
  - "about 2 min + DNS propagation"
  - "about 2 min"
- Under step 2, add a mono row of the real domain states with their badge colours (`UiStatusBadge`, if it accepts these states; otherwise the same tone classes): `pending_dns → dns_ok → issuing → active`.

- [ ] **Step 1: Write the e2e test.** `#dns [role=tab]` count is 5. Selecting "CAA" shows a panel containing `letsencrypt.org`.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement. The panel layout is today's resolver cards plus the one check row for that scenario. Remove the "Try it on your domain" link, since the tool arrives in phase 4.
- [ ] **Step 4:** Run it. Expected: PASS.
- [ ] **Step 5:** Commit by path.

### Task 7: Limits story, and the security section

**Files:**
- Create: `web/app/data/landing/limits.ts`
- Create: `web/app/components/landing/Limits.vue` (replaces `Differentiators.vue`)
- Create: `web/app/components/landing/Security.vue`
- Delete: `web/app/components/landing/Differentiators.vue`
- Extend: `web/tests/e2e/content.spec.ts`

**Interfaces:**
- Produces: `LIMIT_POLICY = { warnAt: [80, 100], blockAt: 110, paidGraceDays: 3, deletesData: false, billsOverage: false, status: 'at launch' } as const`.
- Produces: `limitPolicySentence(): string`, which returns "Warnings at 80% and 100% of your monthly requests. At 110%, Free is soft-blocked and paid plans get 3 days' grace first. Nothing is deleted, tracking resumes when you upgrade or the month resets, and you're never billed for overage." It must be built from `LIMIT_POLICY`. Covered by a unit test in `web/tests/unit/limits.test.ts`, which asserts that exact string.
- Produces: `COMPETITOR_LIMITS: { name: string; behaviour: string; source: string }[]`, taken from research 03 §1 and research 01 §2a. Each is a factual one-liner:
  - Stape: "Pro pauses at 110% of the limit, with no grace period", source https://stape.io/price
  - TAGGRS: "Data stops being forwarded unless auto-upgrade is on", source https://taggrs.io/prices
  - PixelFly: "Tracking pauses until the monthly reset", source https://pixelfly.io/pricing
  - Addingwell: "Overage is billed automatically", source https://www.addingwell.com/pricing
- Consumed by: Task 10 (compare) and Task 12 (FAQ).

**Limits** (`#limits`):
- Title: "Honest by default".
- Body: `limitPolicySentence()`, followed by a chip with the text of `LIMIT_POLICY.status`.
- A static usage meter with markers at each `warnAt` value and at `blockAt`. It is based on the existing meter in `Differentiators.vue`, but the bar scale runs 0–110%, so the 110% marker sits at the right end.
- A list of `COMPETITOR_LIMITS`, each with a source link, titled "What others do when you go over".
- The "Verify your domain first" and "A working URL from the start" cards from `Differentiators.vue` move here as two small cards.

**Security** (`#security`):
- Title: "Security you can check".
- Items (real only):
  - Two-factor sign-in
  - Five roles (the existing roles list from `Differentiators.vue`)
  - Audit log
  - GTM config encrypted at rest
  - One isolated container per customer
  - Automatic TLS
  - Region chosen per container: Europe (Falkenstein, DE), US West, US East, labelled "at launch"

- [ ] **Step 1: Write the unit and e2e tests.**
  - Unit: `limitPolicySentence()` returns the exact string.
  - E2E: `#limits` contains "110%" and does **not** contain the text "100% → soft block"; `#limits a[href^="http"]` count is 4; `#security` contains "Audit log".
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement, then delete `Differentiators.vue`. Run `rg -n "LandingDifferentiators" web/app` and expect no hits.
- [ ] **Step 4:** Run them. Expected: PASS.
- [ ] **Step 5:** Commit by path, including the deletion.

### Task 8: Marketing demo data, screenshots, and the product tour

**Files:**
- Create: `api/database/seeders/MarketingDemoSeeder.php`
- Create: `api/tests/Feature/MarketingDemoSeederTest.php`
- Create: `web/scripts/capture-screens.ts`
- Create: `web/public/screens/containers.png`, `domains.png`, `team.png`, `activity.png` (generated)
- Modify: `web/nuxt.config.ts` (module `@nuxt/image`)
- Create: `web/app/components/landing/Tour.vue`
- Create: `web/app/components/landing/BrowserFrame.vue`

**Interfaces:**
- Produces: `MarketingDemoSeeder`.
  - It is idempotent: it uses `firstOrCreate` / `updateOrCreate`, so running it twice leaves the same row counts.
  - It creates the user `marketing@trackr.test` (password `password`; test value, local only, documented in `api/README.md` next to the DemoSeeder entry). The user owns the workspace "Example Store".
  - It creates two containers:
    - "Example Store (web)" in region `eu`, with an active custom domain `data.example.com` and a built-in domain.
    - "Example Store (landing)" in region `usw`, with a custom domain `track.example.org` in status `proxied_detected`.
  - It creates four invited members with the roles admin, developer, billing and viewer.
  - It creates rows directly with explicit statuses inside `Model::withoutEvents(...)` (or the equivalent), so no DNS or provisioning jobs are dispatched.
- Produces: `npx tsx scripts/capture-screens.ts`.
  - Env: `WEB_URL` (default `http://localhost:3000`), `DEMO_EMAIL`, `DEMO_PASSWORD` (defaulting to the seeder's values).
  - It logs in through `/login` and captures, at a 1440×900 viewport and `deviceScaleFactor: 2`:
    - `/app` → `containers.png`
    - the first container's detail page → `domains.png`
    - `/app/team` → `team.png`
    - `/app/activity` → `activity.png`
- Produces: `<LandingBrowserFrame url="app.trackr.bd/…">`, a frame drawn in CSS (three dots plus an address bar) with a default slot.

**Tour** (`#tour`):
- Title: "Look inside".
- Uses `<LandingTabs>` with the tabs Containers · Domains and DNS · Team and roles · Activity log · Request logs.
- Each of the first four panels: `<LandingBrowserFrame>` wrapping `<NuxtPicture :src="/screens/x.png" format="avif,webp" width="1440" height="900" sizes="sm:100vw lg:1100px" loading="lazy" :alt="…">`, plus a caption with "example data".
- The Request logs panel is a text card labelled "coming soon", with no image.

- [ ] **Step 1: Write the PHPUnit test.** After running the seeder twice:
  - the workspace "Example Store" exists once,
  - it has 2 containers,
  - `data.example.com` has status `active`,
  - `track.example.org` has status `proxied_detected`,
  - there are 5 members in total, with roles owner, admin, developer, billing and viewer,
  - and `Queue::fake()` asserts nothing was pushed.
- [ ] **Step 2:** Run `cd api; C:\xampp\php\php.exe artisan test --filter=MarketingDemoSeederTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the seeder. Run the test again. Expected: PASS.
- [ ] **Step 4: Capture the screenshots.**
  - Run `php artisan db:seed --class=MarketingDemoSeeder` against the local dev database, start the API and `npm run dev`, then run the capture script.
  - Check by eye that each PNG shows the intended screen with no error toasts and no local-only banners. The container page's "Real runtime: Docker on this machine" notice must not appear: run with `PLATFORM_PROVISIONER=simulated` or crop it out. Record which one you did in the commit message.
- [ ] **Step 5: Write the e2e test.** `#tour [role=tab]` count is 5. Every `#tour img` has a non-empty `alt` and a `width` attribute. Switching to "Request logs" shows "coming soon".
- [ ] **Step 6:** Implement Tour and BrowserFrame. Run the tests. Expected: PASS.
- [ ] **Step 7:** Commit by path: the seeder, its test, `api/README.md`, the script, the PNGs, the components, `nuxt.config.ts`, `package.json` and the lockfile.

### Task 9: Integrations and personas

**Files:**
- Create: `web/app/data/landing/integrations.ts`
- Create: `web/app/components/landing/Integrations.vue`
- Create: `web/app/components/landing/Personas.vue`
- Modify: `web/package.json` (dependency `simple-icons`)

**Interfaces:**
- Produces: `INTEGRATIONS: { name: string; icon?: SimpleIcon }[]`. The names, in order: GA4, Meta Conversions API, Google Ads, TikTok Events, LinkedIn, Snapchat, Pinterest, Microsoft Ads, Klaviyo.
  - Import named icons from `simple-icons` only where the package actually exports one (verify with `node -e "console.log(Object.keys(require('simple-icons')).filter(k=>/google|meta|tiktok|snap|pinterest|klaviyo|linkedin|microsoft/i.test(k)))"`).
  - Names without an icon render as text only. Do not draw a substitute logo.
  - Render icons as inline `<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor">` in `text-muted`, changing to `text-fg` on hover.
- Produces: `PLATFORMS = ['Shopify', 'WooCommerce', 'WordPress', 'Custom sites']`, with the same icon rule.

**Integrations** (`#integrations`):
- Title: "Real GTM, so any tag works".
- Body: "Use any tag in the GTM template gallery, or send to any HTTP endpoint. These are the common ones."
- The grid, then a row of platforms.
- Footer line: "Product names and logos are trademarks of their owners."

**Personas** (`#who`):
- Title: "Who it's for".
- `<LandingTabs>` with the tabs E-commerce · Agencies · Developers · Lead gen and SaaS. Each panel has a 2-sentence body and 3 bullets, all drawn from the facts in spec §6.11.
- The E-commerce panel mentions Facebook-ad stores and cash-on-delivery orders as an example in one bullet: server-side purchase events can be sent from the backend (*at launch*).

- [ ] **Step 1: Write the e2e test.** `#integrations` lists 9 integration names. `#who [role=tab]` count is 4.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement. Run it. Expected: PASS.
- [ ] **Step 4:** Commit by path.

### Task 10: Comparison table and migration

**Files:**
- Create: `web/app/data/landing/compare.ts`
- Create: `web/app/components/landing/Compare.vue`
- Create: `web/app/components/landing/Migration.vue`

**Interfaces:**
- Consumes: `LIMIT_POLICY`, `limitPolicySentence`, `COMPETITOR_LIMITS` (Task 7).
- Produces: `COMPARE = { checkedOn: '2026-12-12', columns: ['Trackr', 'Stape', 'TAGGRS', 'PixelFly'], rows: { label: string; cells: [string, string, string, string] }[], sources: { name: string; url: string }[] }`. The rows, exactly:

  | Row | Trackr | Stape | TAGGRS | PixelFly |
  |---|---|---|---|---|
  | Real server-side GTM | Yes, Google's image | Yes | Yes | Yes |
  | Free tier | 10k requests/mo | 10k requests/mo | 10k requests/mo | 15k events/mo |
  | Around 500k/mo | Pro, price at launch | $20/mo ($17 billed yearly) | 750k: €25/mo (€22 billed yearly) | ৳1,200/mo (~$10) |
  | Over the limit | `limitPolicySentence()` | the Stape line from `COMPETITOR_LIMITS` | the TAGGRS line | the PixelFly line |
  | DNS diagnostics per resolver | Yes | Not shown publicly | Not shown publicly | Not shown publicly |

  Re-check every competitor cell on its source page on the day you implement this. If a value has changed, use the new value and set `checkedOn` to that date.

**Compare** (`#compare`):
- Title: "How Trackr compares".
- A `<table>` with `<caption>` "Checked on {checkedOn}. Prices and limits change; follow the links to check." and a sources list underneath.
- Wrap the table in `<div class="overflow-x-auto">` with the first column sticky. Never style the competitors with negative colours; use plain text.

**Migration** (`#migrate`):
- Title: "Already on Stape, TAGGRS or PixelFly?"
- Three steps:
  1. "Create a container and paste the same GTM server config"
  2. "Point your existing tracking subdomain's CNAME to Trackr"
  3. "Check in GTM Preview. Your tracking URL doesn't change."
- No time promise.

- [ ] **Step 1: Write the e2e test.**
  - `#compare table` has 4 data columns and 5 body rows.
  - The caption contains `checkedOn`.
  - `#compare` contains ≥ 3 external source links.
  - `#migrate ol > li` count is 3.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement. Run it. Expected: PASS.
- [ ] **Step 4:** Commit by path.

### Task 11: Plans with the request explainer and sizing estimate

**Files:**
- Create: `web/app/utils/landing/estimate.ts`
- Create: `web/tests/unit/estimate.test.ts`
- Create: `web/app/data/landing/plans.ts`
- Modify: `web/app/components/landing/Plans.vue`

**Interfaces:**
- Produces: `export type PlanCode = 'free' | 'pro' | 'business'` and `PLANS: { code: PlanCode; name: string; blurb: string; requests: number; domains: number; logsDays: number | null; featured?: boolean }[]`. The values must match `api/database/seeders/CatalogSeeder.php`:

  | Plan | Requests | Domains | Logs |
  |---|---|---|---|
  | Free | 10_000 | 1 | null |
  | Pro | 500_000 | 2 | 3 days |
  | Business | 5_000_000 | 20 | 10 days |

  **Note:** today's `Plans.vue` shows no log retention for Business, but the seeder has 10 days. Use the seeder's value.
- Produces: `estimateMonthlyRequests(visitors: number, pagesPerVisit = 3, eventsPerPage = 2): number`, which returns `Math.round(visitors * pagesPerVisit * eventsPerPage)`.
- Produces: `recommendPlan(requests: number, plans = PLANS): PlanCode | 'contact'`. It returns the first plan whose `requests >= requests`, or `'contact'` above Business.

**Plans** (`#plans`):
- Existing cards, fed from `PLANS`, plus `limitPolicySentence()` under the cards with the "at launch" chip.
- A "What's a request?" `<details>`: "Every hit your website sends to your server container counts as one request. That's usually 2–3 for each GA4 event, because one page view can trigger several hits."
- A sizing widget: a labelled `<input type="range">` for monthly visitors, from 1,000 to 2,000,000, logarithmic steps via `step` mapping. The output shows "≈ X requests/month → Plan" in `<output aria-live="polite">`, with a one-line visible formula: "visitors × 3 pages × 2 events".
- Keep the heading "Limits first. Pricing announced at launch."

- [ ] **Step 1: Write the unit tests.**
  - `estimateMonthlyRequests(1000) === 6000`
  - `recommendPlan(6000) === 'free'`
  - `recommendPlan(10_001) === 'pro'`
  - `recommendPlan(500_000) === 'pro'`
  - `recommendPlan(5_000_001) === 'contact'`
  - `estimateMonthlyRequests(0) === 0`
  - Every entry in `PLANS` has `requests > 0`.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. Run them. Expected: PASS.
- [ ] **Step 4: Write the e2e test.** Setting the slider to its minimum shows "Free". Setting it to its maximum shows "Custom plan at launch" (the label for `'contact'`). There is no contact channel yet, so the label promises nothing more than that. Implement until it passes.
- [ ] **Step 5:** Commit by path.

### Task 12: FAQ, final CTA, footer, and page assembly

**Files:**
- Create: `web/app/data/landing/faq.ts`
- Create: `web/app/components/landing/Faq.vue`
- Modify: `web/app/components/landing/FinalCta.vue`
- Modify: `web/app/components/landing/SiteFooter.vue`
- Modify: `web/app/pages/index.vue`

**Interfaces:**
- Consumes: `LIMIT_POLICY` and `limitPolicySentence` (Task 7), and `<LandingDomainForm>` (Task 4).
- Produces: `FAQ: { q: string; a: string }[]`, with plain-text answers of at most 3 sentences each. The questions, exactly:
  1. What is server-side GTM, and do I still need my web GTM container?
  2. What counts as a request?
  3. What happens when I reach my limit? (the answer is `limitPolicySentence()` plus "This applies from launch.")
  4. Can I keep Cloudflare's orange cloud on my tracking subdomain?
  5. Does it work with Google Consent Mode?
  6. How do I move from Stape or another host?
  7. Where is my data processed?
  8. Why not Cloudflare Zaraz or Meta's one-click Conversions API?
  9. Can you help me set it up?

  Answer 9 must only promise what exists today: the docs and email. Use "Email us" with no address until decision 4 provides one. If there is no address, drop question 9.
- Produces: `FAQ` is also consumed by Task 13 for the FAQPage JSON-LD.

**Faq** (`#faq`): one `<details>` per item. Each `<summary>` contains an `h3`.

**FinalCta** (`#start`):
- Headline: "Your first container is free. Your data stays yours."
- `<LandingDomainForm id-prefix="final">` plus a "Sign in" ghost button.

**Footer:**
- Columns:
  - Product: `#journey`, `#tour`, `#integrations`, `#plans`
  - Compare: `#compare`, `#migrate`
  - Account: Start free, Sign in
- Keep the trademark line. Replace "Pre-launch." with "Pre-launch. Plans and limits are final at launch."

**index.vue:** render the sections in the Global Constraints order.

- [ ] **Step 1: Write the e2e tests.**
  - `#faq details` count equals `FAQ.length`.
  - Clicking the first summary reveals its answer.
  - Section ids appear in the DOM in exactly the Global Constraints order.
  - Two `form` elements exist (hero and final).
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. Run them. Expected: PASS.
- [ ] **Step 4:** Commit by path.

### Task 13: SEO, structured data and the OG image

**Files:**
- Modify: `web/nuxt.config.ts`:
  - module `@nuxtjs/seo`
  - `site: { url: 'https://trackr.bd', name: 'Trackr' }`
  - `ogImage` defaults
  - `schemaOrg.identity` = Organization "Trackr"
- Create: `web/app/components/OgImage/Landing.vue` (a 1200×630 template: ink background, lime and cyan glows, the H1, "trackr.bd")
- Modify: `web/app/pages/index.vue`
- Create: `web/tests/e2e/seo.spec.ts`

**Interfaces:**
- Consumes: `FAQ` (Task 12).
- Produces, in `index.vue`:
  - `defineOgImageComponent('Landing')`.
  - `useSchemaOrg([defineWebSite(...), defineSoftwareApp({ name: 'Trackr', applicationCategory: 'BusinessApplication', operatingSystem: 'Web' }), defineWebPage({ '@type': 'FAQPage' }), ...FAQ.map(f => defineQuestion({ name: f.q, acceptedAnswer: f.a }))])`.
  - No `offers` until prices exist.
  - Keep the existing `useSeoMeta` title and description.
- Produces: robots and sitemap.
  - The `/app/**`, `/login`, `/register`, `/forgot-password`, `/reset-password`, `/two-factor`, `/invitations/**` and `/__tabs-fixture` routes get `robots: false` in `routeRules` (noindex) and are left out of the sitemap.
  - The sitemap contains `/`.

- [ ] **Step 1: Write the e2e tests on the built page.**
  - `<script type="application/ld+json">` parses as JSON and contains `"FAQPage"`. The number of `Question` nodes equals `FAQ.length`.
  - `meta[property="og:image"]` resolves to a 200 `image/png`.
  - `/sitemap.xml` contains `https://trackr.bd/` and not `/app`.
  - `/robots.txt` disallows `/app`.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. Make sure `npm run build` still prerenders `/` and also emits the OG PNG.
- [ ] **Step 4:** Run them. Expected: PASS.
- [ ] **Step 5:** Commit by path.

### Task 14: Quality gate (accessibility, overflow, no WebGL, performance)

**Files:**
- Modify: `web/app/components/landing/HeroScene.vue`: render `<LazyLandingSignalField hydrate-on-idle …>` inside `<ClientOnly>`, so three.js is a separate chunk loaded after first paint. The `ready` and `unavailable` events are unchanged.
- Create: `web/tests/e2e/quality.spec.ts`
- Create: `web/lighthouserc.cjs`
- Modify: `web/package.json`: devDependency `@lhci/cli`, script `"test:lh": "lhci autorun"`

**Interfaces:**
- Consumes: everything above.
- Produces: `lighthouserc.cjs`.
  - `collect.startServerCommand: 'node .output/server/index.mjs'`, url `http://localhost:3100/`, `numberOfRuns: 3`, default mobile emulation.
  - `assert.assertions`:
    - `categories:performance` ≥ 0.9
    - `categories:accessibility` = 1
    - `categories:seo` = 1
    - `cumulative-layout-shift` ≤ 0.05
    - `largest-contentful-paint` ≤ 2500
    - `total-blocking-time` ≤ 200
  - `upload.target: 'filesystem'`.

- [ ] **Step 1: Write `quality.spec.ts`.**
  - `axe has no serious or critical violations on /`, using `@axe-core/playwright` with tags `wcag2a`, `wcag2aa`, `wcag21aa`, `wcag22aa`.
  - `no horizontal overflow at 320px`: at a 320×700 viewport, `document.documentElement.scrollWidth <= 320`.
  - `keyboard reaches both domain forms and every tab list`: tab from the top and record that focus reaches `#hero-site`, the first `[role=tab]` of `#dns`, `#tour` and `#who`, and `#final-site`.
  - `no-webgl project shows the SVG fallback and no console errors`: in the `no-webgl` project, the hero fallback `svg` is visible and `collectConsoleErrors` is empty. Warnings are allowed.
  - `reduced-motion: no running CSS animations`: in the `reduced-motion` project, every element in `document.getAnimations()` is paused or finished, or the list is empty.
  - `three.js is not in the entry chunk`: the HTML's `modulepreload` and `script` srcs, fetched and concatenated, do not contain `WebGLRenderer`.
- [ ] **Step 2:** Run `npm run test:e2e`. Fix only what the failures point at. For example, the three chunk test fails until the `HeroScene` change is made.
- [ ] **Step 3:** Run `npm run build; npm run test:lh`. Expected: every assertion passes. If performance is below 0.9, look at what the Lighthouse report blames first (usually fonts or the three chunk). Do not lower the thresholds.
- [ ] **Step 4:** Run the whole suite: `npm run test:unit; npm run test:e2e`, and in `api/`, `php artisan test`. Expected: all pass.
- [ ] **Step 5:** Commit by path. Then take screenshots of `/` at 1440 and 360 widths for the hand-off.
