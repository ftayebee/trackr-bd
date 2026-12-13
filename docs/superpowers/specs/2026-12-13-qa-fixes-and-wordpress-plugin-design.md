# QA fixes and the Trackr BD WordPress plugin: design

Date: 2026-12-13. Source: `trackr.bd QA report omnikrate.com test setup.pdf` (Marketain, 13 Dec 2026), a full
customer-style setup of omnikrate.com (WordPress + WooCommerce) on trackr.bd.

## Intent

The report says the hosting works but trackr.bd is not ready to sell. The user asked to fix every issue in it
**except payments** (#1), and to turn the Stape WordPress plugin in the project folder
(`gtm-server-side.2.3.12.zip`, "Stape Conversion Tracking" 2.3.12, GPL-2.0+) into Trackr BD's own plugin.
Success: a Bangladeshi WooCommerce shop can sign up, follow one guide in English or Bangla, debug its server
tags in GTM Preview, install the plugin, and see its requests arrive, with no step the product contradicts or
leaves out.

## Decisions the user made (13 Dec)

- **Pricing (#4):** keep Free / Pro $20 / Business $100 a month, and show them on the homepage too, with BDT beside the USD.
- **Asia region (#11):** no new server. Say plainly that Global is the best choice for Bangladesh and Asia.
- **Request log (#14):** build it, keeping 3 days of logs on Pro and 10 days on Business, as the homepage promises.
- **Plugin (#6):** fork Stape's GPL plugin and trim it. Remove the Stape-only services, rebrand it as Trackr BD, keep it GPL-2.0+ and credit Stape.
- **Payments (#1)** are out of scope. Only the "no support contact" part of #1 is fixed, by the support links in §3.
- **Cash-on-delivery Purchase:** the shop chooses in the plugin's settings. "At checkout" is the default: the browser Pixel and the server copy are sent with the same event_id. "When the order is confirmed" sends no browser Purchase: the server sends it when the order moves to Processing or Completed.

## Calls made after the builder check (mine, to correct if wrong)

- **Webhook receiver:** Trackr ships its own small sGTM client template, "Trackr Webhook Client", in `wordpress-plugin/sgtm-templates/`. It claims the plugin's POSTs on a fixed path, `/trackr/wp`, and turns them into standard event data (purchase, refund) that the Meta Conversions API tag can use. Guide step 4 imports it, and step 5's trigger covers both the GA4 client and this client. We don't tell customers to install Stape's Data Client.
- **Browser Pixel is part of the setup:** guide step 5 also adds the Meta Pixel in web GTM with the same eventID variable, as the report's working omnikrate setup did.
- **Bangla scope:** the public docs, the homepage and the plugin's strings. The app (`/app/**`) stays English, as it is today. The new app text is English only, and the new activity-log entries follow the existing English labels.
- **Plugin updates:** the plugin checks `GET /api/v1/plugin/update` on trackr.bd (public: latest version, zip URL, changelog) through WordPress's normal update hooks, so installed sites get updates in Plugins → Updates. A WordPress.org listing can come later.

## Goals / non-goals / anti-goals

Goals: every issue #2–#14 fixed as below; a downloadable, installable plugin; docs in English and Bangla.

Non-goals: payment providers (Paddle, bKash, Nagad, SSLCommerz); a real Asia region; the report's Phase 2/3
roadmap beyond what an issue's fix needs (no-GTM mode, agency mode, courier links, status page, Meta test
button, recovered-events report); showing which tags fired inside sGTM (the gateway cannot see them).

Anti-goals: a fix that adds a new contradiction, such as a docs step the app doesn't support or a price that
differs between pages. A plugin that still calls Stape's servers or uses Stape's name as its own brand. Any
request log that stores visitor IPs or query strings: the gateway's privacy rule stays.

## Approaches considered

**GTM Preview (#2).** (a) An always-on preview server per container: a second `gtm-cloud-image` started with
`RUN_AS_PREVIEW_SERVER=true` and the same config, reachable at the preview URL the tagging server already
gets. (b) Start a preview server only while someone is debugging. (c) Tell customers to run their own preview
server. **Chosen: (a).** It's what Stape and Google's own setup do. Each one uses about 50–80 MB, and the VPS
has room. (b) makes Preview slow to open and needs a way to know when debugging starts. (c) fails "customers
cannot debug".

**Request log (#14).** (a) The gateway pushes one compact entry per proxied request to a capped Redis list per
container, and the API reads it, filtered by the plan's retention. (b) The gateway writes to the database
(MariaDB). (c) The API stores every request in MariaDB through a queue. **Chosen: (a).** The gateway already
writes usage counts to Redis. A capped list keeps memory fixed, with no new storage and no extra write load.
(b) and (c) put millions of rows a month into MariaDB for Business plans.

**Plugin (#6).** Fork and trim (user's choice) versus writing it from scratch. See Decisions.

## Design

### 1. GTM Preview works (#2)

- The provisioner starts two Docker containers per customer container: the tagging server it runs today
  (`trackr-<id>`), and a preview server `trackr-<id>-preview` with `RUN_AS_PREVIEW_SERVER=true`, the same
  `CONTAINER_CONFIG`, and the same memory cap and network. Deprovisioning, pausing and resuming act on both.
  If the preview server fails to start, the container still runs, Preview shows an error, and the reason is
  logged. A missing preview server never takes the tagging server down.
- The preview host stays `<id>-preview.<region ingress>`, which the tagging server already gets as
  `PREVIEW_SERVER_URL`. The API publishes a route for it to the gateway like a built-in domain: same state
  gates, upstream = the preview container, its own certificate through the same automatic HTTPS. Requests to
  the preview host do not count toward usage.
- The DockerProvisioner comment that says there's no preview server is updated.
- Existing containers (gjq57ggz, ztiy0qna) get a preview server through a one-off artisan command, or on their
  next reprovision. No customer action needed.
- Check: `/gtm/debug` on the built-in URL and on a custom domain returns the preview page, not 500. GTM's
  Preview button connects.

### 2. Request log (#14)

- **Gateway:** for each request that reaches an upstream (the requests usage already counts), it appends a
  JSON entry to Redis list `gw:log:<public_id>`: time, method, path, status, duration, bytes, GA4 event name
  (`en`, already logged), and the host (built-in or custom). No IP, no query string, no user agent. It uses
  LPUSH and LTRIM to keep the newest 1,000 entries. Writes are batched and run outside the request path. If
  Redis is down, entries are dropped and the request is unaffected.
- **API:** `GET /api/v1/containers/{id}/requests` (workspace members who can view the container). Returns the
  newest entries no older than the plan's retention: Free none (with a hint to upgrade), Pro 3 days, Business
  10 days. Business gets 10 days only up to the list cap of 1,000 entries. The page says
  "last 1,000 requests, up to 10 days".
- **Web:** a "Requests" panel on the container page. A table of time, path, event, status and duration, with
  manual refresh plus auto-refresh every 10 s while the tab is open, and empty and Free-plan states.
- **Homepage:** the log-retention lines stay, now true. The setup checklist (§3) uses "first request
  received" from this log.

### 3. Setup guide, help and support (#3, #5, #7, and the "no support contact" part of #1)

- **`/docs` (English) and `/bn/docs` (Bangla).** Public, indexed, part of the site's existing language toggle.
  One page per step, with a side menu:
  1. Create the GTM server container (Server, "Manually provision tagging server", copy the config string).
  2. Create the Trackr container. Region: Global is best for Bangladesh. The region can't be changed later.
     Save the API key.
  3. Connect your domain (CNAME; cPanel Zone Editor path; Cloudflare set to DNS only; wait for Active).
  4. Point GTM at your domain: Admin → Container Settings → Server container URLs → Add URL, then add the
     "Google Tag Manager: Web Container" client so gtm.js loads from your domain (first-party gtm.js, #5),
     and, for the WordPress plugin, import the Trackr Webhook Client template and add a client from it.
  5. Add Meta. Server: the Conversions API tag (Template Gallery "Conversions API Tag" by facebookincubator;
     access token "without Dataset Quality API"; trigger Client Name equals GA4 or Trackr Webhook Client).
     Web: the Meta Pixel in web GTM, sending the same event ID so Meta deduplicates.
  6. Install on your site. WordPress: the Trackr BD plugin (recommended). Any site: the head and body snippets
     loading gtm.js from your domain. Deduplicate with the same event ID.
  7. Test with Meta Test events and GTM Preview. Look for Deduplicated, then remove the test code.
  The text is written from the report's draft and checked against the app's real labels. Bangla is a full
  translation, not a summary.
- **Container page:**
  - The server URL hint gives the exact GTM path (#7).
  - A "Load GTM from your domain" card shows the ready head and body snippets with the customer's GTM web
    container ID field and their active domain filled in, plus a copy button (#5).
  - Every setup item links to its docs step.
- **Setup checklist:** grows from 3 items to the 7 guide steps. These tick themselves: container created,
  domain active, and first request received (from the request log). The rest the customer ticks by hand,
  stored per container. "Server URL set in GTM" can't be detected, so it's manual.
- **Help everywhere:**
  - A "Help" item in the app header links to the docs, support@trackr.bd and, if set, WhatsApp.
  - Admin → Settings → Company gets an optional "WhatsApp support number". Shown only when filled in.
  - The plan picker's "Contact support to upgrade" becomes a real link to the support email (and WhatsApp).
    Checkout itself stays off.

### 4. Pricing (#4) and region copy (#11)

- One source of truth for prices: the plan catalog (`CatalogSeeder` / plans table) the app already shows.
  The homepage plan cards read the same values, through the public plans endpoint or one shared data file kept
  in step and tested. "Pricing announced at launch" and every "at launch" tag that prints inside a sentence go.
- BDT shown beside USD everywhere prices appear (homepage, plan picker): "$20/mo (≈ ৳2,440)". Admin →
  Settings gets a "BDT per USD" rate, default 122, used only for display.
- Region picker, homepage regions and docs: Global is marked "Recommended for Bangladesh & Asia", with one line
  on why (worldwide edge routing). No new region.

### 5. Smaller fixes

- **#8 status:** the container's badge and the success text agree. Once the health check passes the badge
  shows "Running", and "is ready" / "live now" show only then. Find whether the cause is the API status or a
  stale poll, and fix it there.
- **#9 domain count:** the dashboard "Domains" card counts custom domains only. The built-in one is not
  counted. The hint stays "Custom first-party domains".
- **#10 one-time key:** the key dialog gets "Download as .txt" and an "I've saved this key" checkbox that must
  be ticked before closing. Rotating the key shows the same dialog.
- **#12 copy:**
  - The mock-up browser bars say `trackr.bd/app…`, not `app.trackr.bd`.
  - The "at launch" tags are removed or placed outside sentences.
  - Footers show the current year, from the clock, not a fixed 2025.
- **#13 activity log:** new entries for domain verified (Active), certificate issued, certificate failed, and
  config set at container creation, with English labels like the existing entries.

### 6. The Trackr BD WordPress plugin (#6)

- **Source:** fork of Stape Conversion Tracking 2.3.12 (GPL-2.0+). New slug and text domain `trackr-bd`, name
  "Trackr BD – Server-side Tracking", PHP class prefix `Trackr_BD_`. `LICENSE.txt` stays GPL-2.0. The readme
  and file headers credit the original ("Based on Stape Conversion Tracking by Stape, GPL-2.0+"). No Stape
  logo, name-as-brand or stape.io links in the UI.
- **Kept** (works with any sGTM):
  - The GTM web snippet, loaded from the customer's Trackr domain (`https://data.example.com/gtm.js?id=GTM-…`),
    with "Load from Google" as a fallback switch.
  - WooCommerce dataLayer events: view_item_list, view_item, add_to_cart, view_cart, begin_checkout, purchase,
    login, sign_up.
  - User data on events.
  - Order webhooks (purchase / processing / completed / refund) POSTed to `<server URL>/trackr/wp`, claimed by
    the Trackr Webhook Client. Purchase is sent at checkout or when the order is confirmed, depending on the
    shop's setting (see Decisions). A refund is always sent.
  - The GTM4WP compatibility mode.
- **Added:**
  - Every ecommerce event carries an `event_id` so browser and server copies deduplicate in Meta.
  - Phone numbers are normalised to 880 format before they go into user data.
  - A "Connect with API key" field: the plugin calls a new Trackr endpoint with the container API key and
    fills in the server URL (the active custom domain, else the built-in URL), showing the container's status.
- **Removed** (needs Stape's own servers): Stape custom loader / API, Data Manager ingest, Customer Match
  upload, Stape cookie keeper, and every stape.io endpoint and link. The same-origin proxy is kept only if it
  proxies to the configured Trackr URL with no Stape dependency; otherwise it's removed.
- **Trackr API for the plugin:** `GET /api/v1/plugin/container`, authenticated by `Authorization: Bearer
  <container API key>`. It returns public id, name, status, region, built-in URL, active custom domains and
  plan. Read-only, rate-limited, and never returns the key or config string. This makes the app's "for CMS
  plugins" line true.
- **Delivery:**
  - Source in `wordpress-plugin/trackr-bd/` in this repo.
  - A build script writes `web/public/downloads/trackr-bd.zip` (version in the name of the readme).
  - The container page, next to the API key, links "Download the WordPress plugin" and the docs step.
- **Check:** installs and activates on a clean WordPress + WooCommerce (Docker, locally) with no PHP warnings.
  Events reach the dataLayer with an event_id. A test order's webhook is claimed by the Trackr Webhook Client
  in a local sGTM. "Connect with API key" fills the URL from a local Trackr. The update check offers a newer
  version.

## Constraints

- **Branch:** work on a new branch from `deploy-vps` (which contains main), because the live landing page is
  only there.
- **Tests:** PHPUnit for API changes, Vitest for web, Go tests for the gateway, all test-first. A plugin
  smoke test runs in local Docker.
- **Production:** each deploy needs the user's OK. Back up the database first, as before.
- **Copy:** English and Bangla for the public docs, the homepage and the plugin. The app stays English.
- **Privacy:** the request log follows the gateway's rule: no client IP, no query string except the GA4
  event name.
- **Licence:** the plugin stays GPL-2.0+ with credit to Stape.

## Left to the builder

The exact layout of the docs pages and the Requests panel, following the site's existing design system. Batch
size and flush interval for gateway log writes. How the homepage reads prices (public endpoint or shared
file), so long as a test keeps them equal. Plugin admin-page layout.
