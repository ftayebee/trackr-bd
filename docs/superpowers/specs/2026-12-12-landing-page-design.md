# Trackr landing page: design plan (Nuxt 4 + WebGL)

Status: draft for review · 2026-12-12 · Builds on the competitor review in [`docs/research/03-competitor-landing-pages.md`](../../research/03-competitor-landing-pages.md).

## 1. Intent

We are rebuilding `web/app/pages/index.vue` (trackr.bd) into a complete marketing landing page.

**Market (decided 2026-12-12): global-first.** The page is in English, priced in USD by default, and written for a worldwide sGTM buyer. Visitors from Bangladesh automatically get ৳ BDT prices and bKash/Nagad payment up front. Bangla arrives in the second release.

**Who we are selling to (in priority order):**
1. GTM-literate marketers, agencies and developers anywhere who are looking for a cheaper or more honest Stape.
2. E-commerce stores running Meta, Google and TikTok ads, including Bangladeshi e-commerce and f-commerce stores, which get the ৳ layer.
3. Agencies and freelancers who set up tracking for many clients.

**What the page has to do:**
- Explain server-side GTM in about 10 seconds.
- Show the product working.
- Be noticeably more trustworthy and more premium than the two local rivals (PixelFly and Tagioo).
- Turn visitors into free sign-ups, starting from the domain they type into the hero.

**How we position Trackr:** real server-side GTM (Google's own image), on your domain, with honest limits and DNS diagnostics that tell you what's wrong. Every competitor either drops data at the limit, bills you automatically, hides its prices, or isn't real sGTM (see research §2.2). We are the one that does none of these.

## 2. Goals, non-goals, anti-goals

**Goals**
- The hero passes a 5-second test: a visitor can say what Trackr does, who it is for, and what to click.
- A visitor can understand the free plan, the limit policy and the payment methods without leaving the page.
- WebGL scenes **explain** the product (where data goes, what gets blocked, how DNS routes). They are never decoration.
- Core Web Vitals pass on a mid-range Android phone on 4G: LCP < 2.5 s, INP < 200 ms, CLS < 0.05.
- The page is fully usable without WebGL, with reduced motion, and on a keyboard.

**Non-goals (for this pass)**
- Dashboard redesign.
- A blog or CMS.
- A full docs site.
- Live billing. Pricing is shown, and paying arrives with roadmap Phase 4.

**Anti-goals (a failure even if it ships)**
- Claims we can't prove: no "100% accurate", no "#1", no invented customer counts, and no logos of customers we don't have.
- Fake urgency (countdown timers).
- Pricing hidden behind "contact us".
- A beautiful 3D page that loads slowly on a Bangladeshi mobile connection, or that drains a laptop battery while it sits in a background tab.

## 3. Constraints and what already exists
- **Stack:**
  - Nuxt 4.7, Vue 3.5, Tailwind 4 (`@theme` tokens in `web/app/assets/css/main.css`), Pinia.
  - three r187 (already installed).
  - Fonts: Space Grotesk (display), Inter (body), JetBrains Mono.
- **Existing landing page:**
  - Sections: `Hero`, `HowItWorks`, `Differentiators`, `DnsShowcase`, `Plans`, `FinalCta`, `SiteHeader`, `SiteFooter`.
  - A working WebGL hero, `SignalField.vue` (596 lines, shader-driven particles: browsers → server node → vendors). It emits `ready` and `unavailable` events and has an SVG fallback, `SignalFallback.vue`.
  - We **extend** this rather than replace it.
- **Brand tokens (keep them):**
  - ink `#07090d`
  - signal lime `#c8f560` (live data)
  - server cyan `#4fd8ff`
  - ok `#43d99b`, warn `#ffb74a`, bad `#ff6274`
- **Product facts the page may claim today:**
  - Built-in URL as soon as a container is created.
  - Custom domains with DNS verification through Cloudflare and Google DoH. It detects:
    - wrong targets
    - the Cloudflare orange-cloud proxy
    - CAA records that block Let's Encrypt
    - partial propagation
    - subdomain names that ad blockers target.
  - Automatic TLS.
  - Workspaces with roles (owner, admin, developer, billing, viewer).
  - Audit log, 2FA, GTM config encrypted at rest.
  - Runs Google's official `gtm-cloud-image`.
- **Planned, so the page must label it "planned":**
  - Metering and billing: warnings at 80% and 100%, a grace buffer, a soft block at 110%, nothing deleted (roadmap Phase 4).
  - Request logs (Phase 5).
  - Power-Ups (Phase 6).
  - More regions (Phase 10).
- **Hosting and rendering:** marketing routes are SSR; the app routes are SPA (`routeRules`). The landing page should be **prerendered**.

## 4. Approaches considered

| Approach | What it is | Trade-off | Verdict |
|---|---|---|---|
| A. **One fixed WebGL canvas behind the page, with scroll-driven scenes** | A single `WebGLRenderer`. Each section registers a "view" (scene, camera and the DOM rect it draws into), rendered with scissor/viewport. GSAP ScrollTrigger drives the progress uniforms | One GL context, shared resources, smooth hand-offs between sections. More upfront architecture | **Recommended** |
| B. One canvas per section | Each WebGL section owns its own renderer, like `SignalField.vue` does today | Simple to write, but browsers cap the number of contexts (~8–16) and each one duplicates GPU memory. Janky on low-end phones | Fine for one hero, wrong for 4–5 scenes |
| C. TresJS (declarative three for Vue) | Vue components for the scene graph | Nice developer experience, but adds an abstraction over the raw-shader code that already exists, and shader-heavy work gains little from it | Not now. Can revisit for non-shader scenes |
| D. Spline or Rive embeds | Scenes made in a design tool | Fast to author, but heavy runtimes (Spline ≈ 500 KB+) and little control over performance or reduced motion | No |

**Pick: A.** `SignalField.vue` gets refactored into the first "view" of a shared stage. Sections that don't need 3D stay HTML/SVG with GSAP motion.

## 5. Tech stack

| Layer | Choice | Why |
|---|---|---|
| Framework | Nuxt 4 (existing). Landing route `prerender: true` | Static HTML at the edge, which gives the best LCP |
| Styling | Tailwind 4 with the existing `@theme` tokens | Already in place |
| 3D | `three` r187 (existing), raw `ShaderMaterial` + GLSL | Full control. The existing shaders carry over |
| GLSL authoring | `vite-plugin-glsl` (`#include` chunks, minified) | Moves shaders out of template strings so they can be shared (noise, easing) |
| Scroll orchestration | **GSAP 3 + ScrollTrigger** (free for commercial use since 2025) | Pinning, scrubbing and timelines. The industry standard; JENTIS and Wetracked use it |
| Smooth scroll | **Lenis**, off when reduced motion is requested | Keeps ScrollTrigger and WebGL in sync. Optional; ship it behind a flag |
| Utilities | `@vueuse/core` | `useIntersectionObserver`, `usePreferredReducedMotion`, `useDocumentVisibility`, `useElementBounding` |
| Images | **`@nuxt/image`** (IPX locally) | AVIF/WebP, `srcset`/`sizes`, lazy loading, blur placeholders |
| SEO | **`@nuxtjs/seo`** (sitemap, robots, schema.org, `nuxt-og-image`) | JSON-LD for Organization, SoftwareApplication with Offers, and FAQPage. OG images generated per page |
| Currency | **Prerendered in USD, switched to ৳ on the client.** A tiny server route `/api/geo` reads the country header our edge or CDN supplies (e.g. `CF-IPCountry`). If there is none, fall back to the timezone `Asia/Dhaka`. The visitor's choice is kept in a `currency` cookie and always overrides the detection | The page stays one cached static file. Price slots reserve the width of both currencies (`tabular-nums`, `min-width`) so switching causes no layout shift |
| i18n | **`@nuxtjs/i18n`**: `en` at launch, `bn` in release 2 | Bangla is a moat against PixelFly, which is English-only. Bangla font: **Hind Siliguri** or **Noto Sans Bengali** (variable, subset) |
| Analytics | **Dogfood:** our own sGTM container on `data.trackr.bd`, with GA4 and Meta CAPI | Credibility ("this page is tracked by Trackr"). Addingwell does the same |
| Quality | Lighthouse CI (budgets), Playwright (smoke test plus reduced-motion and no-WebGL runs) | Stops performance regressions in the 3D work |

**Bundle budget:**
- First-load JS ≤ 120 KB gzip, without three.
- three and the scenes ≤ 160 KB gzip, loaded **after LCP** through a dynamic `import()`.
- GSAP core plus ScrollTrigger is about 45 KB gzip.
- Fonts are preloaded, with only the subsets we use.

## 6. Page structure (top to bottom)

Each section lists its **purpose · content · visual or animation · images · source of inspiration.** "Copy" is a first draft; marketing will tune it.

### 0. Announcement bar (optional, dismissible)
- **Purpose:** launch news.
- **Copy:** "Founding customers: first 3 months at 50% off · See pricing →"
- **Rule:** no countdown timer (Tagioo anti-pattern).

### 1. Header
- **Logo** on the left.
- **Nav:** Product · Pricing · Tools · Compare · Docs.
- **Right side:**
  - `$ | ৳` currency switch (also mirrored inside Pricing). ৳ is preselected for Bangladeshi visitors.
  - `EN | বাং` language switch, from release 2
  - Sign in
  - **Start free** (primary button)
- A small green "All systems normal" dot links to the status page.
- Sticky, with a backdrop blur after 40 px of scroll. No mega menus: one level only.

### 2. Hero, "Signal Field 2.0" (WebGL)
- **Copy:** H1 "Your tags, on your domain. Delivered server-side." (existing, keep it). Sub-copy rewritten for buyers who care about outcomes:
  > "Hosted server-side Google Tag Manager on your own subdomain. Fewer sales lost to ad blockers and Safari, cleaner signals for Meta, Google and TikTok, and limits that never surprise you."
- **CTA (PixelFly and Tracklution pattern):**
  - A domain field `yourstore.com` with the button **Start free**. Clicking goes to `/register?domain=…`, so the domain is pre-filled.
  - Secondary: **Check my domain** (the free DNS tool, §6.14).
- **Microcopy under the CTA:** `Free 10k requests/mo · No card · No overage charges`. (Trackr has no auto-upgrade, so the old "auto-upgrade off" line is dropped.)
- **WebGL:** extend `SignalField` with a two-state toggle, **"Browser only" ↔ "With Trackr"**. TAGGRS shows "2 of 4" as text; we show it as motion.
  - *Browser only:* lime particles leave the browser. About 30% hit a translucent "ad blocker / ITP" membrane and scatter red (`--bad`) and fade. Vendor nodes light up dimly.
  - *With Trackr:* particles route through the `data.shop.com` node, which is first-party and therefore passes the membrane. They leave as cyan lanes, and every vendor node lights up fully. A counter ticks up, labelled **"example data"** (Tagioo's honesty pattern).
  - The toggle **auto-plays once** (browser only → with Trackr), then waits for the user. It is a real `<button role="switch">`, operable by keyboard.
  - Interaction: the pointer slightly bends the particle lanes, as a parallax field (not on touch devices).
- **Existing DNS record strip** (Host / Type / Target / Result) stays under the canvas. The values type themselves in once, when it enters the viewport.
- **Fallback:** `SignalFallback.vue` (SVG) gets the same toggle as a CSS crossfade.

### 3. Proof strip
- **Before launch (now):** honest technical proof instead of customer logos.
  - "Runs Google's official server-side GTM image"
  - "Works with GA4 · Meta CAPI · TikTok Events · Google Ads · LinkedIn · Any HTTP API"
  - Partner badges only once they are earned.
- **After launch:** swap in a logo wall plus three real metrics read live from our metering, for example "X M requests served last 30 days · Y % uptime (90 d) · Z min median setup". Tracklution's stats bar is the model. The numbers must come from the API, never be hard-coded.

### 4. Problem: "Why browser tracking misses sales"
- **Three cards:**
  1. Ad blockers: they block `google-analytics.com` and `facebook.net`.
  2. Safari and iOS ITP: they cap cookies set from JavaScript at 7 days.
  3. Slow pages from piles of client-side tags.
- **Numbers:** each number cites a public source in a footnote (e.g. the WebKit ITP docs). **No number without a source.**
- **Visual:** a small WebGL "membrane" vignette (shares shaders with the hero), or GSAP SVG on mobile.
- **Bangladesh angle (bn copy):** f-commerce, Facebook ads and COD orders that never fire a browser purchase event. Server-side purchase events from the backend fix this.

### 5. "Journey of a hit": the pinned scroll story (WebGL centrepiece)
- **Purpose:** explain the architecture visually. Tealium's "Arrives → Checked → Enriched → Consent → Routed" stages, mapped onto our real system.
- **Mechanics:** the section pins for about 400vh. ScrollTrigger scrubs a single `progress` uniform from 0 to 1, and the camera flies along a spline through five stages. Copy cards slide in on the left; on mobile they sit underneath.
  1. **Browser:** a page view fires a hit to `data.shop.com` (first-party).
  2. **Your domain:** the CNAME resolves to Trackr, and TLS is issued automatically. The padlock forms out of particles.
  3. **Gateway:** routes by `Host` to your container (the Go gateway, shown as a glowing router node).
  4. **Your sGTM container:** clients and tags (an isolated container per customer, Google's image).
  5. **Vendors:** fan-out to GA4, Meta CAPI, TikTok and Google Ads, with a checkmark per vendor.
- **Reduced motion or no WebGL:** a static five-step vertical diagram (SVG) with the same copy. No pinning.

### 6. "Live in three steps" (interactive simulator)
- **Steps, with honest times:**
  1. **Create a container** (about 1 min): a built-in URL works immediately.
  2. **Add one CNAME** (about 2 min, plus DNS propagation): we tell you exactly what each resolver sees.
  3. **Paste your GTM config and preview** (about 2 min).
- **Visual:** an HTML/CSS replica of our real dashboard, labelled "example data", that auto-plays through the steps. The DNS step animates `pending_dns → dns_ok → issuing → active`, reusing the real state names and badge colours. TAGGRS's hero simulator is the model.
- **Images:** real dashboard screenshots are used as poster frames on mobile.

### 7. DNS showcase (existing `DnsShowcase.vue`, upgraded)
- **Hook:** "DNS that tells you what's wrong."
- **Scenarios:** tabs for the real cases we detect, each showing the "what Cloudflare DNS sees vs Google DNS sees" split:
  - wrong target
  - Cloudflare proxy (orange cloud)
  - a CAA record blocking Let's Encrypt
  - partial propagation
  - an ad-blocker-targeted subdomain name (`analytics.`, `tracking.`)
- **Visual:** a 2D resolver diagram with animated SVG packets (GSAP). It doesn't need 3D.
- **CTA:** "Try it on your domain →" opens the free tool (§6.14).

### 8. "Honest by default": the limits story (our differentiator)
- **Comparison card, factual and dated:** what happens when you go over your plan?
  - TAGGRS: forwarding stops.
  - PixelFly: tracking pauses.
  - Zaraz: disabled.
  - Addingwell: auto-billed.
  - **Trackr:** "Warnings at 80% and 100% of your monthly requests. At 110%, Free is soft-blocked and paid plans get 3 days' grace first. Nothing is deleted, tracking resumes when you upgrade or the month resets, and you're never billed for overage." (from the admin-billing design's limit evaluation.)
- **Visual:** an animated usage meter that fills 0 → 80% (amber email icon) → 100% (warning) → 110% (soft block, data kept). The meter is the same component the dashboard uses.
- **Label:** the metering-based parts are marked "at launch" until roadmap Phase 4 ships.

### 9. Product tour (tabbed screenshots)
- **Tabs:**
  - Containers
  - Custom domains and DNS
  - Usage and limits
  - Team, roles and audit log
  - Request logs (marked "coming soon")
- **Images:** **real screenshots** of the Nuxt dashboard, captured with seeded demo data (see §8), shown in a browser frame drawn in CSS.
- **Behaviour:** the active tab gets a subtle 3D tilt toward the pointer (CSS `perspective`, no WebGL). Images are lazy-loaded with AVIF.

### 10. Integrations
- **Grid:** GA4, Meta CAPI, Google Ads, TikTok, LinkedIn, Snapchat, Pinterest, Microsoft Ads, Klaviyo, plus "anything in the GTM template gallery / any HTTP endpoint". The key point: *it's real GTM, so you aren't limited to our connector list* (PixelFlow, for example, supports only 7 platforms).
- **Logos:** official SVG brand assets, used under each vendor's brand guidelines, monochrome until hover.
- **Platforms:** Shopify, WooCommerce, WordPress, custom sites, plus Bangladeshi platforms if relevant (e.g. sites built on local website builders).

### 11. Who it's for (persona tabs)
- **E-commerce and f-commerce:** Meta CAPI purchase events, COD orders, deduplication.
- **Agencies:** one workspace per client, roles, invitations, audit log.
- **Developers:** GTM-native, API keys, one-time keys you can rotate, encrypted config.
- **Lead-gen and SaaS:** server-side form and sign-up conversions.

### 12. Comparison table: "Trackr vs Stape vs TAGGRS vs PixelFly"
- **Rows:**
  - real sGTM
  - free tier
  - price for 500k
  - what happens at the limit
  - local payment
  - DNS diagnostics
  - roles and audit log
  - data region
- **Rules:** a "last checked" date and links to sources. Facts only, no adjectives. This also becomes `/compare/*` SEO pages.

### 13. Migration: "Already on Stape, TAGGRS or PixelFly? Move in 10 minutes."
- **Steps:** paste the same GTM server config string, point your existing subdomain's CNAME to us, then check in Preview. The tracking URL doesn't change.
- PixelFly runs a section like this to win Stape users; we run it to win theirs.

### 14. Free tools (lead magnets)
- **First-party domain checker:** enter `data.yourstore.com` and see what Cloudflare and Google DNS return, whether it's proxied, whether CAA allows Let's Encrypt, and whether the name is on ad-blocker lists. It reuses the existing DNS service through a public, rate-limited endpoint. No sign-up needed.
- **Blocked-conversions calculator:** monthly ad spend, conversions and the share of iOS/Safari traffic give an estimated range of lost signals. The calculator always shows its formula and assumptions (Wetracked's calculator is the model, but done honestly).
- Later: a tracking checker (pixel, CAPI and consent detection), like PixelFly and TAGGRS.

### 15. Pricing
- **Controls:**
  - currency toggle **$ USD / ৳ BDT**. USD by default; ৳ is preselected for Bangladeshi visitors (see §5, Currency)
  - monthly or yearly
- **Cards:** existing tiers (Free 10k / Pro 500k / Business 5M) with prices once they are decided (§10).
- **Billing unit explainer:** "What's a request?" (≈ every hit your site sends to your server container; typically 2–3× your GA4 events). The TAGGRS and Segment pattern.
- **Sizing slider:** monthly visitors → estimated requests → recommended plan.
- **Overage policy:** the policy from §8, stated in one sentence on the cards.
- **Payment row:**
  - Everyone sees international cards.
  - In ৳ mode the row leads with bKash, Nagad and local Visa/Mastercard.
  - **Instant activation**, which beats PixelFly's 24-hour manual flow.
- **Refund policy:** stated plainly (TAGGRS has none, PixelFly gives 7 days).

### 16. Security and trust
- **Real items only:**
  - 2FA
  - five roles
  - audit log
  - GTM config encrypted at rest
  - isolated container per customer
  - automatic TLS
  - data region shown per container
  - links to Privacy, Terms, DPA and the status page
- **Certifications:** none claimed until held.
- **Bangladesh trust signals (PixelFly shows these):** trade licence number, registered company address, real support channels (email, WhatsApp, Facebook page).

### 17. FAQ (accordion plus FAQPage JSON-LD)
- What is server-side GTM, and do I still need client-side GTM?
- What counts as a request?
- What happens at my limit?
- Can I use Cloudflare's orange cloud on my tracking subdomain?
- Does this work with Consent Mode?
- How do I migrate from Stape?
- Which payment methods do you accept in Bangladesh?
- Where is my data processed?
- Why not Cloudflare Zaraz or Meta's one-click CAPI?
- Do you offer setup help?

### 18. Final CTA (WebGL)
- **Visual:** the particle field from the hero comes back and converges into the Trackr logomark as the section scrolls in (the same shared stage, a third view).
- **Copy:** "Your first container is free. Your data stays yours."
- **CTA:** the domain field plus Start free, repeated.

### 19. Footer
- **Columns:** Product, Tools, Compare (stape-alternative, taggrs-alternative, pixelfly-alternative), Resources (Docs, Changelog, Status), Company, Legal.
- **Bottom row:** trade licence, payment logos, language switch, socials.

## 7. WebGL architecture

```
web/app/
  components/landing/stage/
    GlStage.client.vue      # one fixed <canvas>, owns WebGLRenderer, RAF loop, DPR/quality governor
    useGlStage.ts           # provide/inject: registerView({ el, scene, camera, update(progress, t) })
    views/
      SignalView.ts         # hero (refactored from SignalField.vue)
      MembraneView.ts       # problem section vignette
      JourneyView.ts        # pinned scroll story
      ConvergeView.ts       # final CTA → logomark
    shaders/
      particles.vert.glsl  particles.frag.glsl  membrane.frag.glsl  common/noise.glsl  common/ease.glsl
  composables/
    useScrollProgress.ts    # GSAP ScrollTrigger → reactive 0..1 per section
    useMotionPolicy.ts      # reduced-motion, save-data, low-power → 'full' | 'lite' | 'static'
```

- **One renderer, many views:**
  - Each frame, for each view whose DOM rect intersects the viewport: `setScissor` and `setViewport` to that rect, then render its scene.
  - Views that are off-screen are skipped entirely.
  - The canvas is `position: fixed; inset: 0; pointer-events: none`, sitting behind the content.
- **Physics on the GPU:** particle positions are computed in the vertex shader from `uTime`, `uProgress`, `uMode` (browser-only vs Trackr) and per-particle seeds, as `SignalField` does now. The CPU only updates uniforms.
- **Start-up sequence:**
  1. SSR renders the HTML hero and the SVG fallback (that is the LCP element).
  2. After `load`, plus `requestIdleCallback`, dynamically `import('three')` and the stage.
  3. On the first rendered frame, crossfade the canvas in (the existing `ready` event).
  4. If the WebGL context fails or is lost, keep the fallback (the existing `unavailable` path).
- **Quality governor:**
  - Device pixel ratio capped at `min(devicePixelRatio, 1.75)`.
  - Rolling FPS is sampled. Below 45 fps for 2 s, step down: fewer particles (12k → 6k → 3k), then DPR 1.0, then static mode.
  - `navigator.connection.saveData`, or `deviceMemory ≤ 2`, starts in `lite`.
- **Power:** rendering pauses when the tab is hidden (`visibilitychange`) and when no view is visible. Nothing is rendered while idle.
- **Motion policy:**
  - `prefers-reduced-motion`: static frames, with no pinning and no Lenis.
  - The toggle in the hero still works, by crossfading.
  - There is a visible "Pause animation" control (Tagioo does this; WCAG 2.2.2).
- **Post-processing:** no full-screen bloom pass. Glow is drawn in the fragment shader (additive blending plus a soft-disc falloff), which saves a full render target on mobile.
- **Colour:** shaders output sRGB values taken straight from the design tokens (as now), so the WebGL and the CSS match exactly.

## 8. Images plan

| Image | Source | Format and handling |
|---|---|---|
| Dashboard screenshots (tour, steps, mobile posters) | Captured from the real Nuxt app with a **seeded demo workspace**. Add a `php artisan demo:seed-marketing` command so screenshots can be regenerated when the UI changes | `@nuxt/image`, AVIF/WebP, 1× and 2×, `sizes`, blur placeholder. Always labelled "example data" |
| Browser and phone frames | Drawn in CSS, no image files | Sharp at any DPR |
| Integration and payment logos | Official SVGs (Google, Meta, TikTok, bKash, Nagad…), following each brand's guidelines | Inline SVG sprite, `currentColor` for the monochrome state |
| Section art (problem, security, final CTA backgrounds) | **Rendered from our own WebGL scenes** as stills (a 2560 px offline render via a `?still=` route). On brand, and free of licensing issues | AVIF, also used as the reduced-motion poster |
| OG and social images | `nuxt-og-image`, a Vue template rendered at build time, one per page and per language | 1200×630 PNG |
| Founder or team photo, office (optional, a trust signal for Bangladesh) | Real photography, **if the team is willing** | WebP, cropped as a portrait |
| No stock photos of people, and no AI-generated "customers" | n/a | n/a |

## 9. SEO and content

- **Routes for this project:**
  - `/` (en)
  - `/bn` (Bangla, release 2)
  - `/pricing`
  - `/tools/domain-checker`
  - `/compare/stape-alternative`
  - `/compare/taggrs-alternative`
  - `/compare/pixelfly-alternative`
- **Title:** "Trackr: server-side GTM hosting on your own domain". The meta description is the existing one, unchanged. Bangladesh-specific search terms go on `/bn` and a later `/bangladesh` landing page, not on the global homepage.
- **JSON-LD:** Organization, SoftwareApplication (with Offer per plan once priced) and FAQPage.
- **All numbers are real text**, never images (an Addingwell anti-pattern).
- `hreflang` en/bn, sitemap, and the landing page prerendered.

## 10. Open decisions (only you can make these, and they change what gets built)

1. ~~**Primary market and language**~~ **Decided 2026-12-12:** global-first English page, USD by default, ৳ and local payment for Bangladeshi visitors, Bangla in release 2.
2. **Prices:** benchmarks for about 500k requests or events a month:
   - Stape $20
   - TAGGRS €22–25 (750k)
   - PixelFly ৳1,200 / $10–15
   - Tagioo $30
   Where do we want to sit?
3. ~~**The limit policy as a public promise**~~ **Settled by the owner** in `2026-12-12-admin-billing-design.md`: warnings at 80% and 100%; at 110% Free is soft-blocked and paid plans get a 3-day grace period; nothing deleted; no overage billing. The 3-day grace is our edge over Stape's Pro, which pauses at 110% with no grace. Earlier analysis, kept for context: **Note:** Stape's Pro plan also pauses at 110% (research 01 §2a). Against Stape, the threshold alone is no edge. Our edge is the 80% and 100% warnings, nothing being deleted, and Free resetting monthly (Stape's Free stays disabled until you upgrade). A longer grace period would make the edge clearer. The phase 1 plan keeps all of this wording in one constant (`LIMIT_POLICY`), so it is a one-line change.
4. **Company trust details** for the footer and Security section: trade licence, address, support channels, and whether to show the founder or team.
5. **Payment provider: settled by the owner as Paddle, in USD only** (admin-billing design; multiple currencies are a non-goal). **This conflicts with the ৳ layer in decision 1**, so the ৳ toggle and the bKash/Nagad badges are on hold. Options: (a) USD only everywhere; (b) a "≈ ৳ estimate, billed in USD" hint for Bangladeshi visitors; (c) add a local gateway alongside Paddle later. Phase 1 needs none of these.

## 11. Suggested build order (each phase can be shipped on its own)

1. **Content and structure:** every section in HTML/SVG with final copy, screenshots and the static fallbacks. Pricing shows limits only. Prerendering, SEO module, OG images. *The site is shippable after this.*
2. **Shared WebGL stage:** refactor `SignalField` into `GlStage` plus `SignalView`, add the browser-only ↔ Trackr toggle, the quality governor and the motion policy.
3. **Scroll story:** `JourneyView` with GSAP pinning, `MembraneView`, `ConvergeView`.
4. **Tools and compare pages:** the public domain checker endpoint (rate-limited) and the calculator; the `/compare/*` pages.
5. **Bangla and local pricing:** `@nuxtjs/i18n` bn, the BDT toggle, and payment badges once billing (roadmap Phase 4) is live.

## 12. Acceptance checks
- Lighthouse mobile (Moto G Power profile): Performance ≥ 90, Accessibility 100, SEO 100.
- Playwright: the page renders and every CTA works with (a) WebGL disabled, (b) `prefers-reduced-motion: reduce`, (c) keyboard only.
- The GPU stays idle (no requestAnimationFrame callbacks) while the tab is hidden and while no WebGL section is on screen.
- Every number on the page either has a source link or comes from our API.
- The Bangla page renders with no fallback-font flashes and no clipped conjuncts.
