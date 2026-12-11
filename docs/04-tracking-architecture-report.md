# Document 4: Tracking Architecture Report (Stape, as observed)

Status labels follow Document 2:
- **VERIFIED**: observed in this audit
- **DOCUMENTED**: Stape documentation
- **INFERRED**: reasoned from evidence
- **UNKNOWN**: not found

## 1. End-to-end data flow for ironflue.com (the planned setup)

```mermaid
flowchart LR
  subgraph Browser["Visitor browser on ironflue.com (WooCommerce)"]
    DL["dataLayer<br/>*_stape events from Stape WP plugin"]
    WGTM["Web GTM<br/>GA4 tag, Data Tag, Meta Pixel by Stape"]
    PX["Meta Pixel<br/>(browser event, eventID)"]
  end
  subgraph Stape["Stape edge, GCP us-west1"]
    DNS["track.ironflue.com<br/>CNAME to usw.stape.io<br/>104.198.8.50"]
    TR["Traefik ingress<br/>SNI/Host routing, TLS"]
    PU["Power-Ups layer<br/>headers: GEO, UA, bot, user-id"]
    SG["sGTM container uiofxatw<br/>Google gtm-cloud-image"]
  end
  subgraph Vendors
    META["Meta Graph API<br/>Conversions API"]
    GA4["Google Analytics 4"]
  end
  DL --> WGTM
  WGTM -- "POST /data (Data Tag v8)" --> DNS
  WGTM -- "/g/collect (GA4, server_container_url)" --> DNS
  WGTM --> PX -- "browser event + eventID" --> META
  DNS --> TR --> PU --> SG
  SG -- "Data Client to Meta CAPI tag<br/>same event_id" --> META
  SG -- "GA4 client to GA4 tag" --> GA4
```

| Hop | Evidence | Status |
|---|---|---|
| WP plugin pushes `*_stape` dataLayer events | Trigger names in web.json | VERIFIED (template) |
| Data Tag script `stapecdn.com/dtag/v8.js` posts to `{server_container_url}/data` | web.json tag parameters | VERIFIED (template) |
| `track.ironflue.com` CNAME to `usw.stape.io` (104.198.8.50) | DNS queries at 12:12 UTC | VERIFIED |
| Traefik ingress terminates TLS and routes by SNI/Host | `CN=TRAEFIK DEFAULT CERT` for unknown SNI; Traefik-style 404 body | VERIFIED |
| A Power-Ups layer adds headers before sGTM | Header names in documentation | DOCUMENTED; placement (Traefik middleware vs. a separate proxy) INFERRED |
| sGTM runs Google's official image | Stape hosts "GTM server containers" with Google's config string | INFERRED (no image version exposed) |
| Meta CAPI deduplication through a shared `event_id` | `{{Unique Event ID}}` used by both the pixel and the server tag | VERIFIED (template) |

## 2. Request routing at Stape's edge (inferred model)

```mermaid
sequenceDiagram
  autonumber
  participant B as Browser
  participant D as DNS (Hostinger NS)
  participant T as Traefik @ usw.stape.io
  participant R as Router/Power-Ups
  participant S as sGTM (container uiofxatw)
  B->>D: track.ironflue.com?
  D-->>B: CNAME usw.stape.io → 104.198.8.50
  B->>T: TLS ClientHello SNI=track.ironflue.com
  alt certificate not yet issued (12:12–… UTC)
    T-->>B: TRAEFIK DEFAULT CERT (browser error)
  else after verification
    T-->>B: Let's Encrypt cert for track.ironflue.com
  end
  B->>T: POST /data
  alt host not mapped / container without config
    T-->>B: 404 page not found (text/plain)
  else mapped
    T->>R: forward (+X-GEO-*, X-Device-*, …)
    R->>S: proxied request
    S-->>B: 200 + Set-Cookie (FPID / _dcid, first-party)
  end
```

Facts behind this model:
- **One shared address per region.** All customer domains in US West share the address 104.198.8.50 / 2600:1901:0:7cd2::, so routing has to be by Host header (VERIFIED: the built-in URL and the regional name resolve to the same IPs).
- **Built-in URLs** use a regional wildcard certificate (`*.usw.stape.io`, Let's Encrypt YR1, 90 days). VERIFIED.
- **Custom domains** get no certificate until Stape verifies them. In the meantime Traefik serves its default self-signed certificate. VERIFIED at 12:13 and 12:16 UTC.
- **Certificate issuance method** is UNKNOWN. HTTP-01 fits, because the domain points straight at Traefik with no proxy in front (INFERRED). Stape's docs list five CAs.

## 3. Domain verification lifecycle

```mermaid
stateDiagram-v2
  [*] --> Verifying: POST /api/v2/containers/{id}/domains
  Verifying --> Verifying: poll DNS (CNAME == region host?)
  Verifying --> Ready: DNS ok + cert issued
  Verifying --> VerifyingError: wrong records / proxy ON / CAA / no GTM config
  VerifyingError --> Verifying: user fixes + "Verify"
  Ready --> [*]
```

| State or condition | Evidence | Status |
|---|---|---|
| "Verifying" right after the domain is added | UI | VERIFIED |
| Stays "Verifying" after DNS is correct everywhere, as long as the container has no GTM config | UI 12:13–12:20 UTC | VERIFIED |
| Verification and certificate issuance finish under 2 min after the config is saved (Running at 12:39:03; Let's Encrypt YE1, per-domain certificate) | curl/openssl | VERIFIED |
| "Ready", "Verifying Error" | Helpdesk | DOCUMENTED |
| Missing GTM config listed as a failure cause | Helpdesk "custom subdomain not verified" | DOCUMENTED |
| Verification can take up to 72 hours | UI text | VERIFIED |

## 4. Cookies and identity

| Mechanism | Detail | Status |
|---|---|---|
| GA4 FPID | Server-managed HttpOnly cookie set by the GA4 client (`gaaw_client`), 2-year max-age | VERIFIED (server.json) |
| Data Client cookies | `generateClientId`, `prolongCookies` options enabled | VERIFIED (server.json) |
| Meta `_fbp` | Server tag `generateFbp: true` | VERIFIED (server.json) |
| Cookie lifetime vs. Safari ITP | A CNAME to a third-party IP leaves cookies capped at 7 days. The "Own CDN" or same-origin options are needed for full lifetime | DOCUMENTED |
| Cookie Keeper | Restores cookies from a master cookie (Pro) | DOCUMENTED |

Implication for ironflue.com: the chosen setup (CNAME, CDN disabled) points to a different IP than the website (Hostinger CDN). Safari will therefore cap server-set cookies at 7 days (DOCUMENTED behaviour). Full lifetime would need same-origin serving through the Hostinger CDN, which this audit did not touch.

## 5. Event model (from the templates)

| Web dataLayer event | Server event | GA4 | Meta CAPI event |
|---|---|---|---|
| `page_view` (all pages) | page_view | page_view | PageView |
| `view_item_stape` | view_item | view_item | ViewContent |
| `view_item_list_stape` | view_item_list | view_item_list | (none) |
| `add_to_cart_stape` | add_to_cart | add_to_cart | AddToCart |
| `begin_checkout_stape` | begin_checkout | begin_checkout | InitiateCheckout |
| `add_payment_info_stape` | add_payment_info | ✓ | AddPaymentInfo |
| `purchase_stape` | purchase | purchase | Purchase |
| `sign_up_stape` / `login_stape` | sign_up / login | ✓ | CompleteRegistration / (none) |

Exact counts are in `evidence/stape-templates-*-summary.txt`. The mapping is from the trigger and tag names (VERIFIED). Payload-level field mapping inside the community templates was not traced line by line (UNKNOWN beyond the tag parameters).

## 6. What the synthetic tests showed

**Before the GTM config (12:13–12:38 UTC):** every path, on both hostnames, returned Traefik's `404 page not found`, and `track.ironflue.com` was served the Traefik default certificate.

**After the config of server container GTM-M7SCWQL3 was saved (Running from 12:39 UTC):**
- `/healthy` returns `ok`.
- `/` returns a Stape "Hello world!" page. This shows Stape injects its own pages and error templates in front of sGTM (VERIFIED).
- `/data` and `/g/collect` return Stape's **400 "Invalid request — the server GTM container received the request, but could not process it"**, because the server container has **no published version**, so no client claims the request.
- Plain HTTP is not redirected to HTTPS (404).

**After publishing Version 2 (12:42 UTC; GA4 client only, no tags), with user approval:**
- Synthetic GA4 hits (`tid=G-SYNTHETIC0`) to `/g/collect` returned **200** within 30 s of publishing, by GET and by batched POST.
- The GA4 client set `FPID` as an HttpOnly, Secure cookie with `Domain=ironflue.com` and a 2-year `Max-Age`. This is the server-managed first-party identifier that makes sGTM valuable (VERIFIED).
- The first-party cookie lifetime still depends on Safari's IP-mismatch rule (§4).

```mermaid
sequenceDiagram
  participant C as curl (synthetic)
  participant E as Traefik @ usw.stape.io
  participant S as sGTM GTM-M7SCWQL3 v2
  C->>E: GET /g/collect?tid=G-SYNTHETIC0&en=page_view (SNI track.ironflue.com, LE cert)
  E->>S: proxy
  S->>S: GA4 client claims request, builds event, no tags fire
  S-->>C: 200 + Set-Cookie FPID (Domain=ironflue.com, 2y, HttpOnly)
```

No vendor received data: the container has no tags, and the measurement ID is fake.

## 7. Live connection of ironflue.com (2026-12-10, user-approved)

**Status: VERIFIED** unless marked otherwise. Change rows 10–14 in `CHANGELOG-AUDIT.md`.

### 7.1 What is installed

| Layer | Item | Value |
|---|---|---|
| WordPress | Plugin "Stape Conversion Tracking" 2.3.12 (`gtm-server-side`) | Injects web GTM, loaded first-party from `https://track.ironflue.com/gtm.js?id=GTM-M4C58TS8`; pushes WooCommerce `*_stape` dataLayer events; skips admins and shop managers |
| Web GTM | GTM-M4C58TS8, Version 2 | Stape wizard template: Google tag (`server_container_url=https://track.ironflue.com`, `send_page_view=false`, Initialization), GA4 event tags, Stape Data Tag → `/data`, "Facebook Pixel by Stape" with a shared event ID |
| Server GTM | GTM-M7SCWQL3, Version 3, on Stape `uiofxatw` | GA4 client + Data Client; GA4 tag; 7 Meta CAPI tags (pixel 1019020504036557, token held only in GTM) |
| GA4 | G-26JLT5CM0J (property "ironflue.com") | Its Google tag was auto-upgraded by Google to Tag Manager container **GTM-THWW3N9N** |

### 7.2 Observed requests on a page load (anonymous, headless Chrome and the in-app browser)

```mermaid
sequenceDiagram
  participant B as Browser (ironflue.com)
  participant T as track.ironflue.com (Stape sGTM)
  participant G as www.google-analytics.com
  participant F as facebook.com/tr
  B->>T: GET /gtm.js?id=GTM-M4C58TS8 (200, first-party)
  B->>T: GET /gtag/js?id=G-26JLT5CM0J
  Note over B: gtag.js also runs the Google tag container GTM-THWW3N9N
  Note over B,G: before the 13:28 fix: an extra page_view went DIRECT from GTM-THWW3N9N defaults
  B->>T: page_view _s=2 (ep.ecomm_pagetype) - from [Stape] GA4 - page_view
  T->>G: forwarded by the server GA4 tag
  B->>T: GET /data (Stape Data Tag) -> server Meta CAPI tags
  B->>F: PageView with eid (browser pixel, dedup key)
  B->>T: user_engagement (after fix; was DIRECT before)
```

### 7.3 Issue: GA4 counts page views twice

- **Symptom (VERIFIED):** every page load sends two `page_view` hits for G-26JLT5CM0J:
  - one directly to `www.google-analytics.com`, without the server URL;
  - one through `track.ironflue.com`.

  GA4 Realtime showed 6 page_views for about 4 test loads. `user_engagement` and other automatic events also bypass the server.
- **Root cause (VERIFIED by isolation test):**
  - Loading `gtag/js?id=G-26JLT5CM0J` also loads the Google tag container **GTM-THWW3N9N**.
  - That container's tag "Google Analytics G-26JLT5CM0J" fires on Initialization with **default settings**: automatic page_view on, no server URL.
  - gtag.js carries `ignoreDupeGtagConfigCalls: true`, so the on-page config from GTM-M4C58TS8 (server URL, `send_page_view=false`) is ignored for that destination.
  - Test on a localhost page with plain gtag:
    - With a fake ID: exactly one page_view, via the server.
    - With the real ID: two page_views, both direct.
- **Fix (APPLIED 13:28 UTC, user-approved, change row 15):** in GTM-THWW3N9N, add `server_container_url = https://track.ironflue.com` and `send_page_view = false` to the "Google Analytics G-26JLT5CM0J" tag's configuration, then publish that container (Version 2).
- **Result (VERIFIED 13:29):** each page load now sends exactly one page_view, and all GA4 hits, including user_engagement, go through `track.ironflue.com`. Nothing goes direct. GA4 Realtime rose by exactly one page_view per test visit.
- **Note for our platform:** new GA4 streams now come with an auto-created Google tag container. Its default GA4 tag ignores on-page config (`ignoreDupeGtagConfigCalls`). Onboarding must set the server URL there too, or detect it. Add this to the setup checklist and to Unknowns §F.
- **Related setting to review:** the Google tag has "Allow user-provided data capabilities" with automatic detection **on** (gtag.js `__ogt_1p_data_v2`, auto email/phone/address). It was left as Google set it.

### 7.4 Not verified yet

- ~~Meta CAPI receipt~~ **VERIFIED 2026-12-11 (server Preview)**:
  - The browser pixel PageView and the server CAPI PageView carry the **same event_id** (`1796928660888_17969287800004`), the same event_name and `fbp`.
  - Meta answered the server call with **HTTP 200, `events_received: 1`, no messages**.
  - Deduplication in Meta (browser and server merged by event_name + event_id) is **INFERRED** from Meta's documented behaviour, because the keys match. Final confirmation needs Events Manager → pixel → Overview → PageView → "Deduplication" / "Event coverage". This Chrome profile is not signed in to Meta Business.
- Stape request Logs are paid-only (Free shows "This feature is not available for current subscription plan"). GTM server Preview is the free way to see outgoing vendor requests and responses. It requires the "Server container URL" in GTM container settings.
- WooCommerce funnel events (`view_item_stape`, `add_to_cart_stape`, `purchase_stape`). Not exercised, to avoid touching carts or orders on the live store.
