# Research 03: Competitor landing pages (15 Stape.io competitors)

Reviewed 2026-12-12. Each homepage and pricing page was fetched as text and raw HTML. Hero screenshots were taken of 12 of them. Prices and claims are copied from the sites as they were that day, and they change often, so check them again before quoting any on our own page. Where a site contradicts itself, that is noted.

## 1. Summary matrix

| # | Competitor | Positioning | Hero H1 (verbatim) | Primary CTA | Entry paid price | Free tier | What happens over the limit | Stack and motion |
|---|---|---|---|---|---|---|---|---|
| 1 | **TAGGRS** (NL) | sGTM hosting, EU, ROAS | "Boost your ROAS with Server-side Tracking" | Start free / Talk to us | €22/mo (annual) for 750k requests | 10k requests | **Data stops being forwarded** unless you turn on auto-upgrade | Astro, Tailwind. Hero is an onboarding simulator built in code |
| 2 | **Addingwell** (by Didomi) | sGTM plus consent, enterprise | "The platform built for marketers who can't afford to guess." | Book a demo / Try for free | €90/mo for 2M requests | 100k requests | Billed automatically per 100k (€2.00 to €1.30) | Webflow. Dark navy hero, scroll-driven before/after |
| 3 | **Tagioo** (BD/US) | sGTM for Shopify and WooCommerce | "Your store records the sale. Does your tracking?" | Get started for $3 | $30/mo for 500k events ($3 first month) | 15k events | Not stated | Hand-written HTML. Animated event-flow diagram with a pause button |
| 4 | **PixelFly** (Jashore, BD) | Cheapest sGTM, the "Stape clone" | "Server-Side Tracking for Better Ad Performance" | URL field, then Start free | ৳1,200 (~$10) for 500k events | 15k events | **Tracking pauses** at the quota (warnings at 75% and 90%) | Laravel, Tailwind, Alpine. Light theme, flat, no motion |
| 5 | **Tracklution** (FI) | Proprietary pipeline (not sGTM), premium | "Make tracking your competitive edge" | URL field, then Start free / Request a demo | €39.20/mo (annual) for 50k events | 5k events | €0.0008 per event | Next.js, MUI. Product-UI video loops |
| 6 | **PixelFlow** | No GTM, AI/MCP setup | "Easily Send Conversions to Your Ad Platforms" | Start Free Trial | $21/mo (annual), **unlimited events** | none (7-day trial) | None; priced per site and per platform | Framer. Light theme, video loops |
| 7 | **JENTIS** (AT) | Enterprise, privacy | "Managed Server-Side Tracking Platform" | Book a demo / See how it works | **Hidden** ("Get Price") | none | n/a | Webflow, GSAP. Animated app preview |
| 8 | **Cloudflare Zaraz** | Third-party tool manager | "Cloudflare Zaraz" | Get started | $5 per 1M events after 1M free | 1M events | **Disabled** until the next cycle | Astro. Product page now redirects to the Cloudflare homepage, which suggests it is no longer a priority |
| 9 | **Elevar** (now Audiense) | Shopify, priced per order | "Audiense Online" | Start your trial / Get a demo | $225/mo for 2,000 orders | 100 orders | $0.75 to $0.10 per order | WordPress. Static image. The brand has been folded into Audiense |
| 10 | **Analyzify** | Shopify, setup done for you | "Fix Your Tracking, Trust Your Data" | Shopify App Store / Book a Demo | $109/mo (annual) | none | Move up a tier | Astro. Product mock-UI |
| 11 | **Littledata** | Shopify data layer | "The data layer for Shopify" | Start Free Trial / Book a Demo | $0.35 per order, or $159/mo | 30-day trial | Per order, $0.15 to $0.01 | Next.js, Tailwind. Text-only hero |
| 12 | **Wetracked** | Shopify ads ROAS, loss-framed | "Stop losing 64% of ad spend scaling the wrong ads" | Start 14 day free trial | $49/mo for 500 orders | none (14-day trial) | Not stated | Webflow, GSAP, Lottie. Orbit radar with a live event feed |
| 13 | **Commanders Act** (FR) | Enterprise data platform | "Europe's Leading AI-Ready Data Platform" | Get a demo | **Pricing page is password-protected** | none | n/a | WordPress. Background video |
| 14 | **Tealium** (now Zeta) | Customer data infrastructure | Rotating-word H1 | Get a Demo | None published (/pricing redirects to a 2014 image) | none | n/a | WordPress. Interactive diagram in an iframe, dark theme |
| 15 | **Segment** (Twilio) | CDP and event routing | "Collect customer data anywhere, activate everywhere" | Start for free / Contact sales | from $120/mo | 1,000 visitors | Per 1K visitors | AEM. segment.com now redirects to twilio.com |

## 2. What this means for Trackr

### 2.1 Two direct local rivals already target Bangladesh
- **PixelFly:**
  - Built in Jashore and featured by Grameenphone.
  - Claims 1,600+ brands and has a logo wall of Bangladeshi brands (Bazar, Sunmart, Shopo).
  - Prices in BDT and takes bKash, Nagad and bank transfer. Payment works by uploading a screenshot, and activation can take up to 24 hours.
  - Has a "PixelFly vs Stape" price table, a section on migrating from Stape, TAGGRS or Addingwell in 3 steps, and 12 free tools.
  - Weaknesses:
    - tracking stops at the quota
    - prices on the FAQ and the pricing table don't match
    - payment is manual
    - proof is informal (Facebook, Fiverr), with no G2 profile and no certifications
    - the design is generic.
- **Tagioo:**
  - Has a Bangladesh price page and takes bKash and Nagad, with 3, 6 and 12-month bundles.
  - Uses a fake-urgency countdown, shows no social proof, and lists several features as "coming soon".

**What this means for us:** a Bangladeshi buyer comparing options will see both. We can't beat PixelFly on price. We can beat them on:
- trust and honesty
- **instant, automated local payment**
- reliability at the quota
- a page that feels clearly more premium.

### 2.2 Gaps nobody fills
1. **Real sGTM hosting, self-serve, transparent pricing and a premium-feeling brand, all at once.**
   - The sGTM hosts (TAGGRS, PixelFly, Tagioo) look generic or cheap.
   - The premium-looking sites (Tracklution, PixelFlow, Wetracked) are not sGTM, so GTM-native users are left out.
   - The enterprise sites (JENTIS, Commanders Act, Tealium) hide their prices.
2. **Fair behaviour at the limit.** TAGGRS stops forwarding data, PixelFly pauses tracking, Zaraz switches itself off, and Addingwell and Tracklution bill the overage automatically. Our planned policy (auto-upgrade off, warnings at 80% and 100%, a grace buffer, a soft block at 110%, nothing deleted) is a real point of difference if we say it plainly.
3. **DNS and domain diagnostics.** Every sGTM host has customers stuck on CNAME problems, and nobody shows what each resolver actually returns. Our DNS engine already does this (Cloudflare and Google DoH, wrong-target detection, the Cloudflare orange-cloud proxy, CAA, partial propagation, and a warning when the subdomain name is one ad blockers target).
4. **Honest claims.** Several competitors contradict themselves:
   - Wetracked claims "100% accurate" and the "#1" spot, and says 64% in the H1 but 60% in its meta description.
   - Addingwell says 99.99% on one page and 99.999% on another.
   - Commanders Act says "100+ destinations" and "1200+" on the same page.
   - Analyzify says "8+ years" and "over five years".
   An honest voice, with example data labelled as example data, stands out.

### 2.3 Patterns that work (borrow them)
| Pattern | Where it is seen | How we use it |
|---|---|---|
| A URL or domain field as the hero CTA | PixelFly, Tracklution | "yourstore.com → Start free". Starts sign-up with the domain filled in |
| A hero that shows the product working | TAGGRS (simulator), Tagioo (flow), Wetracked (live feed), JENTIS | Our WebGL Signal Field plus a toggle between "browser only" and "with Trackr" |
| A stats bar with hard numbers | Tracklution ("34.2% recovered · 642M events/day · 16 min median setup") | After launch, use real numbers from our own metering. Before launch, show setup steps timed in minutes |
| A 1-2-3 setup with minutes per step | Commanders Act, Tagioo, PixelFly | Create container, then add CNAME, then paste config |
| Migration from Stape, TAGGRS or PixelFly | PixelFly, Littledata, Tracklution | Same GTM config string, change one CNAME |
| Free tools as lead magnets | PixelFly (12), TAGGRS (tracking score), Analyzify (audit), Wetracked (wasted-spend calculator) | A first-party domain and DNS checker built on our existing engine, plus a calculator for blocked conversions |
| Comparison and alternative pages | Almost everyone (vs Stape, vs TAGGRS) | /compare/stape-alternative and similar, factual and dated |
| An explainer for the billing unit, plus a sizing calculator | TAGGRS ("GA4 events × 3"), Segment (what an MTU is) | A "What's a request?" explainer and a slider from visitors to requests to plan |
| A trust row under the CTA | Tracklution (SOC2/ISO), TAGGRS (EU, ISO) | No card needed · auto-upgrade off · data region · 2FA. Only certifications we actually hold |
| Persona or use-case tabs | Analyzify, TAGGRS, Tracklution | E-commerce, f-commerce/COD, agencies, developers |
| A public status page and changelog | PixelFlow, Addingwell | Footer links, and a "live" dot in the header |

### 2.4 Anti-patterns (avoid them)
- Pricing behind a demo or a password (JENTIS, Commanders Act, Tealium).
- Absolute claims nobody can check ("100% accurate", "#1", "only solution").
- Fake countdown timers (Tagioo).
- Stats rendered as images, which search engines can't read (Addingwell).
- Mega menus built for a company with four product lines (Segment, Tealium).
- Brand churn that buries the product (the Segment redirect, Elevar becoming Audiense).
- Manual payment with a 24-hour activation wait (PixelFly).

### 2.5 Visual and technical landscape
- **Nobody uses real WebGL in the hero.** The most motion anyone has is GSAP (JENTIS, Wetracked) or plain JavaScript (Tagioo, TAGGRS). A tasteful, fast WebGL scene is a real point of difference, but only if it explains the product, never just decorates it.
- **Themes:** most sites are light with one accent colour (orange is overused: TAGGRS, PixelFly, Tracklution, Elevar, Cloudflare). The dark ones are Addingwell's hero, Tagioo's hero, Wetracked and Tealium. Our dark ink with lime (signal) and cyan (server) palette is already distinct. Keep it.
- **Imagery:** mostly product mock-UIs built in code, plus screenshots. Almost no stock photography and almost no illustration.

## 3. Notes per competitor
These are the points worth remembering for each, beyond the matrix.

- **TAGGRS:**
  - Claims "20,000+ agencies and brands", Trustpilot 4.8, ISO 27001 and EU hosting.
  - The hero is a 6-step onboarding simulator labelled "Example figures".
  - Has a free tracking score ("No sign-up needed").
  - Data stops at the limit, there are no refunds, and an account covers one website. The site is in 5 languages.
- **Addingwell:**
  - Shows logos for Decathlon, Accor and Jacquemus, and says "Trusted by 2,000 companies".
  - Leads with consent, through Didomi.
  - Lists add-ons à la carte: an extra container €30/mo, an extra domain €10/mo, an extra region €20/mo.
  - Support response times are tied to the plan.
- **Tagioo:**
  - Has a Shopify app and a WordPress.org plugin that send backend purchase webhooks.
  - Alerts when purchases drop (more than 50% below the 7-day average).
  - Respects reduced-motion settings and lets you pause the animation.
  - Offers WhatsApp support and free setup.
- **PixelFly:**
  - Has a feature for protecting COD orders, which suits Bangladeshi f-commerce.
  - Has an EMQ Enricher and a Custom Loader.
  - Lists server locations in BD, the USA, Canada and the UK.
  - Shows its trade licence in the footer.
  - Has a documentary with 18M+ views.
- **Tracklution:**
  - Hero banner shows an endorsement from Simo Ahava.
  - Has SOC2 Type 2 and ISO 27001, and Meta and Google partner badges.
  - Has an interactive demo and comparison pages (vs sGTM, vs Stape, vs TAGGRS).
- **PixelFlow:**
  - Sets up through an AI agent over MCP and has a "vibe coders" persona.
  - Uses Event Match Quality scores before and after as proof.
  - Shows a status line in the footer.
- **JENTIS:**
  - Uses named-brand statistics ("+49% users in GA4: Vileda", "+28% ROAS: Playmobil").
  - Has an "Essential Mode" for traffic that hasn't consented.
  - Shows badges for ISO 27001, DORA and HIPAA.
- **Zaraz:** at $5 per 1M events it is the price floor, but Cloudflare's docs ([developers.cloudflare.com/zaraz/get-started](https://developers.cloudflare.com/zaraz/get-started/)) recommend proxying the site through Cloudflare, rather than requiring it. That gives us an objection to answer in our FAQ: "Why not Zaraz?"
- **Elevar/Audiense:**
  - Claims a "1-year" visitor identity and "20–25% more conversions".
  - Its FAQ rebuts claims about the price jump from free to paid.
- **Analyzify:** a 20-section page that answers every objection, persona tabs, and a free audit. It also resells Stape setup, at $1,490.
- **Littledata:** case studies with specific numbers ("+78% ROAS", "-72% cost per purchase"), and an attack page on Stape built around setup labour cost.
- **Wetracked:**
  - The hero is a radar animation with a live purchase feed.
  - Has a wasted-ad-spend calculator.
  - Shows a table of accuracy rising from day 1 to day 7.
  - Mentions "fingerprint" tracking, which is a GDPR risk we can contrast with our first-party approach.
- **Commanders Act:**
  - Gives setup times per step ("10 min, then 2 min, then 5 min per destination").
  - States that its data centres are in the EU.
- **Tealium:**
  - Tells the story as stages, "Receive, Validate, Route" and "Arrives, Checked, Enriched, Consent, Routed". This maps cleanly onto sGTM.
  - Groups its products by verb.
- **Segment:**
  - Puts "No credit card required" right under the CTA.
  - Has a pricing FAQ that explains its billing unit.
  - Shows throughput and uptime stats.
