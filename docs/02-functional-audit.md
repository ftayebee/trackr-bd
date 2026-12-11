# Document 2: Stape.io Functional Audit

- **Audit date:** 2026-12-10
- **Account:** a new Stape Global account (Free plan, no billing details) and a test container `uiofxatw` (US West / Oregon).
- **Evidence:**
  - [research/02-stape-dashboard-observations.md](research/02-stape-dashboard-observations.md): hands-on dashboard observations
  - [research/01-stape-public-research.md](research/01-stape-public-research.md): ~120 public pages, cited `[S#]`
  - [03-domain-configuration-report.md](03-domain-configuration-report.md): DNS and TLS tests
  - [evidence/](evidence/): Setup Wizard template ZIP and summaries

**Status legend**

| Status | Meaning |
|---|---|
| **VERIFIED** | Seen in the dashboard or measured (curl, DNS, TLS) during this audit |
| **DOCUMENTED** | Stated in Stape's helpdesk or documentation |
| **INFERRED** | Concluded from indirect evidence; reasoning given |
| **UNKNOWN** | Not found |

---

## 1. Product map

Stape sells four product lines from one dashboard (`app.stape.io`: Dashboard, sGTM, Gateways, Billing). All VERIFIED.

| Product line | What it is | Billing unit |
|---|---|---|
| **sGTM hosting** | Managed Google Tag Manager server containers, with "Power-Ups" added at the edge | Per container, by requests per month |
| **Gateways** | Single-purpose hosted forwarders that need no GTM: Meta Conversions API Gateway, Meta Signals Gateway, Stape Gateway (Google tag gateway), Snapchat CAPI Gateway; TikTok is DOCUMENTED | Per pixel or domain (Signals: per event) |
| **Apps and connections** | CMS plugins (12), CRM connectors (8), OAuth connections (Google, Meta, Microsoft) | Included |
| **Services** | Stape Care (paid setup and maintenance), Setup Wizard, Tracking Checker, AI agent, MCP server | Quote, or included |

---

## 2. Feature inventory

Complexity estimates how hard each feature is to replicate in our own platform: L (low), M (medium), H (high).

### 2.1 Containers and infrastructure

| # | Feature | What Stape does | Min plan | Status | Replication complexity |
|---|---|---|---|---|---|
| 1 | Container creation (manual) | Name (required), GTM config by Google OAuth or pasted config string, location (15 regions or Global multi-zone). "Location can not be changed later." | Free | VERIFIED | M (provisioning orchestration) |
| 2 | Container creation (Setup Wizard) | Choosing a region and clicking **Next creates the container immediately** (`POST /api/v2/containers`), then a server-side wizard session (`/api/v3/.../setup-assistant/session/transition`) | Free | VERIFIED | M |
| 3 | Container status lifecycle | Created → "Waiting for config" → Running (DOCUMENTED) → Paused or Disabled on limits | Free | VERIFIED (first state) / DOCUMENTED | M |
| 4 | Regions | 15 Global regions (they map to Google Cloud regions) plus 4 EU regions on Scaleway | Free | VERIFIED (15) / DOCUMENTED (EU) | H (multi-region fleet) |
| 5 | Global multi-zone | Routes requests to the nearest zone by IP | Business | VERIFIED (plan gate) / DOCUMENTED | H (anycast or GeoDNS) |
| 6 | Built-in URL | `https://{8-char-id}.{region}.stape.io` on a shared regional ingress (`usw.stape.io` → 104.198.8.50, GCP) with a regional wildcard Let's Encrypt certificate | Free | VERIFIED | L |
| 7 | Edge router | Built on Traefik: an unknown SNI is served `CN=TRAEFIK DEFAULT CERT`, and unknown hosts or paths get Traefik's `404 page not found` | n/a | VERIFIED | M |
| 8 | Autoscaling, 3 or 5 servers per container | "3 cloud servers" on Pro, 5 on Business; scales CPU and memory automatically | Pro+ | DOCUMENTED / mechanics MARKETING | H |
| 9 | Container API key | A key per container (hidden, "Show") used by CMS and CRM apps | Free | VERIFIED | L |
| 10 | Request counting and limits | Counter "0 (0%) of 10,000 requests"; Free is "immediately disabled" over the limit; paid plans pause at 110%, and Business and higher get a 30-day grace period | Free | VERIFIED (Free text) / DOCUMENTED (rest) | M |
| 11 | Auto-upgrade | "Upgrade container to the next tier automatically" is **ON by default** in the plan dialog. With it on, even the Free plan sends you to a billing page | All | VERIFIED | M |

### 2.2 Domains and delivery

| # | Feature | What Stape does | Min plan | Status | Complexity |
|---|---|---|---|---|---|
| 12 | Custom subdomain | Default is a CNAME to `{region}.stape.io`; A/AAAA alternative uses the regional IPs. Verification is asynchronous: "Verifying", "up to 72 hours" | Free (1 domain) | VERIFIED | M |
| 13 | DNS connection by Entri | Automatic DNS-provider login that writes the records for you | Free | VERIFIED (option) | M (third-party SaaS) |
| 14 | Subdomain naming guidance | Warns against ad / gtm / stgm / tracking / analytics / metrics / stape / gtag | Free | VERIFIED | L |
| 15 | CDN modes | Disabled; Stape Global CDN (Cloudflare); Own CDN (proxied through your own CDN, needs an `X-From-Cdn: cf-stape` header) | Free | VERIFIED (options) / DOCUMENTED (details) | M |
| 16 | Same-origin serving | Tagging served on `example.com/path` through Worker, Nginx or similar recipes | Any | DOCUMENTED | M (docs plus proxy rules) |
| 17 | Multi-Domains | 20 domains (Business), 50 (Enterprise) | Business | VERIFIED (gate) / DOCUMENTED | L once #12 exists |
| 18 | TLS issuance | Stape issues certificates itself (Let's Encrypt and others) once DNS is verified; Own CDN requires your own certificate. Until issuance the edge serves the Traefik default certificate | Free | VERIFIED (pre-issuance state) / DOCUMENTED | M |
| 19 | Tracking Score | Monthly scan of the domain: Analytics, Page speed, Ads, Cookie lifetime | Pro | VERIFIED (gate) | M |

### 2.3 Power-Ups (22, VERIFIED in the catalogue)

All of these run at Stape's edge, in front of or beside sGTM, mostly by adding request headers. This is Stape's main value added over plain Google Cloud hosting.

| Group | Power-Up (min plan) | Mechanism (DOCUMENTED) | Complexity |
|---|---|---|---|
| Recovery | Custom Loader (Free) | Serves gtm.js / gtag.js from the custom domain on encoded paths, to resist ad blockers | M |
| | Cookie Keeper (Pro / Business) | A master ID cookie restores expired marketing cookies, working around Safari ITP | M |
| | Click ID Restorer (Free) | Restores gclid / msclkid stripped by private browsing | M |
| | Bot Detection (Pro) | `X-Device-Bot-Score` header (0–100); optional 403 | M–H (needs a model) |
| | Ad Blocker Info (Pro) | `X-User-Adblocker` header | L |
| | AI Traffic Detection (Pro) | `X-User-AI` headers | L |
| Enrichment | GEO Headers (Free) | `X-GEO-*` from MaxMind GeoLite2 | L |
| | User Agent Info (Free) | `X-Device-*` headers | L |
| | User ID (Free) | Hashed fingerprint in an `X-Stape-User-Id` header | L |
| | Enricher (Pro) | Stores user data and enriches later events | M |
| | POAS Data Feed (Pro) | Margin feed lookup, so profit is sent instead of revenue | M |
| | XML to JSON (Business) | Converts webhook payloads | L |
| Privacy | Anonymizer (Free) | Strips IP and identifiers from GA4 hits | L |
| | Open Container for Bot Index (Free) | Lifts the default block on crawlers | L |
| | Request Delay (Business) | `/stape/delay/{min}/` queue | M (delayed job queue) |
| | Block Request by IP (Business) | Up to 30 IPs | L |
| Infrastructure | Multi-Domains (Business) | See #17 | L |
| | sGTM Preview header (Free) | `X-Gtm-Server-Preview` for server-to-server debugging | L |
| | Google Service Account (Free) | Upload a GCP service-account JSON | L |
| | Dedicated IP (Custom) | Static egress IP | M |
| | File Proxy (Business) | Serves third-party files from your domain | L |
| | Schedule (Business) | Cron-style HTTP calls into sGTM | L |

### 2.4 Observability

| # | Feature | Min plan | Status |
|---|---|---|---|
| 20 | Requests Analytics: recovered requests, clients, bots, consent, browsers | Free (switch off by default) | VERIFIED (tab) / DOCUMENTED |
| 21 | Logs: incoming and outgoing, 8 filters (date, status, label, event type, event name, client, URL, subdomain), JSON detail, CSV | Pro (3 days), Business (10 days) | VERIFIED (UI, gated) / DOCUMENTED |
| 22 | Log export to S3 / GCS | Enterprise | DOCUMENTED |
| 23 | Monitoring dashboard and alerts (email only, 5/10/20 rules) | Business | VERIFIED (tab) / DOCUMENTED |
| 24 | Usage statistics by client type and domain, plus a forecast email | Free | VERIFIED (Subscription tab) / DOCUMENTED |

### 2.5 Data and integrations

| # | Feature | Min plan | Status |
|---|---|---|---|
| 25 | Data Store: NoSQL collections with TTL and a REST API | Pro | VERIFIED (tab) / DOCUMENTED |
| 26 | Connections (OAuth): Google Data Manager, Sheets, Meta Custom Audiences, Microsoft Ads | Pro | VERIFIED (list) / DOCUMENTED |
| 27 | CMS apps (12) and CRM apps (8) | Free | VERIFIED (list) |
| 28 | Built-in CMP (Beta): TCF and Consent Mode v2 | Free (1) | VERIFIED (tab) / DOCUMENTED |
| 29 | Setup Wizard templates: generates web and server GTM JSON (see §5) | Free | VERIFIED |
| 30 | Template gallery: stape-io GitHub templates for ~30 platforms | Free | DOCUMENTED / VERIFIED (template IDs in the ZIP) |

### 2.6 Account, billing and API

| # | Feature | Status |
|---|---|---|
| 31 | Multi-account switcher, "Add account" (agency model) | VERIFIED |
| 32 | Shared access: share all products or selected ones, with an optional billing permission | VERIFIED |
| 33 | Security: 2FA (TOTP), passkey, SSO (on request, via WorkOS), activity history | VERIFIED / DOCUMENTED (WorkOS) |
| 34 | API keys: named, at most 10 | VERIFIED |
| 35 | Billing: invoices, an extra invoice email, a **payment link** so a client can pay without owning the account | VERIFIED |
| 36 | Public REST API v2 (Global and EU hosts), Swagger docs, `X-ACCOUNT-ID` for agencies | DOCUMENTED |
| 37 | Internal API v2 / v3 with the envelope `{"body":…,"error":{"code","message"}}` | VERIFIED (network) |
| 38 | MCP server and in-app AI agent | DOCUMENTED |
| 39 | Partner program (up to 40% recurring) | DOCUMENTED |

---

## 3. Workflow audit (VERIFIED step by step)

### 3.1 Setup Wizard

```mermaid
flowchart LR
  A[Pick region] -->|Next creates container| B[Scan website: CMS detection]
  B --> C{Scenario}
  C -->|Migrate, Beta| C1[Scan web GTM]
  C -->|From scratch| D{Delivery}
  D -->|Google OAuth| D1[Stape writes GTM]
  D -->|Manual| E[Pick destinations, 12]
  E --> F[Platform IDs or set up later]
  F --> G[Tagging URL, default id.rootdomain]
  G --> H[Consent banner?]
  H --> I[Download ZIP, required]
  I --> J[Verify subdomain]
  J --> K[Connect platform]
```

Findings:
- **Side effect:** the container is created at step 1, before the user has committed to anything.
- **Default tagging URL:** suggested as `{containerId}.{rootDomain}`, which is a random-looking subdomain and follows Stape's own guidance.
- **Required download:** Next stays blocked until the ZIP is downloaded.
- **CMS scan:** detected WooCommerce on ironflue.com from a read-only fetch of the homepage.

### 3.2 Custom domain
1. Clicking "Add new" first opens a **plan picker**, even on Free.
2. Auto-upgrade is ON by default, and with it on, choosing the Free plan leads to a billing-country form. Turning it OFF lets Free continue without billing details.
3. The drawer asks for the subdomain name, CDN mode, A-record option (advanced) and connection method (Entri or Manual).
4. Stape generates the records (`example-domain-records` endpoint) and then shows the domain as **Verifying** with an asynchronous checker.
5. After the CNAME was added at 12:12 UTC, DNS resolved worldwide within a minute. Stape kept showing "Verifying" until a GTM server config was saved at about 12:37. The container was then Running and the domain verified with a Let's Encrypt certificate by 12:39 (Document 3 §7).

### 3.3 Plan and upsell mechanics (VERIFIED)
- Upsell points:
  - Free counter "1/1 for Free" with an "Upgrade to add another domain" button.
  - Score is gated to Pro.
  - Logs and Monitoring tabs are visible but show a "not available" notice.
  - Global multi-zone shows an inline error naming Business.
- **Auto-upgrade is on by default:** a dark pattern worth noting, and the reverse of what we should do.
- **Free over-limit policy:** the container is disabled, not paused, and "the free subscription plan will no longer be available for that container".

---

## 4. Plans and limits

### 4.1 Plans (VERIFIED, monthly USD)

| Plan | Requests per month | Monthly price | Annual price per month (DOCUMENTED) | Domains | Logs |
|---|---|---|---|---|---|
| Free | 10k | $0 | $0 | 1 | none |
| Pro | 500k | $20 | $17 | 1 | 3 days |
| Pro+ | 2M | $50 | $41.67 (VERIFIED, dashboard) | 1 | 3 days |
| Business | 5M | $100 | $83 | 20 | 10 days |
| Business+ | 10M | $150 | $125 (VERIFIED, dashboard) | 20 | 10 days |
| Enterprise | 20M | $200 | $167 | 50 | 10 days plus export |
| Enterprise+ | 50M | $300 | $250 (VERIFIED, dashboard) | 50 | 10 days plus export |
| Custom | more | sales | sales | custom | custom |

Re-checked 2026-12-11 on stape.io/price (DOCUMENTED): the page advertises "Annual 20% off", but the annual figures are 15–17% below monthly ($17 vs $20, $83 vs $100, $167 vs $200). The dashboard plan picker (VERIFIED) shows the real rule: annual = 10 × monthly ("two months free", 16.7% off). On Free, going over 10,000 requests in a month **disables the container immediately** and the Free plan is no longer available for it (Subscription tab text, VERIFIED).

### 4.2 Implied unit economics
- **Price per million requests** falls with volume:

  | Plan | Price per 1M requests |
  |---|---|
  | Pro | $40 |
  | Pro+ | $25 |
  | Business | $20 |
  | Business+ | $15 |
  | Enterprise | $10 |
  | Enterprise+ | $6 |

- **Where we can compete:** the gap to raw Google Cloud cost is largest at small volumes. Three servers per container on Pro hosting 500k requests is heavily over-provisioned, so Stape is pricing convenience rather than compute (INFERRED).

---

## 5. What the generated setup reveals (VERIFIED from the template ZIP)

**Web container (26 tags):**
- **GA4:** a Google tag plus event tags.
- **Stape Data Tag:** loads `stapecdn.com/dtag/v8.js` and POSTs to `https://track.ironflue.com/data`.
- **Meta Pixel:** the "Facebook Pixel by Stape" tag with `eventId={{Unique Event ID}}`.
- **Triggers:** dataLayer events from the WooCommerce plugin, suffixed `_stape`.
- **Enhanced Conversions:** `user_data.*` variables.

**Server container (8 tags):**
- **Clients:** the Data Client (generates the client ID and extends cookie lifetime) and the GA4 client (`gaaw_client`, server-managed FPID cookie).
- **Tags:** a GA4 tag and 7 Meta CAPI tags (`stape-io/facebook-tag`: pixel and token constants, `actionSource=website`, generates fbp, hashes user data).

**Conclusions:**
- **Stape's tracking plan is opinionated:**
  - Its own collector protocol: the Data Tag and Data Client, which use `/data`.
  - A GA4 path.
  - Per-platform server tags.
  - Event IDs shared between browser and server so platforms can deduplicate.
- **Replication:** an equivalent platform needs a stable **collector endpoint, a client SDK and a tag template library**, or it must stay fully compatible with GTM and reuse these open-source templates (Apache-2.0 on GitHub; licence INFERRED from the repositories, so check before reuse).

---

## 6. Integration table

Columns:
- **Platform:** the advertising or analytics destination.
- **Stape path:** how Stape gets data there (an sGTM tag, a Gateway or a Connection).
- **Credentials:** what the user must supply.
- **IDs:** the account or pixel identifiers needed.
- **Deduplication:** how browser and server events are matched.
- **Testing:** how a setup is checked.
- **Status:** our evidence level (legend at the top).

| Platform | Stape path | Credentials | IDs | Deduplication | Testing | Status |
|---|---|---|---|---|---|---|
| **Meta: Conversions API** | sGTM tag `stape-io/facebook-tag`; Gateway (CAPIG); Signals Gateway; Connection (Custom Audiences) | CAPI access token, or Meta OAuth for the gateway | Pixel / Dataset ID; Business ID (gateway) | Same `event_id` on the browser pixel and the server tag (Unique Event ID variable) | Meta Test Events "test code"; EMQ ≥ 6 | VERIFIED (template) / DOCUMENTED |
| **Google: GA4** | GA4 client + `sgtmgaaw` tag; Stape Gateway | none | Measurement ID | n/a | GTM server Preview, DebugView | VERIFIED (template) / DOCUMENTED |
| **Google: Ads conversions + Enhanced Conversions** | sGTM Ads tag + Conversion Linker; user_data variables | none | Conversion ID and label | Not supported; use browser *or* server | Preview; FPGCLAW cookie | DOCUMENTED |
| **Google: Ads offline / Customer Match** | Connection (Data Manager API, Stape-managed OAuth) | Google sign-in | UNKNOWN | UNKNOWN | UNKNOWN | DOCUMENTED (thin) |
| **TikTok: Events API** | sGTM `stape-io/tiktok-tag`; TikTok Gateway | Access token | Pixel ID | `event_id` in browser and server | TikTok Test Events "TEST" code | DOCUMENTED |
| **Snapchat: CAPI** | sGTM tag; Snapchat Gateway (VERIFIED in the create menu) | CAPI token | Snap Pixel ID | `event_id` | Test Mode / VerifySetUp | DOCUMENTED |
| **Pinterest: CAPI** | sGTM `stape-io/pinterest-tag` | API token | Advertiser ID (differs from the Tag ID) | event ID; method not described | Test Mode | DOCUMENTED |
| **Microsoft: UET CAPI** | sGTM UET CAPI tag | UET CAPI token | UET Tag ID (optional customer ID) | `event_id` | Preview | DOCUMENTED |
| **Microsoft: Ads offline** | Connection (OAuth) | Microsoft sign-in | UNKNOWN | n/a | Preview 200; delay ≥ 6 h | DOCUMENTED |
| **LinkedIn: CAPI** | sGTM `stape-io/linkedin-tag`; LinkedIn-sponsored free container | Access token | Conversion ID | Shared event ID; the browser event wins | UNKNOWN | DOCUMENTED |
| **Others** | Wizard destinations: Awin, Klaviyo, OpenAI, Reddit. Gallery: Viant, RTB House, Yotpo, Tapfiliate, Adform, and more | per platform | per platform | per platform | per platform | VERIFIED (list) / DOCUMENTED |

No events were sent to any real advertising account during this audit, as the brief required.

---

## 7. Monitoring matrix

| Capability | Stape | Plan | Channel | Status | Target for our platform |
|---|---|---|---|---|---|
| Container up/down | Status page (URL UNKNOWN); container badge | all | UI | DOCUMENTED | P0: health probe per container, status page |
| Domain verification / SSL state | "Verifying" badge and email result | all | UI, email | VERIFIED / DOCUMENTED | P0: state machine with reasons (DNS mismatch, CAA, ACME error) |
| Certificate expiry | Not exposed | n/a | n/a | UNKNOWN | P1: expiry alert at 14 days |
| Request volume and quota | Counter, forecast email | all | UI, email | VERIFIED / DOCUMENTED | P0: real-time counter; alerts at 80/100/110% |
| Incoming request log | 8 filters, JSON, CSV | Pro+ | UI | VERIFIED (gate) | P1: 3-day logs on paid plans |
| Outgoing (vendor) request log | Status per platform | Pro+ | UI | DOCUMENTED | P1: per-vendor success rate |
| Vendor success-rate dashboard | 2xx rate by platform and event | Business | UI | DOCUMENTED | P1 |
| Alert rules | Count above/below N per platform, event or status | Business | Email only (≤ 10) | DOCUMENTED | P2: email + Slack + webhook (Stape gap) |
| Ready-made alerts | "No requests 1h", "No purchases 24h" | Business | Email | DOCUMENTED | P1: default on |
| Ad-block / ITP recovery stats | Requests Analytics | Free | UI | VERIFIED (tab) | P2 |
| Log export | S3 / GCS | Enterprise | Bucket | DOCUMENTED | P3 |
| Bot share | Bot Detection header + analytics | Pro | header, UI | DOCUMENTED | P2 |

---

## 8. Feature parity matrix

| Priority | Meaning |
|---|---|
| **P0** | Needed for launch and the first paying customer |
| **P1** | Needed to compete at Stape Pro |
| **P2** | Needed to compete at Business |
| **P3** | Enterprise or differentiators |

The Phase column refers to Document 6.

| Feature | Stape | Priority | Phase | Notes |
|---|---|---|---|---|
| Account sign-up, login, 2FA | ✔ | P0 | 1 | Laravel + Filament |
| Workspaces / multi-account | ✔ | P1 | 1 | Agencies are the core buyers |
| Container CRUD with GTM config string | ✔ | P0 | 2 | Manual paste first |
| sGTM runtime (Google image) per container | ✔ | P0 | 2 | Docker on the VPS fleet |
| Built-in URL `{id}.{region}.ourdomain` | ✔ | P0 | 2 | Wildcard certificate by DNS-01 |
| Custom subdomain (CNAME) + automatic TLS | ✔ | P0 | 3 | Traefik ACME HTTP-01 or TLS-ALPN-01 |
| Domain verification state machine | ✔ | P0 | 3 | Must say *why* it is pending |
| Request metering + plan limits | ✔ | P0 | 4 | At the gateway, not in Laravel |
| Billing (Stripe / Paddle), Free + 2 paid tiers | ✔ | P0 | 4 | Auto-upgrade **off by default** |
| Health checks + container status | ✔ | P0 | 5 | |
| `/healthy` endpoint | ✔ | P0 | 2 | |
| Custom Loader (first-party gtm.js) | ✔ | P1 | 6 | Main ad-block feature |
| GEO / User-Agent / User ID headers | ✔ | P1 | 6 | Cheap at the gateway |
| Anonymizer | ✔ | P1 | 6 | |
| Click ID Restorer | ✔ | P1 | 6 | |
| Cookie Keeper | ✔ | P1 | 6 | |
| Logs: incoming and outgoing, 3 days | ✔ | P1 | 5 | ClickHouse or Loki |
| Usage dashboard + forecast | ✔ | P1 | 5 | |
| Setup Wizard (template generation) | ✔ | P1 | 7 | Reuse open-source templates |
| CMS plugin: WordPress / WooCommerce | ✔ | P1 | 7 | Matches the first target market |
| Meta CAPI / GA4 / TikTok templates and docs | ✔ | P1 | 7 | |
| API keys + public REST API | ✔ | P1 | 8 | |
| Shared access / team roles | ✔ | P1 | 8 | Stape has no granular roles (gap) |
| Monitoring alerts (email + Slack + webhook) | email only | P2 | 5 | Differentiator |
| Multi-domain per container | ✔ | P2 | 3 | |
| Bot detection | ✔ | P2 | 6 | |
| Stape-like CDN mode / same-origin guides | ✔ | P2 | 6 | |
| Data Store (KV) | ✔ | P2 | 8 | Redis-backed |
| Meta CAPI Gateway (no GTM) | ✔ | P2 | 9 | Separate product line |
| Request Delay / Schedule / File Proxy | ✔ | P2 | 8 | |
| Multi-region and Global multi-zone | ✔ | P3 | 10 | GeoDNS |
| Log export S3 / BigQuery | ✔ | P3 | 10 | |
| SSO, dedicated IP, private cluster | ✔ | P3 | 10 | |
| Built-in CMP | Beta | P3 | 10 | Partner instead |
| Entri automatic DNS | ✔ | P3 | 9 | Or Cloudflare / Hostinger API OAuth |
| AI agent / MCP | ✔ | P3 | 10 | |
| Payment link for clients | ✔ | P2 | 4 | Cheap, valued by agencies |

---

## 9. Gaps and weaknesses found in Stape (opportunities)

1. **Auto-upgrade is on by default** and is tied to adding a domain on Free, which creates friction and trust issues. VERIFIED.
2. **Alerts are email-only and Business-only.** Slack and webhook are not documented. DOCUMENTED.
3. **Little help when verification is pending:** the UI says "Verifying…" with a help link but gives no specific reason (no DNS-observed value, no ACME error). VERIFIED.
4. **The domain can be added before the container has a GTM config, but it will not verify until one is added.** The UI gives no hint of this. Correct DNS sat "Verifying" for 25 minutes, then verified about 2 minutes after the config was saved. This is a poor first-run experience, and the Setup Wizard's manual path leads straight into it. VERIFIED.
5. **No granular roles:** shared access gives "full rights". VERIFIED.
6. **Pricing pages contradict each other:** support times, gateway prices, SSO plan, SLA credits. DOCUMENTED.
7. **Free over the limit is a hard disable**, with Free permanently lost for that container. VERIFIED.
