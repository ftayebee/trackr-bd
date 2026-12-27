# Trackr BD Shopify app: design

Date: 2026-12-28. Source: the user's request to build a Shopify app for Trackr BD with the same features as the
WordPress plugin (`wordpress-plugin/trackr-bd`, 1.1.1), and their answers the same day.

## Intent

The landing page already lists Shopify. A Shopify shop should connect to its Trackr BD container the way a
WooCommerce shop does with the plugin: paste the container API key, enter the GTM ID, and get GTM from its own
tracking subdomain, the ecommerce dataLayer events, and orders sent from the server to the server container.
Success: a Shopify merchant installs the app, follows the steps the app shows, and sees the same events arrive in
web GTM and the same purchase in the server container as a WooCommerce shop running the plugin, so one GTM setup
guide serves both.

## Decisions the user made (28 Dec)

- **Same features as the WordPress plugin.** Where Shopify makes a feature impossible, the nearest Shopify
  equivalent replaces it (listed under Design).
- **"When the order is confirmed"** on Shopify means: the order is marked paid or fulfilled, whichever comes
  first, and never a cancelled order.
- **The design as proposed:** a hosted app in `shopify-app/`, three tabs like the plugin, checkout events through
  a custom pixel the merchant pastes, webhooks to the same `/trackr/wp` path in the same format.
- **Testing store:** a Shopify Partner account and development store are created in Chrome profile 9 with
  hivelabsbd@gmail.com.

## Calls made here (mine, to correct if wrong)

- **Stack:** Shopify's official React Router app template, TypeScript, Prisma with SQLite. The repo has no Node
  backend today; the template is what Shopify maintains and what the CLI, App Bridge and review expect.
- **The API key is not stored.** Only its last four characters and the connected container's name, status, region
  and URL are kept, which is all the plugin ever shows.
- **`item_id` defaults to the variant ID.** Every Shopify product has at least one variant and the product page
  always has one selected, and Meta's Shopify catalog uses the variant ID as the content ID.
- **`select_item` is a click on a product in a collection page**, GA4's own meaning. The plugin fires it on "Add to
  cart" in a list because WooCommerce lists have that button; most Shopify themes do not.
- **`item_brand` is the product's vendor**, `item_category` its product type.
- **`transaction_id` is always the Shopify order ID.** The checkout pixel is told the order's ID but not its
  number, and GA4 only counts the browser and server copies of a purchase once when both carry the same
  `transaction_id`. The plugin's order-number option is therefore left out.
- **A failed delivery is retried by Shopify.** When the server container does not accept a purchase or refund,
  the app answers Shopify with an error, and Shopify sends the same webhook again (up to 8 times over 4 hours).
  The plugin has no such retry; here it is free.
- **The checkout pixel adds two fields the plugin does not have:** `page_location` (the shop's checkout
  address, `https://shop/checkout`, without the checkout's token: see the anti-goals) and `cookies`. Shopify runs the pixel in a sandboxed frame where GTM sees neither, so tags need them as
  dataLayer values.
- **Leads:** Shopify's contact form and newsletter signup form replace Contact Form 7.
- **Dropped:** "Exclude GTM for user roles" (a storefront has no roles), the GTM4WP notice, the Bangla
  translation (the Shopify admin has no Bangla locale), the plugin update feed.
- **Deploy and App Store listing are later steps.** This work ends with the app running in a development store.

## Calls made after the builder check (mine, to correct if wrong)

- **Which orders are a Purchase.** Shopify's order webhooks fire for every order, however it was made. The app
  sends all of them except two kinds: point-of-sale orders (`source_name` is `pos`), and orders whose
  `processed_at` is more than two days old when the webhook arrives (a migration importing old orders). Orders
  typed into the admin and orders made by cash-on-delivery form apps are sent: many Bangladeshi shops take
  orders that way, and the plugin's "when confirmed" path also sends every order.
- **Orders that skip the cart have no shopper cookies.** "Buy it now" and express buttons start a checkout
  without the cart, so the cookie attribute never reaches those orders. This version accepts that, with one
  repair: when the order's landing address holds an `fbclid`, the app rebuilds `_fbc` from it
  (`fb.1.{order time in ms}.{fbclid}`). The fuller fix, the checkout pixel reporting cookies to the app's server
  for each checkout, is left out because it puts shopper identifiers in the app's database; it is the first
  thing to add if match quality on such orders matters.
- **`login` and `sign_up` with Shopify's new customer accounts.** New stores sign customers in on a Shopify-hosted
  page with no theme form. `login` is therefore "this browser was logged out on its last page and is logged in
  now", which works for both kinds of account. `sign_up` needs the theme's create-account form, so it only
  exists on shops using classic customer accounts; the Data Layer tab says so.
- **Webhook items carry less than storefront items.** An order webhook has no product type and no image, and
  reading them would need access to the shop's products, so `item_category` and `imageUrl` are left out there.
- **Hands-on testing** uses the development store `trackr-bd-test.myshopify.com` in the Partner organisation
  "HiveLabs BD". The account owner does three steps: the Shopify CLI login, switching on protected customer data,
  and pasting a container API key. Without them the work ends at passing automated tests and a checklist.

## Goals / non-goals / anti-goals

Goals: the app installs on a development store; General, Data Layer and Webhooks settings work; the storefront
pushes the plugin's events in the plugin's shape; the generated checkout pixel pushes `begin_checkout` and
`purchase`; purchase and refund webhooks reach the Trackr Webhook Client unchanged and the Purchases chart counts
server-only purchases; automated tests cover the logic that does not need a shop.

Non-goals: the App Store listing and review; production deploy on the VPS (a Dockerfile and compose service are
written, not run); a public docs page for Shopify; changes to the API, the gateway, the web app or the sGTM
template; headless (Hydrogen) storefronts; Shopify POS orders.

Anti-goals: a second webhook format or path that the existing Trackr Webhook Client cannot read. Editing theme
files through the API (Shopify rejects such apps). Storing customers' personal data in the app's database. A
Purchase counted twice by Meta because the browser and server copies carry different event IDs. Sending an
order-status link, which lets anyone holding it open the order, to an ad platform as the page URL.

## Approaches considered

**Where checkout events come from.** Theme code does not run in Shopify's checkout or thank-you page.
(a) A custom pixel the merchant pastes once under Settings → Customer events: it runs in a sandbox that may load
GTM, so it loads the same web container and pushes `begin_checkout` and `purchase` to it. This is Shopify's own
GTM tutorial and what Stape's app does. (b) An app pixel extension installed automatically: its sandbox is a web
worker with no page, so GTM cannot load in it; it could only post events straight to the server container, which
is a different product from the plugin's dataLayer. (c) Server webhooks only, no browser checkout events: no
`begin_checkout`, and the browser Pixel never sees a purchase. **Chosen: (a)**, with the server webhook as the
safety net exactly as in the plugin.

**Where the app's server lives.** (a) A new Node service from Shopify's template in `shopify-app/`, deployed
beside the API. (b) Routes in the Laravel API: no new service, but the embedded admin, session tokens, webhook
verification and CLI tooling would all be hand-written against a moving platform. (c) No server of our own:
impossible, since OAuth and webhooks need one. **Chosen: (a).**

**How the storefront reads its settings.** (a) The app copies the non-secret settings into an app-owned metafield
that the theme switch's Liquid reads, so pages make no request to our server. (b) The storefront script fetches
settings from our server on each page: a dependency in every page view and a delay before GTM. **Chosen: (a).**

**How the checkout pixel gets its settings.** A pasted custom pixel cannot read metafields. (a) The settings are
written into the generated code; when a setting that the code contains changes, the app says the code must be
copied again. (b) The pixel fetches settings from our server on each checkout: our server in the path of every
checkout. **Chosen: (a).**

## Design

### 1. Layout

```
shopify-app/
  app/                    the embedded admin and the webhook receiver (React Router)
  shared/                 pure TypeScript used by server, storefront script and pixel code
  storefront/             source of the storefront script and the pixel code
  extensions/trackr-theme/   theme app extension: one app embed ("Trackr BD")
  prisma/                 Session, ShopSettings, SentEvent
  tests/
deploy/Dockerfile.shopify, a `trackr-shopify` service in deploy/docker-compose.yml (not started by this work)
```

`shared/` holds everything that must behave the same in three places: event names, event IDs, phone numbers,
`item_id` building, the serving-path rules and the order-to-webhook mapping. A build step bundles `storefront/`
into the extension's `assets/trackr.js` and into the pixel code the admin shows.

### 2. Admin: three tabs, as the plugin

**General**

- Connect with Trackr BD: a password field and Connect. The server calls `GET {api}/api/v1/plugin/container` with
  the key as a Bearer token (`api` is `https://api.trackr.bd`, overridable by `TRACKR_API` for local work), with
  the plugin's three error messages (no key, 401, anything else or a non-https `server_url`). On success it saves
  the server URL, the container's `public_id`, `name`, `status`, `region` and the key's last four characters, and
  shows "Connected to {name} ({status}, {region}). Server URL set to {url}."
- GTM snippet: "On every page" (default), "Load GTM with consent", "Don't add GTM". The last still pushes the
  dataLayer events, as the plugin's Disable does.
- Web Google Tag Manager ID (`GTM-…`, required unless "Don't add GTM"), Server URL (https only, no trailing
  slash, empty loads GTM from Google), Tag serving path (the plugin's `sanitize_path` rules: a pasted full URL is
  cut to its path, `gtm.js` and empty mean none, anything else invalid is refused with the plugin's message).
- On save, the loader check: request the URL a visitor's browser would (`{server}/gtm.js?id={id}` or
  `{server}{path}/`), and warn with the plugin's three messages if it fails, does not answer 200, or answers
  without the container ID.
- Theme switch: whether the "Trackr BD" app embed is on in the live theme (asked through App Bridge's
  `shopify.app.extensions()`, which needs no extra access), and a button that opens the theme editor with it
  switched on (`…/admin/themes/current/editor?context=apps&activateAppId={client id}/{block handle}`). Nothing
  reaches the storefront until it is on.

**Data Layer**

- Add ecommerce Data Layer events (default on).
- Add user data to Data Layer events (default on).
- Decorate dataLayer event name (`_trackr`, default off).
- Track leads (default on), with "Forms that count as a lead": Contact form, Newsletter signup. None selected
  counts both.
- Phone number country: Automatic or one of the plugin's 14 countries. Automatic is the shop's country, else BD.
- Event names: one field per event in the plugin's list (`view_item_list`, `select_item`, `view_item`,
  `add_to_cart`, `remove_from_cart`, `view_cart`, `begin_checkout`, `purchase`, `sign_up`, `generate_lead`), same
  allowed characters, a name that equals the default is dropped. A custom name is pushed as typed, never with
  `_trackr`.
- Advanced: `item_id` (Variant ID, Product ID or SKU, with an optional prefix, and the preset
  `shopify_{country}_{product id}_{variant id}` that Google's Shopify feed uses); `item_sku` is the variant's SKU;
  `item_brand` (Vendor or none).
- Checkout pixel: the generated code, a Copy button, and the steps (Settings → Customer events → Add custom
  pixel → paste → Save → Connect). When settings the code contains have changed since it was last copied, a
  warning says to copy it again.

**Webhooks**

- Send webhooks to server GTM container (default on).
- Server GTM container URL (empty uses the General tab's server URL; orders go to its `/trackr/wp`).
- Purchase webhook (default on), When should Meta count a Purchase (At checkout / When the order is confirmed),
  Order paid webhook, Order fulfilled webhook, Refund webhook (default on). Texts follow the plugin's, with
  Shopify's order states in place of WooCommerce's.

Defaults follow the plugin's "new install on a shop" column.

### 3. Storefront: the theme switch

One app embed in the page head. Its Liquid prints the settings (from the app-owned metafield) and the page's
facts (page type, product with variants, collection with its first 10 products, cart, logged-in customer when
user data is on, shop currency and country) as JSON, pushes `login_state` (`logged-in` / `logged-out`) with no
event, prints the GTM snippet, and loads `trackr.js`.

GTM snippet: the plugin's own, including its guard that does nothing when the same container is already loading
and Google's path-mode URL when a serving path is set. With "Load GTM with consent" GTM starts once Shopify's
Customer Privacy API reports analytics or marketing consent, or a `consent` default/update in the dataLayer
grants `ad_storage` or `analytics_storage` (the plugin's rule), whichever happens first.

Events, in the plugin's shape (`event`, `event_id`, `ecomm_pagetype`, `ecommerce{currency, value, items[]}`,
`user_data` when on, `cart_state` when decorated), each preceded by `{ecommerce: null}`:

| Event | When |
|---|---|
| `view_item_list` | A collection page. Items: its first 10 products, with `item_list_id` and `item_list_name`. |
| `select_item` | A click on one of those products. |
| `view_item` | A product page, and again each time another variant is picked. |
| `add_to_cart` | The cart gained quantity: a product form, a quick-add or the Ajax cart API. |
| `remove_from_cart` | The cart lost quantity. |
| `view_cart` | The cart page. |
| `sign_up` | The first page after the theme's create-account form succeeds (classic customer accounts only). |
| `login` | The first page on which the visitor is logged in after a page on which they were not. |
| `generate_lead` | The page Shopify returns to after a contact or newsletter form is accepted, with `form_name` and, with user data on, the email and phone typed. A refused or spam-checked submission is not a lead. |

Cart changes are found by one mechanism: re-read the cart and compare it with the last known one. Two signals
start that comparison: Shopify's standard storefront event `shopify:cart:lines-update` (newer themes), and any
fetch, XHR or form request to `/cart/add`, `/cart/change`, `/cart/update` or `/cart/clear` (every theme). Both
signals for one change produce one comparison and so one event, and theme drawers and quick-add buttons are
covered.

Items: `item_name`, `item_brand`, `item_id`, `item_sku`, `price`, `imageUrl`, `item_variant` (variant title, left
out for "Default Title"), `item_category` (product type), `quantity`, `index`.

User data for a logged-in customer uses the plugin's keys (`customer_id`, `email`, `first_name`, `last_name`,
and `billing_*` from the default address), phones normalised by the plugin's rules for the address's country.

Shopper cookies: the script saves the tracking cookies the plugin saves on an order (`_fbp`, `_fbc`, `_ga`,
`FPID`, `FPLC`, `_gcl_aw`, `FPGCLAW`, `ttclid`, `_ttp` and the rest of its list, those present) into one cart
attribute, `__trackr_cookies`, as JSON, whenever they change. Shopify copies cart attributes onto the order, which
is how the order webhook gets them (`note_attributes`). The double underscore makes the attribute private:
hidden from the shopper at checkout, still on the order. Private attributes cannot be read back from the cart, so
the script remembers what it last wrote. If webhooks are off, nothing is written to the cart.

To verify in the development store before relying on it: that a private cart attribute reaches the order
webhook. If it does not, the name becomes `_trackr_cookies` (not private) and nothing else changes.

### 4. Checkout: the pasted pixel

Generated from the same shared code with the settings written in. Shopify runs it in a sandboxed frame, and only
once the visitor has given the consent the merchant set on the pixel, so the code does no consent waiting of its
own. It loads GTM from the same URL, then:

- `checkout_started` → `begin_checkout` (`ecomm_pagetype: basket`).
- `checkout_completed` → `purchase` (`ecomm_pagetype: purchase`, `transaction_id`, `value`, `tax`, `shipping`,
  `currency`, `coupon`, `discount_amount`, items, and with user data on the order's `user_data` including
  `new_customer` when Shopify tells the pixel), with `event_id` `purchase_{order id}`. Not pushed when Purchase
  waits for confirmation. If Shopify gives the pixel no order ID, the event gets a random ID.

Both events also carry `page_location` and `cookies` (read through the pixel's own cookie API). The order ID is
the numeric one in both places: any `gid://…/` prefix is cut off.

The pixel pushes nothing else: storefront pages are the theme switch's job, so no event is doubled.

### 5. Webhooks: Shopify to the server container

The app subscribes to order created, paid, fulfilled, partially fulfilled, and refund created, plus app
uninstalled and the three compliance topics. For each order event it loads the shop's settings and decides:

| Setting | Order created | Paid | Fulfilled (also partly) | Refund created |
|---|---|---|---|---|
| At checkout | `purchase` if Purchase is on | `order_paid` if that toggle is on | `order_completed` if that toggle is on | `refund` if on |
| When confirmed | nothing | `purchase` if Purchase is on, with `x-trackr-server-purchase: 1` | the same | `refund` if on |

- Every purchase-like event goes through "send once": a `SentEvent` row per shop and key (`purchase:{order id}`,
  `refund:{refund id}`). The row is written first, as a claim, so two webhooks for one order arriving together
  cannot both send; it is removed again if the server container does not answer 2xx. An order already sent is
  never sent again.
- A cancelled order sends nothing under "When confirmed". Point-of-sale orders and orders processed more than
  two days ago send nothing under either setting.
- Body: the plugin's `get_order_webhook_body` shape. `event`, `event_id` (`purchase_{order id}`;
  `refund_{order id}-{refund id}`), `ecommerce{transaction_id, affiliation:'', value, tax, shipping, currency,
  coupon, discount_amount, items[]}`, `user_data` with the plugin's `billing_*` / `shipping_*` / `customer_id` /
  `email` keys and normalised phones, `new_customer` on purchase (the customer's order count is 1, asked from
  the Admin API; a guest with no customer record counts as new), `user_agent`, `ip`, `page_location` (the
  storefront's address with path `/checkout`, never the order-status link), `cookies` from the
  `__trackr_cookies` order attribute (with `_fbc` rebuilt from the landing address's `fbclid` when missing),
  `client_id` from `_dcid` or else from `_ga`. Empty values are left out. Items have no `item_category` or
  `imageUrl`.
- Refunds: Shopify's refund webhook holds the refund but not the order's customer, so the order is fetched from
  the Admin API. The body carries the refunded amount as `value`, the refunded lines as `items`, the order's
  `transaction_id`, user data and cookies, and no `page_location`.
- Headers: `content-type: application/json`, `cache-control: no-cache`, `x-trackr-plugin-version: shopify-{version}`,
  and `x-trackr-server-purchase: 1` as above. Timeout 3 seconds.
- Shopify gets a 200 when there was nothing to send or the server container accepted, and a 503 when a send
  failed, which makes Shopify deliver the webhook again later. Subscriptions declared in the app's own
  configuration are not removed after repeated failures.
- Uninstall deletes the shop's sessions, settings and sent-event rows. The compliance requests are answered 200:
  the app holds no customer data; shop redact deletes whatever is left of the shop.

### 6. Data

`ShopSettings`: shop domain, the settings as JSON, the connected container, the key's last four characters, the
hash of the pixel code last copied. `SentEvent`: shop, key, time. `Session`: the template's.
The public part of the settings is mirrored to the app-owned metafield on every save.

### 7. Access

Scopes: `read_orders`, and `read_customers` for "first order?". Protected customer data: name, email, phone and
address, for sending the shop's own conversions to the shop's own server container. It is switched on in the Dev
Dashboard (Settings → Access requests); a development store gets the data as soon as that is saved, a public
listing needs Shopify's review.

Platform facts this rests on were read from Shopify's docs on 28 Dec 2026: app template on React Router 7 and
Polaris web components, Admin API 2026-10, webhook topics `orders/create`, `orders/paid`, `orders/fulfilled`,
`orders/partially_fulfilled`, `refunds/create`, 5-second webhook timeout, Customer Privacy API version 1.0.

## Testing

- Unit tests (Vitest) for everything in `shared/`: the phone rules against the plugin's own cases
  (`wordpress-plugin/tests/PhoneTest.php`), event names and IDs, `item_id`, the serving path, the order-to-body
  mapping from recorded Shopify payloads, and the decision table above including send-once.
- The webhook body is run through the real Trackr Webhook Client with the existing harness
  (`wordpress-plugin/sgtm-templates/test/harness.mjs`), to prove the client reads it.
- The storefront script and the pixel code run in a DOM test with a fake cart API and a fake pixel API.
- In the development store, by hand and in the browser: connect, save, switch the theme embed on, each storefront
  event in the dataLayer, the pixel's `begin_checkout` and `purchase`, a test order's webhook arriving at a
  catcher, and confirmed-timing with a cash-on-delivery order marked paid.

## Left to the builder

File and route names, the admin's exact layout and wording within the texts above, how the bundle is produced,
and how variant changes are detected across themes.
