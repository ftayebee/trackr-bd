# Trackr BD for Shopify

The Shopify counterpart of the Trackr BD WordPress plugin (`wordpress-plugin/trackr-bd`). It gives a Shopify shop what the plugin gives a WooCommerce shop:

- **GTM from the tracking subdomain.** The web GTM container loads from the shop's Trackr BD server URL (`{server}/gtm.js?id=GTM-…`, or a tag serving path), on every page, only after consent, or not at all.
- **The plugin's dataLayer events**, in the plugin's shape: `view_item_list`, `select_item`, `view_item`, `add_to_cart`, `remove_from_cart`, `view_cart`, `begin_checkout`, `purchase`, `login`, `sign_up`, `generate_lead`, with `event_id`, `user_data` and the plugin's naming options.
- **Order webhooks to the server container.** Purchases, paid and fulfilled orders, and refunds are posted to `{server}/trackr/wp` in the format the Trackr Webhook Client template (`wordpress-plugin/sgtm-templates/trackr-webhook-client.tpl`) already reads.

The design and the decisions behind it are in `docs/superpowers/specs/2026-12-28-shopify-app-design.md`.

## How it is put together

```
shopify-app/
  app/                  the embedded admin (General, Data Layer, Webhooks) and the webhook receiver
    routes/             app.*.tsx are the admin pages; webhooks.*.tsx receive Shopify's webhooks
    services/           what the pages and webhooks do (connect, save, forward orders, pixel code)
    models/             the two tables: a shop's settings, and keys of events already sent
    generated/          pixel-body.ts, written by the storefront build
  shared/               pure TypeScript used by the server, the storefront script and the pixel:
                        settings, event names, loader URL, phone numbers, items, cookies, order bodies
  storefront/           source of what runs in the shopper's browser
    head.ts             inline head script: settings, login state, GTM (with consent waiting)
    trackr.ts           the events script (lib/: cart, product, account, leads, cookies)
    pixel.ts            the checkout pixel (begin_checkout and purchase)
    build.mjs           bundles the three with esbuild
  extensions/trackr-theme/   the theme app extension: one app embed, "Trackr BD"
  prisma/               schema and migrations (SQLite)
  tests/                Vitest: unit tests, jsdom tests of the storefront code, a Liquid render of the
                        embed, and the real Webhook Client template reading the bodies we send
```

Three places run the same rules, which is why they live in `shared/`:

| Where | What | How it gets the settings |
| --- | --- | --- |
| Storefront pages | the app embed prints settings and page data, loads GTM, pushes events | an app-owned metafield (`trackr.config`), written on every save |
| Checkout and thank-you page | a custom pixel the merchant pastes once | the settings are inside the pasted code |
| Shopify's servers → ours | order and refund webhooks, forwarded to the server container | the database |

A purchase is sent by the browser (the pixel) and by the server (the webhook) with the same `event_id`, `purchase_{order id}`, so Meta counts it once. With "When the order is confirmed" chosen, only the server sends it, once the order is paid or fulfilled.

## Working on it

Needs Node 22.20+ or 24.5+.

```shell
npm install
npm test             # all tests
npm run typecheck
npm run build        # also rebuilds the storefront bundles
```

To run it against a development store you need the Shopify CLI and access to the Partner organization that owns the app:

```shell
npm run dev          # shopify app dev: tunnel, admin, theme extension preview
```

`shopify.app.toml` has an empty `client_id` until the app is created or linked (`npm run config:link`).

### The generated files

`npm run build:storefront` bundles the browser code and writes three files that are committed:

- `extensions/trackr-theme/snippets/trackr-head.liquid` from `storefront/head.ts`
- `extensions/trackr-theme/assets/trackr.js` from `storefront/trackr.ts`
- `app/generated/pixel-body.ts` from `storefront/pixel.ts`

Do not edit them. Change the source, run `npm run build:storefront`, and commit both. A test (`tests/generated.test.ts`) fails when a committed bundle is older than its source. `npm run build` runs the storefront build first.

### Checking GraphQL against Shopify's schema

`npm run graphql-codegen` validates every Admin API query in `app/` against the `2026-10` schema. The types it writes to `app/types/` are git-ignored.

## What a merchant does

1. Install the app and open it. On **General**, paste the container API key from Trackr BD and press Connect (this fills in the server URL), enter the web GTM container ID, and save.
2. In the **Theme** section, press the button to open the theme editor with the Trackr BD app embed switched on, and save the theme. Nothing reaches the storefront until this is on.
3. On **Data Layer**, copy the checkout pixel code, then in Shopify admin open Settings → Customer events → Add custom pixel, paste it, save, and connect. Copy it again after changing settings; the app warns when the pasted code is out of date.
4. In the server GTM container, import the Trackr Webhook Client (the same template the WordPress plugin uses) so orders and refunds are received.

## What is stored

Per shop: the settings, the connected container's name, status, region and URL, the last four characters of the API key (the key itself is used once and not kept), the shop's country, a hash of the pixel code last copied, and keys of events already sent so an order is forwarded once. No customer personal data is stored. Uninstalling the app, or Shopify's `shop/redact` request, deletes all of it.

## Needs the Partner account owner

- **Shopify CLI login** (`shopify app dev`, `shopify app deploy`): signs in as the Partner account.
- **Protected customer data**: in the Dev Dashboard, the app must request access to customer data (name, email, phone, address) for order webhooks to carry it. Without it the webhooks still go out, without those fields.
- **App Store listing**, if the app is to be public: listing, review and the compliance questionnaire.

## Deploy

Live at `https://shopify.trackr.bd` since 28 December 2026, on the same server as the rest of Trackr BD:

- `deploy/Dockerfile.shopify` builds the image (build context is the repo root).
- `deploy/docker-compose.shopify.yml` runs it as `trackr-shopify` at `shopify.trackr.bd` behind the host's Traefik. It is a separate file so the usual deploy command does not start it.
- `deploy/.env.shopify.example` lists the variables; copy it to `deploy/.env.shopify` on the server.

The container sits on a Docker network of its own (`trackr-shopify-edge`), because it sends requests to addresses merchants type in: the server URL must be a public `https://` host name on the default port, every address it resolves to must be public, and redirects are not followed (`app/services/guarded-fetch.server.ts`).

Each webhook writes one line to the container log, with the shop, the topic, the order ID and what became of it (`sent`, `already-sent`, `failed`, or `skipped` with the reason), and nothing about the shopper:

```
trackr webhook shop=example.myshopify.com topic=orders/paid order=5512 event=purchase outcome=sent
```

To release a change, on the server:

```
cd /opt/trackr && git pull --ff-only origin deploy-vps
cd deploy && docker compose -f docker-compose.shopify.yml up -d --build
```

A change to `shopify.app.toml` or to the theme extension also needs `shopify app deploy`, which releases a new app version to Shopify.

Three things live outside the repo:

- DNS: `shopify.trackr.bd` is an A record to the server (Cloudflare, DNS only), so Traefik can get its certificate.
- Shopify's IP allowlist: the network policy "Trackr BD" in the Partner organization's settings is enforced and allows only the server's address. Shopify answers the app's Admin API calls from any other address with 403, so a move to another server needs the new address added there first.
- The database is one SQLite file on the `trackr-shopify_trackr-shopify-data` volume; back it up with the rest.

The App Store listing's text and images are in [`store-listing/`](store-listing/listing.md).

## Not covered

- Shopify POS orders are not sent. Neither are imported orders (created in Shopify more than two days after they were processed) or a new-order webhook that arrives more than two days late. Paid and fulfilled webhooks have no time limit, so a cash on delivery order confirmed a week later still sends its purchase.
- With "When the order is confirmed", a refund is sent only for an order whose purchase was sent.
- Amounts are in the currency the shopper paid in, the same as the checkout pixel reports.
- "Buy it now" orders skip the cart, so they arrive without the shopper's cookies; `_fbc` is rebuilt from the `fbclid` of the landing address when there is one.
- `sign_up` needs classic customer accounts. `login` works with both.
- Webhook items carry no `item_category` or image: Shopify's order webhook does not include them.
