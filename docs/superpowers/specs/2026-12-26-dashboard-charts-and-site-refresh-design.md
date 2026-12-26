# Dashboard charts and site refresh: design

Date: 2026-12-26. Approved in conversation ("Build all together one after another").

## Why

The December 2026 competitor comparison (`reports/Trackr competitor comparison 2026.md`) found that PixelFly, the local
leader, shows shop owners outcomes (events, purchases, match quality) where Trackr shows a request meter, and that its
site, docs and menu look more finished. The aim is for Trackr to look as finished as PixelFly to a shop owner comparing
the two, in Trackr's own theme.

## Goals

1. Customer dashboard: charts for quota, requests, events and purchases.
2. Menubar with dropdowns.
3. Documentation layout: grouped sidebar, search, "On this page", last updated, copy buttons, card-based docs home.
4. Homepage: more attractive, showing the new dashboard.
5. Current dashboard screenshots in "How it works" and "Product tour".

## Non-goals

- Revenue, match quality or campaign reports. The gateway keeps no order values by design.
- New documentation articles. The content stays the seven setup steps.
- A Bangla dashboard.
- New pages only to fill menu dropdowns.

## Anti-goals

- Copying PixelFly's design, wording or images. Its structure is the reference; the look stays Trackr's.
- Any published claim the product does not do (see the 2026-12-26 false-claims fixes). Homepage copy describes only
  what ships.
- Slowing or failing a proxied request to count an event.

## Constraints

- Keep the theme: existing Tailwind tokens (`ink`, `surface`, `line`, `signal`, `server`, `muted`, `faint`), `card`,
  `UiStatCard`, fonts.
- No new dependencies: charts are hand-drawn SVG components.
- The gateway keeps its privacy rule: of a request's query, only the GA4 event name (`en`) is kept.
- Site copy is in English and Bangla (`web/i18n/locales/en.json`, `bn.json`); the dashboard is English only.

## Approaches

**Events and purchases data**

- A. Count by GA4 event name at the gateway, per container per hour, flush to Redis as the request counter does, roll
  up into a new table in the API. Chosen: it mirrors `gateway/internal/usage` and `UsageRollup`, costs one map
  increment per request, and gives history at any range.
- B. Derive from the request log (last 1,000 entries per container in Redis). Rejected: a busy shop fills 1,000
  entries in minutes, so daily charts would be wrong.
- C. A tag or template in the customer's GTM container reporting purchases to Trackr. Rejected for now: it needs every
  customer to change their container.

Consequence of A, shown in the UI: events and purchases start from the day this ships, cover events sent in GA4's
format only, and purchases are a count, not revenue.

**Charts**: hand-drawn SVG components (chosen; no dependency, exact theme match) over a chart library (rejected: new
dependency, restyling work).

## Design

### 1. Dashboard (`/app`)

Above the container table, when the workspace has containers:

- **Quota card**: ring or bar with requests used of the plan limit, percent, reset date, and a projected month-end
  figure from the average of the days so far. Colours follow the existing limit states (warn, grace, blocked).
- **Requests chart**: bars per day; range 7, 30 or 90 days; container filter (all, or one).
- **Top events**: horizontal bars of the most frequent event names in the range.
- **Purchases**: bars per day of `purchase` events, with the range total.
- Empty states say when counting began, and that events come from GA4-format hits.

Data:

- Gateway: `internal/events` counter keyed `gw:events:<YYYYMMDDHH UTC>`, hash field `<public id>|<event>`. Names are
  capped as the request log caps them (64 bytes). At most 50 distinct names per container per hour; the rest count
  under `(other)`.
- API: table `usage_events_hourly` (`container_id`, `hour`, `event`, `count`; primary key on the three), rolled up by
  the same scheduled job as requests. Endpoint `GET /api/v1/workspaces/{workspace}/usage?days=7|30|90&container=<id>`
  returns the daily requests series, top events, daily purchases, and when event counting began. Any workspace member
  may read it; a container filter must belong to the workspace.
- Retention: hourly event rows older than 100 days are pruned.

### 2. Menubar

Product (How it works, Product tour, DNS diagnostics, WordPress plugin), Compare (Trackr vs Stape, plans side by
side), Resources (Setup guide, downloads, FAQ), then Pricing, language switch, Sign in, Start free. Dropdowns open on
hover and focus, close on Escape, and work by keyboard. Phones get a slide-out menu. Every link goes to a section or
page that exists.

### 3. Documentation

- Left sidebar: steps in groups (Get started, Connect your site, Go live), with a search box that filters them.
- Right rail on wide screens: "On this page" from the page's headings.
- Page header: breadcrumb, title, last-updated date.
- Body: copy buttons on code blocks, styled callouts for the existing blockquote notes.
- Docs home: a card per step with its time and summary.
- Previous and next links stay.

### 4. Homepage

- Hero shows the new dashboard (the retaken screenshot) in the browser frame.
- A tighter problem-and-fix section.
- The WooCommerce plugin's cash-on-delivery handling moves up, since it is the feature the Bangladesh evidence says
  matters most.
- Section order and copy otherwise stay; nothing is claimed that the product does not do.

### 5. Screenshots

Retake `web/public/screens/*.png` at 1440×900 from the local dashboard with example data after part 1, replacing the
13 December images used by "How it works" and "Product tour", and add one of the new dashboard overview.

## Left to the builder

Chart geometry, exact dropdown and sidebar styling within the theme, the grouping names of the docs steps, and the
example data used for screenshots.

## Testing

- Gateway: unit tests for the events counter (counting, cap, flush, restore on Redis error).
- API: feature tests for the rollup and the usage endpoint (series, filter, membership, another workspace's container).
- Web: unit tests for the chart data helpers and docs grouping/search; existing Playwright specs updated where the
  header or docs markup changes.
