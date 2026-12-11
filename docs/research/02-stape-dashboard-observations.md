# Stape Dashboard — Direct Observations (VERIFIED)

Observed 2026-12-10 in the user's Chrome, logged-in Stape account (new account, created 2026-12-10, no billing info).
Personal data (email, IPs) deliberately omitted.

## Global navigation
Top nav: **Dashboard** (`/dashboard`) · **sGTM** (`/container`) · **Gateways** (`/gateways`) · **Billing** (`/billing/*`) · Help (?) · Avatar menu.
Avatar menu: Switch Global account (multi-account switcher) · + Add account · API (→ stape.io/helpdesk/documentation/stape-api) · Account settings · Sign out.
Banner: "Fall 2026 updates: Built-in CMP, web GTM to sGTM migration with Setup Wizard".

## Dashboard (`/dashboard`)
- Hero: "Create your container with Setup Wizard" (Start with Setup Wizard → `/setup-wizard/new`; Create manually).
- "Recent sGTM containers" table: Name · Usage · Plan · Valid till · Actions.
- "Recent gateways" list, latest blog articles, newsletter, "Stape Care" paid help upsell.
- After a container exists: banner "Turn on automatic upgrade" (adds billing + auto-upgrade tier when limit hit for all containers/Signals Gateways).

## sGTM container creation — manual form (`/container/new`)
| Field | Type | Validation / notes |
|---|---|---|
| Container name | text, required | Empty submit → "This field is required." |
| Container configuration | radio: **Automatically with Google Auth** (Connect Google Tag Manager — creates new or connects existing server GTM container via OAuth) / **Manually** (paste Container Config string from tagmanager.google.com → Admin → Install → "Manually provision tagging server") | Placeholder `xxxxxxxxxxyyyyyyyyyyyyyyyzzzzzzzz` (base64-ish config string) |
| Server location | radio: **Regional only** + dropdown / **Global multi-zone** | "Location can not be changed later." Global multi-zone → inline error: "available only for Business subscription plan or higher." |

Regional list (15): US West (Oregon), US East (South Carolina), US Center (Iowa), SA West (Chile), SA East (Brazil), ME Center (Qatar), JP Center (Japan), EU West (Belgium), EU North (Finland), EU North (England), EU Center (Germany), CA East (Canada), AU East (Australia), AP South (India), AP East (Singapore).
INFERRED: these names map 1:1 to Google Cloud regions (us-west1 Oregon, us-east1 S. Carolina, us-central1 Iowa, southamerica-west1 Santiago, southamerica-east1 São Paulo, me-central1 Doha, asia-northeast1 Tokyo, europe-west1 Belgium, europe-north1 Finland, europe-west2 London, europe-west3 Frankfurt, northamerica-northeast1 Montréal, australia-southeast1 Sydney, asia-south1 Mumbai, asia-southeast1 Singapore) → strong evidence of GCP hosting.

## Setup Wizard (`/setup-wizard/new` → `/container/{id}/setup-wizard`)
Steps: **Set up basics → Configure containers → Verify subdomain → Connect platform**.
1. Select server location (same 15 regions) → **Next immediately creates the container** (`POST /api/v2/containers` → 201) and starts a session (`POST /api/v3/containers/{id}/setup-assistant/session`). Redirects to `/container/{id}/setup-wizard`.
2. "Let's scan your domain" — Website URL; read-only scanner: check domain format/availability, fetch homepage, detect CMS, finalize. Result for ironflue.com: **WooCommerce detected** (offers "Change" platform).
3. "Choose your setup scenario": Migrate existing setup (Beta — scan web GTM, auto-create matching server container) / Start from scratch (tailored web+server GTM setup).
4. "How do you want to process next steps?": Automatically via Google auth (Stape writes GTM containers, tags & triggers, tracking config) / Manually (Stape provides JSON container files to import; optional "Container config" string field).
5. "Where should we send your data?" — 12 destinations: Awin, GA4, Google Ads, Klaviyo, LinkedIn, Meta, Microsoft Ads, OpenAI, Pinterest, Reddit, Snapchat, TikTok (multi-select, "Next (n)").
6. "Add platforms tracking IDs n/N": GA4 → Measurement ID; Meta → Pixel ID + CAPI Token. Each has "Set up later".
7. "Choose your tagging server URL": Tracking subdomain, **pre-filled `{containerId}.{rootDomain}` (here `uiofxatw.ironflue.com`)**, editable; toggle "I want to use a Custom URL". Next calls `POST /api/v2/containers/{id}/domains/validate`. We entered `track.ironflue.com` (user's choice) — validated OK.
8. "Do you use consent banner?" Yes/No (we chose No; affects generated templates only).
9. "Import templates": Download.zip (web + server GTM container JSON templates). **Next is blocked until ZIP downloaded** ("To go to the next step, download the ZIP first."). STOPPED here — download needs user approval.
Each wizard step = `POST /api/v3/containers/{id}/setup-assistant/session/transition` (server-side state machine).

## Container detail (`/container/{id}/show`)
- Header: status badge **"Waiting for config"**, name, usage "0 (0%) of 10,000 requests", "Renews in 31 days", ⚡ Upgrade container, Plan "Free / Monthly plan", Valid till Jan 10, 2027.
- Tabs: **Settings · Power-Ups · Requests Analytics · Subscription · Logs · Monitoring · Data Store · CMP (Beta) · Connections**.
- Container settings: Setup Wizard link, Name, Container config (+ Add), **Container identifier** (8 lowercase chars, e.g. `uiofxatw`), **Container API key** (hidden, "Show"), Server location (read-only).
- **Domains (Tagging Server URLs)**: "Built-in container URL: `https://{id}.{regionCode}.stape.io`" (here `https://uiofxatw.usw.stape.io`), counter "0/1 for Free", "Add new".
- Subscription plan picker (USD/EUR, Monthly/Annual "Save 20%"):

| Plan | Requests / month | Price (monthly, USD) |
|---|---|---|
| Free | 10,000 | $0 |
| Pro | 500,000 | $20 |
| Pro+ | 2,000,000 | $50 |
| Business (Popular) | 5,000,000 | $100 |
| Business+ | 10,000,000 | $150 |
| Enterprise | 20,000,000 | $200 |
| Enterprise+ | 50,000,000 | $300 |
| Custom | more | Contact us |
Option: "Upgrade container to the next tier automatically". Pro feature list: up to 500k req/mo, email support, Custom Domain, Custom Loader, Requests Analytics, CMP, Anonymizer, CDN, Click ID Restorer, Data Store, Logs (up to 3 days), Connections, Cookie Keeper (standard cookies), Bot Detection, AI Traffic Detection, Ad Blocker Info, POAS Data Feed, Block Request by IP, Multi-Domains, Monitoring alerts, File Proxy, Export Logs, Dedicated IP, SSO, Custom Logs Retention Period, Private cluster (list shows all features; tick state per plan not fully captured).

## Container status lifecycle observed
Created → **Waiting for config** (no GTM config string yet). Other states: see docs research.

## Gateways (`/gateways`)
"Create gateway" menu → 4 types:
| Gateway | Route | Fields | Regions |
|---|---|---|---|
| Signals Gateway (Meta) | `/signals-gateway/new` | Gateway name, Admin email | South America (Brazil), North America (US), Europe (Belgium), Asia Pacific (Singapore), Asia Northeast (Japan) |
| Meta CAPI Gateway | `/capi-gateway/new` | Gateway name, Admin email (can differ from Stape email) | same 5 |
| Stape Gateway (Google tag gateway) | `/stape-gateway/new` | Gateway name, **Web GTM ID** ("not a server one") | US Center (Iowa), SA East (Brazil), EU West (Belgium), AP East (Singapore) |
| Snapchat CAPI Gateway | `/snapchat-gateway/new` | Name | North America (US), Europe (Germany) |
All: "location cannot be changed later". None created.

## Billing (`/billing/*`)
- Billing information: "You'll only be charged when a container or gateway is running and a plan is selected." Add billing info.
- Subscriptions: empty. Invoices: History + Settings (needs billing info) + Notifications ("Forward finalized invoices to another email address").
- **Payment link**: generate a secure link so an external payer (e.g. client) pays without account ownership — agency feature.

## Account settings (`/settings/*`)
- Profile: avatar (png/jpg/jpeg), first/last name, Data processing agreement (Read), change email (needs current password).
- Security: 2FA (TOTP apps), change password, **Passkey**, **SSO (request-based)**, Activity history (event, source browser/OS, IP, country, timestamp).
- Shared access (`/settings/access`): share workspace with another Stape user email (full rights); scope: "Share all current and new" or selected products; optional Billing view/edit permission; revocable.
- API keys (`/settings/api-keys`): named keys, **max 10 active**.
- Notifications: Essential (account & billing, mandatory) + marketing toggles (features, offers, events, digest).

## Plan feature matrix (VERIFIED from plan picker ticks)
Feature order: requests, support, Custom Domain, Custom Loader, Requests Analytics, CMP, Anonymizer, CDN, Click ID Restorer, Data Store, Logs, Connections, Cookie Keeper, Bot Detection, AI Traffic Detection, Ad Blocker Info, POAS Data Feed, Block Request by IP, Multi-Domains, Monitoring alerts, File Proxy, Export Logs, Dedicated IP, SSO, Custom Logs Retention, Private cluster.
- Free: first 9 (up to Click ID Restorer). Community support. No Logs.
- Pro / Pro+: + Data Store, Logs (3 days), Connections, Cookie Keeper, Bot Detection, AI Traffic, Ad Blocker Info, POAS. Email support.
- Business / Business+: + Block Request by IP, Multi-Domains, Monitoring alerts, File Proxy. Logs 10 days. Priority support.
- Enterprise / Enterprise+: + Export Logs. Call support (Enterprise+).
- Dedicated IP, SSO, Custom log retention, Private cluster: not ticked on any listed plan → Custom plan.

## Power-Ups catalogue (`/container/{id}/power-up`) — 22 total
Track & recovery: Custom Loader (Recommended), Cookie Keeper (Pro), Bot Detection (Pro), Click ID Restorer, Ad Blocker Info (Pro), AI Traffic Detection (Pro).
Data enrichment: Enricher (Business), GEO Headers (country/region/city/IP/postal), User ID, User Agent Info, POAS Data Feed (Pro), XML to JSON (Business).
Privacy & control: Anonymizer (GA4 data), Open Container for Bot Index, Request Delay (Business, 1–2,000 min), Block Request by IP (Business).
Utilities & infra: Multi-Domains (Business), sGTM Preview header config, Google Service Account (BigQuery etc.), Dedicated IP (Custom), File Proxy (Business), Schedule (Business — cron-like requests).

## Other container tabs
- Requests Analytics: off by default; "Turn on"; recommends Custom Loader for ad-blocker/Safari recovery stats.
- Logs: Incoming requests / Outgoing requests / Export logs (Beta). Filters: date range, Status, Label, Event type, Event name, Client, Request URL, Subdomain name. Free: "not available for current subscription plan".
- Monitoring: General / Alerts / Settings; requires outgoing logs enabled; paid.
- Data Store: Firestore-like NoSQL (collections → documents → fields, TTL, Data Store API); paid.
- CMP (Beta): 0/1 for Free, "Add CMP".
- Connections: OAuth "Authentifications" (Google advertising, Google Sheets, Meta Custom Audiences, Microsoft Ads offline conversions, Google Ads offline legacy); CMS apps (Shopify, WordPress, Magento 2, BigCommerce, Wix, PrestaShop, Salla, Shopware, Odoo, Drupal Commerce, Nuvemshop, Squarespace); CRM apps (generic, Zoho, HubSpot, Pipedrive, Salesforce, Odoo CRM, ActiveCampaign (soon), Klaviyo).
- Subscription: "10,000 requests per month on Free plan… If you surpass this monthly limit, your container will be immediately disabled, and the free subscription plan will no longer be available for that container." Usage statistic by domain.

## Custom domain flow (container → Domains → Add new)
1. First click opens plan picker ("Continue with Free plan"). With auto-upgrade ON it routed to `/billing/detail?...autoUpgrade=true` requiring billing country (permanent); with auto-upgrade OFF, Free plan confirmed with no billing (`?result=success`).
2. "Add custom domain" drawer: Subdomain name (warning: use obscure names; avoid ad, gtm, stgm, tracking, analytics, metrics, stape, gtag); CDN toggle → **Stape Global CDN** (Cloudflare, serves gtm.js/gtag.js near visitors) / **Own CDN** (proxy sGTM through site's own IP so Safari/Firefox keep 1st-party cookie lifetime) / Disabled; Advanced: "Use A records instead of CNAME records"; How to connect: **Automatically (via Entri)** (OAuth-style DNS provider login, one-time permission) / **Manually**.
3. Manual → DNS table generated by `GET /api/v2/containers/{id}/example-domain-records?cdnType=none&useCnameRecord=true&domain=…`:
   - CNAME mode: `CNAME track.ironflue.com → usw.stape.io`
   - A mode: `A → 104.198.8.50`, `AAAA → 2600:1901:0:7cd2::`
   - Note: TTL unchanged, proxy OFF; "can take up to 72 hours".
4. Verify → `POST /api/v2/containers/{id}/domains` → domain listed with status **Verifying**, column "Tracking Score"; counter 1/1, "Upgrade to add another domain".

## Endpoint behaviour (VERIFIED by curl, built-in URL, container without config)
- `https://uiofxatw.usw.stape.io/*` (any path incl. `/`, `/healthy`, `/g/collect`) → `404`, `text/plain`, body `404 page not found`, header `X-Content-Type-Options: nosniff`. Plain HTTP also 404 (no redirect).
- Body text is Go `net/http` default 404 → **VERIFIED (12:13–12:19 UTC): the edge is Traefik** (Go). An SNI with no issued cert (track.ironflue.com before verification, or any unrelated hostname) is served `CN=TRAEFIK DEFAULT CERT`. Unknown or unconfigured hosts 404 at the edge.
- TLS: CN `usw.stape.io`, SAN `*.usw.stape.io, *.cusw.stape.io, *.lusw.stape.io` (+ bare), issuer Let's Encrypt (YR1), 90-day validity → regional wildcard cert for built-in URLs. (`c`/`l` prefixes unknown — possibly CDN/loader variants: UNKNOWN.)
- DNS: `{id}.usw.stape.io` and `usw.stape.io` → A 104.198.8.50 / AAAA 2600:1901:0:7cd2:: (Google Cloud address space) → VERIFIED shared regional ingress; routing per customer by Host header.

## Setup Wizard templates (docs/evidence/stape-templates, summaries alongside)
- Web container "SA - [ECOM.STP] WEB": 26 tags — GA4 (googtag config + gaawe events), Stape **Data Tag** (`cvt_MBTSV`, script `https://stapecdn.com/dtag/v8.js`, `gtm_server_domain={{const - server_container_url}}` = `https://track.ironflue.com`, `request_path=/data`, protocol_version 2), **Facebook Pixel by Stape** (eventId = `{{Unique Event ID}}`). Triggers on WooCommerce-plugin dataLayer events suffixed `_stape` (view_item_stape, add_to_cart_stape, begin_checkout_stape, purchase_stape…). 46 variables incl. user_data.* for Enhanced Conversions (awec), Universal Conversions Variable (meta content_ids/contents/num_items).
- Server container "SA - [ECOM.STP] SERVER": clients **Data Client** (template, generateClientId, prolongCookies) and **GA4** (`gaaw_client`, server-managed FPID cookie, 2-year max-age); 8 tags — GA4 (sgtmgaaw) + 7 Meta CAPI tags (stape-io/facebook-tag: pixelId/accessToken constants, actionSource=website, generateFbp, enableEventEnhancement, userDataList hashed by tag); triggers on `{{_event}}` names and `{{Client Name}}`.
- Custom templates come from Stape's public GitHub gallery (stape-io/data-tag, stape-io/facebook-tag, stape-io/fb-tag, stape-io/unique-event-id-variable, stape-io/universal-conversions-variable).

## Internal API surface observed (from browser network log)
- `POST /api/v2/containers?limit=1000` (create) · `GET /api/v2/account`
- `POST /api/v3/containers/{id}/setup-assistant/session` · `.../session/transition`
- `POST /api/v2/containers/{id}/domains/validate` · `POST|GET /api/v2/containers/{id}/domains`
- `GET /api/v2/containers/{id}/example-domain-records?cdnType=&useCnameRecord=&domain=` · `GET /api/v2/resources/container-domain-cdn-types` → `stape` / `custom` / `none`
- `GET /api/v2/containers/{id}` · `/plans?currency=usd` · `GET /api/v2/billing` · `/resources/billing-countries` · `/v3/payment-links` · `/v2/workspaces` · `/v2/session` · `/v2/notifications`
- `POST /api/v3/containers/{id}/setup-assistant/session/template/generate` · `GET .../session/template` (ZIP)
- Response envelope: `{"body": ..., "error": {"code":200,"message":"All good"}}`; container endpoints need an auth header (cookie alone → 401).
- Frontend: Next.js (`/_next/static/chunks`), assets on `cdn.stape.io`, product analytics via `amp.stape.io/2/httpapi` (Amplitude-style, first-party proxied), and Stape's own site tracking through **same-origin sGTM path `stape.io/sst/...`** (dogfooding the "same origin" pattern).
