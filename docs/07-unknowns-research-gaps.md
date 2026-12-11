# Document 7: Unknowns and Research Gaps

Each item lists what is unknown, why it matters, and how to close it. Status is UNKNOWN unless marked otherwise.

## A. Still open from the ironflue.com experiment

| # | Unknown | Why it matters | How to close |
|---|---|---|---|
| A1 | ~~Will the domain verify without a GTM config?~~ **RESOLVED (VERIFIED): no.** It stayed "Verifying" 12:12–12:37 UTC with correct DNS, then verified about 2 minutes after the config was saved | — | Closed |
| A2 | Certificate issuer: **RESOLVED**, Let's Encrypt YE1, per-domain, 90 days. ACME challenge type is still UNKNOWN (HTTP-01 or TLS-ALPN-01 both fit) | Our TLS design (Doc 5 §5) | Certificate Transparency lookup (crt.sh) shows timing only; the challenge type is not observable externally |
| A3 | Endpoint responses: **RESOLVED** (Doc 3 §7.7–7.8). Published GA4 client → 200 | — | Closed |
| A4 | Cookies: **RESOLVED (VERIFIED 2026-12-11)**. GA4 client sets `FPID` (Domain=ironflue.com, 2y, Secure, HttpOnly, no SameSite). Data Client sets **`_dcid`** (Domain=ironflue.com, Max-Age 63072000 = 2y, Path=/, **SameSite=Lax, Secure, not HttpOnly**, format `dcid.1.<timestamp>.<random>`); `/data` answers 200 `image/gif` with credentialed CORS for `https://ironflue.com`. Probe used event `audit_cookie_probe`, which matches no server trigger, so nothing reached a vendor. Still open: Cookie Keeper behaviour, which needs a paid Power-Up | ITP and cookie-lifetime design | Cookie Keeper only with a paid plan |
| A5 | Request counting: not real-time (VERIFIED). Counter: 220 → **542 of 10,000** by 2026-12-11 09:35 UTC, now mostly real visitor traffic. **Requests Analytics is off by default** (opt-in; Stape recommends Custom Loader with it) and Logs are paid, so a per-request breakdown is not visible on Free. A page load sends **about 7 requests** to the tracking host (`/gtm.js`, `/gtag/js`, `/g/collect` ×2, `/data`, the service-worker `sw.js` and `sw_iframe.html`; VERIFIED). So 10k requests is roughly **1,400–2,500 page views a month**, depending on caching (INFERRED). Which of these Stape counts is **still UNKNOWN** | Metering fairness and pricing | Turn on Requests Analytics (a change to the live container, needs approval), or ask Stape |
| A6 | Whether Stape emails the verification result, and its wording | Notification design | Check the Stape account inbox (user) |

## B. Stape infrastructure

| # | Unknown | Evidence so far | How to close |
|---|---|---|---|
| B1 | Orchestrator (GKE? VMs?) and per-container isolation model | GCP addresses and a Traefik edge (VERIFIED); "3/5 servers" (DOCUMENTED) | Not observable without access; keep as INFERRED |
| B2 | Meaning of the `cusw` / `lusw` wildcard SANs in the regional certificate | Seen in the certificate (VERIFIED) | Hypothesis: CDN (`c`) and loader (`l`) hostnames. Check by enabling Global CDN on a test domain (Free allows it) |
| B3 | Where Power-Ups run (Traefik middleware, a sidecar, or a separate proxy) | Header names DOCUMENTED | Enable a Free Power-Up (GEO Headers) and inspect request headers in GTM Preview, once a config exists |
| B4 | Status page URL and incident history | SLA mentions one | Search status.stape.io; ask support |
| B5 | Global multi-zone routing method (anycast vs. GeoDNS) and failover | Business only | Needs a Business plan (paid), so not tested by design |
| B6 | Sub-processor list and DPA text | Not found publicly | Request from Stape (DPA "Read" link exists in Profile; not opened) |

## C. Commercial

| # | Unknown | How to close |
|---|---|---|
| C1 | Annual prices: **RESOLVED (VERIFIED 2026-12-11, dashboard plan picker)**. Annual = **10 × monthly** ("Pay annually and get two months free", 16.7% off; the public page's "20% off" is inaccurate): Pro $16.67/mo, Pro+ $41.67, Business $83.33, Business+ $125, Enterprise $166.67, Enterprise+ $250 (yearly savings $40/$100/$200/$300/$400/$600) | — | Closed |
| C2 | Gateway prices: **RESOLVED (DOCUMENTED, stape.io/price-gateway, /fb-capi-gateway, /meta-signals-gateway, /stape-gateway, /snapchat-capi-gateway, 2026-12-11)**. All show annual-billed ($) vs monthly, 7-day trial. **Meta CAPI Gateway:** Pay as you go $8 ($10)/mo per pixel, 10M events/pixel, support ≤2 business days; Unlimited $83 ($100) per 100 pixels, 200M events/pixel, ≤1 business day. **Meta Signals Gateway** (priced by events): Free $0 10K events; Pro $17 ($20) 1M; Business $83 ($100) 10M; Enterprise $167 ($200) 40M; Custom. **Stape Gateway:** $8 ($10) per domain, 2M requests; Ultimate $83 ($100) per 20 domains, 20M. **Snapchat:** $8 ($10) per pixel; Ultimate $83 ($100) per 100 pixels. The dashboard create form shows no price before creation | — | Closed |
| C3 | Support response-time conflict (pricing page vs. SLA; re-confirmed 2026-12-11: the Pro card says "Email & chat support 24/7" while the table says "Up to 3 business days") and SLA credit percentage (10% vs. 1%) | Ask Stape support in writing |
| C4 | Whether SSO is Custom-only or a paid add-on on any plan | Same |
| C5 | **Our pricing:** target price per million requests and plan grid | Cost model after the Phase 2 density test (Doc 6) |

## D. API and integrations

| # | Unknown | How to close |
|---|---|---|
| D1 | Public API rate limits: **partly RESOLVED (DOCUMENTED, OpenAPI spec)**. Two windows exist, "Month or minute rate limit exceeded" (429), but values are not published and no `X-RateLimit`/`Retry-After` headers are described. Auth is an `X-AUTH-TOKEN` header (login token or one from Stape support) | Test with a key at low volume, or ask Stape |
| D2 | EU API base path: **RESOLVED (VERIFIED 2026-12-11)**. `https://api.app.eu.stape.io/api/doc` serves the same OpenAPI spec as global: the **same 83 paths under `/api/v2/…`** (e.g. `/api/v2/containers`, `/api/v2/containers/{container}/domains`), on a separate EU host | — | Closed |
| D3 | Field-level requirements for Google Ads offline (Data Manager API), Microsoft offline, LinkedIn testing | Vendor docs; template source on GitHub |
| D4 | Gateway setup: **RESOLVED (VERIFIED 2026-12-11, dashboard)**. "Create gateway" offers exactly 4 types: **Signals Gateway, Meta CAPI Gateway, Stape Gateway, Snapchat Gateway** (no TikTok gateway; TikTok is only the free sGTM tag). The Meta CAPI Gateway form asks for gateway name, admin email (can differ from the Stape login) and a server location: South America (Brazil), North America (US), Europe (Belgium), Asia Pacific (Singapore) or Asia Northeast (Japan), "cannot be changed later". Nothing was created | — | Closed |
| D5 | Template licences: **RESOLVED (VERIFIED 2026-12-11, GitHub API)**. All 6 `stape-io` templates used on ironflue.com are **Apache-2.0**, not archived, last pushed 2026-08 to 2026-12: data-client, data-tag, facebook-tag (server CAPI), fb-tag (web pixel), unique-event-id-variable, universal-conversions-variable | — | Closed (keep NOTICE attribution if reused) |
| D6 | Requirements for Meta (and TikTok, Snapchat) gateway / tech-provider partner programmes | Vendor partner documentation; start early (Phase 9) |

## E. Our platform: decisions needing measurement

| # | Question | Plan |
|---|---|---|
| E1 | Memory and CPU per sGTM container at 0, 10 and 100 RPS | Phase 2 k6 benchmark |
| E2 | sGTM cold-start time, which decides whether Free containers can scale to zero | Phase 2 |
| E3 | Google's terms for hosting `gtm-cloud-image` for third parties | Read Google Tag Manager terms; Stape and others do it publicly, which suggests it is allowed (INFERRED) |
| E4 | Let's Encrypt rate limits under mass onboarding; ZeroSSL fallback | Phase 3 staging tests |
| E5 | Cookie lifetime in Safari with a CNAME to our IP vs. same-origin | Phase 6 test matrix |

## F. Constraints honoured in this audit (not gaps)
- No payments, upgrades or paid add-ons. Auto-upgrade was turned **off**.
- No change to the ironflue.com website, its CMS, scripts or existing DNS records. One new CNAME was added with approval.
- No data sent to real advertising accounts. One GTM server container (new account "Ironflue") was created with approval and is unpublished. No Google OAuth was granted to Stape; the manual config path was used. The optional GDPR Data Processing Terms were not accepted.
- No intrusive security testing: only standard DNS, TLS handshakes and single GET requests.
- Graphify (knowledge-graph tool requested in the brief) is **not installed** on this machine, so it was not used.

## G. Found during the live connection (2026-12-10)

- **Google tag auto-upgrade (VERIFIED):** a new GA4 web stream's Google tag is now a Tag Manager container (here GTM-THWW3N9N). It holds a default GA4 tag with "Ignore duplicate instances of on-page configuration" ON. Loading `gtag/js?id=G-…` from any GTM container also runs that tag, which ignores the on-page `server_container_url` and `send_page_view`. The result is a duplicate page_view sent direct to Google.
  - Fix: set both parameters on that tag as well.
  - **UNKNOWN:** whether Stape's onboarding warns about this, and whether Google rolls it out to older streams. Our product should check gtag.js for the destination's `configSettingsTable` during onboarding.
- **Personal data (VERIFIED, not changed):** the auto-created Google tag has "Allow user-provided data capabilities" with automatic detection on (`__ogt_1p_data_v2`).
