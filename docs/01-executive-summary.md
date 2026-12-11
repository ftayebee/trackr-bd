# Document 1: Executive Summary
Stape.io functional audit and ironflue.com domain setup, 2026-12-10.

## What was done
- **Public research:** about 120 public Stape pages read; see [research/01](research/01-stape-public-research.md).
- **Hands-on dashboard audit:** done in a new Stape account on the Free plan; see [research/02](research/02-stape-dashboard-observations.md).
- **Test container:** `uiofxatw` created (US West / Oregon, Free). The plan's auto-upgrade switch, which was on by default, was turned **off**.
- **Setup Wizard:** run through to template generation. The web and server GTM templates were downloaded and analysed; nothing was imported.
- **Tracking subdomain:** `track.ironflue.com` was registered in Stape. After approval, **one** DNS record was added in Hostinger: `CNAME track → usw.stape.io`. The record resolved worldwide in under a minute. The website, `www`, mail and every other existing record were re-checked and are unchanged. See [Document 3](03-domain-configuration-report.md).
- **GTM and verification:** with approval, created GTM account "Ironflue" with server container GTM-M7SCWQL3 (unpublished) and attached it to Stape manually. The domain verified within 2 minutes.
- **Live connection (approved, 12:55–13:29 UTC):** ironflue.com was connected to the tracking server. A new GA4 property (G-26JLT5CM0J) and a web GTM container (GTM-M4C58TS8) were created, the Stape templates were imported and published in both containers, and the Stape WordPress plugin was installed. A GA4 double page_view was found and fixed. See [Document 4 §7](04-tracking-architecture-report.md) and change rows 10–15.
- **Documents:** the seven deliverables, a change log ([CHANGELOG-AUDIT.md](CHANGELOG-AUDIT.md)) and an evidence folder.

## Current state (2026-12-10, 13:30 UTC)
- **Domain:** `https://track.ironflue.com` is **live**, with a valid Let's Encrypt certificate (issuer YE1, expires 2027-03-10). `/healthy` returns `ok`.
- **What unblocked it:** Stape would not verify the domain until the container had a GTM config, even though DNS had been correct for 25 minutes.
- **GTM container:** a new GTM account "Ironflue" with server container GTM-M7SCWQL3 was created, with your approval, and attached to Stape. Within 2 minutes the container was Running, the domain verified and the certificate issued.
- **Synthetic test passed:** after publishing the server container with approval (Version 2: default GA4 client, **no tags**, at 12:42 UTC), synthetic GA4 hits with a fake ID (`G-SYNTHETIC0`) returned **200**. The server also set a first-party `FPID` cookie (`Domain=ironflue.com`, 2 years, HttpOnly).
- **Live tracking (supersedes the isolation note from 12:40):** ironflue.com now sends real visitor data. GA4 page views (one per load, verified) go through `track.ironflue.com` to G-26JLT5CM0J. Meta pixel 1019020504036557 fires in the browser, and Stape's `/data` endpoint feeds the Meta Conversions API tags on the server.
- **Meta CAPI (VERIFIED 2026-12-11):** Meta accepts server PageView events (HTTP 200, events_received 1), using the same event_id as the browser pixel. Meta's deduplication itself can only be confirmed inside Events Manager, which needs your Meta login.
- **Capacity risk (VERIFIED 2026-12-11):** the Stape container is on Free with auto-upgrade OFF. Stape **disables a Free container immediately** once it passes 10,000 requests in a month. A page load costs about 7 requests, so tracking stops after roughly 1,400–2,500 page views a month. The counter was at 542 on 2026-12-11 09:35 UTC. **Decided 2026-12-11: stay on Free** and accept the stop. Auto-upgrade stays off. To recover after a stop, the container must be upgraded (Pro: $20/mo, or $16.67/mo billed annually, for 500k requests), because Free cannot be re-enabled for it.
- **Not verified:** WooCommerce funnel events (view_item, add_to_cart, purchase). They were not exercised, to avoid touching real carts or orders.

## Key findings about Stape
1. **Hosting:** Stape runs on Google Cloud. Each region has one shared address (`usw.stape.io` → 104.198.8.50). A **Traefik** edge routes requests by hostname and terminates TLS. Built-in URLs use a regional wildcard Let's Encrypt certificate. (VERIFIED)
2. **Value added:**
   - Where Stape adds value over plain hosting is the edge layer: 22 "Power-Ups" (Custom Loader, Cookie Keeper, GEO and device headers, bot detection, and more).
   - Onboarding: a Setup Wizard that scans the site and generates pre-wired GTM templates, plus CMS plugins.
   - Paid observability: logs from Pro, monitoring from Business.
3. **Prices:**

   | Plan | Requests per month | Monthly price |
   |---|---|---|
   | Free | 10k | $0 |
   | Pro | 500k | $20 |
   | Business | 5M | $100 |
   | Enterprise | 20M | $200 |
   | Enterprise+ | 50M | $300 |

   The price per million requests falls from $40 to $6. Annual billing is 20% cheaper.
4. **Tracking design:**
   - Stape's own Data Tag and Data Client, which post to `/data`.
   - A GA4 client that sets a server-managed FPID cookie.
   - Server-side vendor tags (Meta CAPI and others).
   - Browser and server events share one event ID so platforms can deduplicate.
5. **Weaknesses to exploit:**
   - Auto-upgrade is on by default.
   - Alerts are email-only and Business-only.
   - "Verifying" never says what is wrong.
   - A domain can be added before the container has a config, and then fails to verify.
   - Shared access has no granular roles.
   - A Free container that goes over its limit is disabled for good.

## Recommendation for our platform
- **Stack:**
  - **Laravel + Filament** as the control plane: accounts, billing, provisioning.
  - **Nuxt 3** for the dashboard.
  - **PostgreSQL + Redis.**
  - **Nomad**-scheduled Docker sGTM containers on VPS nodes.
- **Gateway:** a **small Go tracking gateway** built on certmagic for on-demand TLS. It handles routing, metering, Power-Ups and logs, so **Laravel never handles tracking requests**.
- **Observability:** Prometheus, Grafana and Loki for operations; ClickHouse for customer logs and usage.
- **Roadmap:** 10 phases, a private beta in about week 18 and public launch in about week 26, with a team of three engineers. See [Document 6](06-development-roadmap.md).

## Decisions needed from you
1. **Experiment resources:** *decided 2026-12-10: keep.* These stay in place:
   - Stape container `uiofxatw` (Free)
   - the `track` CNAME
   - GTM account "Ironflue" / GTM-M7SCWQL3

   Rollback steps remain in the change log.
2. **Live tracking:** *approved and done 2026-12-10.* ironflue.com now loads web GTM GTM-M4C58TS8 first-party from track.ironflue.com through the Stape WordPress plugin. GA4 G-26JLT5CM0J and Meta pixel 1019020504036557 go through server container GTM-M7SCWQL3. A GA4 double page_view caused by the auto-created Google tag container GTM-THWW3N9N was **fixed and verified at 13:28–13:29 UTC** (Document 4 §7.3). Still to verify: Meta CAPI receipt/dedup in Events Manager, and WooCommerce funnel events.
3. **Pricing and positioning** for our plans, before Phase 4.

## Document index
| # | Document |
|---|---|
| 1 | Executive Summary (this file) |
| 2 | [Functional Audit](02-functional-audit.md): inventory, workflows, plans, integration table, monitoring matrix, P0–P3 parity matrix |
| 3 | [Domain Configuration Report](03-domain-configuration-report.md) |
| 4 | [Tracking Architecture Report](04-tracking-architecture-report.md) (Mermaid) |
| 5 | [SaaS Technical Architecture](05-saas-technical-architecture.md) |
| 6 | [Development Roadmap](06-development-roadmap.md) |
| 7 | [Unknowns / Research Gaps](07-unknowns-research-gaps.md) |
