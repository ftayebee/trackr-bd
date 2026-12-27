# Trackr BD Shopify App Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Shopify app in `shopify-app/` that gives a Shopify shop what the Trackr BD WordPress plugin gives a WooCommerce shop: GTM from the tracking subdomain, the plugin's dataLayer events, and order webhooks to the server container.

**Architecture:** Shopify's React Router app template (embedded admin, Prisma on SQLite, webhook receiver). Everything that must behave the same on the server, in the storefront and in the checkout pixel lives in `shared/` as pure TypeScript and is bundled by esbuild into a theme app extension (one app embed) and into the custom-pixel code the admin shows. Settings are stored per shop and mirrored into an app-owned metafield the embed's Liquid reads.

**Tech Stack:** Node 22.20+/24.5+, TypeScript, React Router 7, `@shopify/shopify-app-react-router` 4, Polaris web components, Prisma 6 + SQLite, Vitest + jsdom + liquidjs, esbuild.

**Spec:** `docs/superpowers/specs/2026-12-28-shopify-app-design.md`. Read it first; this plan only adds what the spec leaves open.

## Global Constraints

- All app code lives in `shopify-app/`. Outside it, only `deploy/Dockerfile.shopify` and `deploy/docker-compose.shopify.yml` are added. Nothing in `api/`, `gateway/`, `web/` or `wordpress-plugin/` changes.
- Start from the template at `github.com/Shopify/shopify-app-template-react-router` (main, commit `df65c99`); keep its dependency versions.
- Admin API: GraphQL only, version `2026-10`. Scopes: `read_orders,read_customers`.
- Webhooks go to `{server URL}/trackr/wp` with headers `content-type: application/json`, `cache-control: no-cache`, `x-trackr-plugin-version: shopify-{package.json version}`, and `x-trackr-server-purchase: 1` on a server-only purchase. Timeout 3000 ms.
- Event names, in this order: `view_item_list`, `select_item`, `view_item`, `add_to_cart`, `remove_from_cart`, `view_cart`, `begin_checkout`, `purchase`, `sign_up`, `generate_lead`. Decoration suffix `_trackr`.
- Money in dataLayer events and webhook bodies is a number rounded to 2 decimals (the plugin sends 2-decimal strings; numbers work in every tag that accepts those).
- `transaction_id` is the numeric Shopify order ID as a string. Purchase `event_id` is `purchase_{order id}`; refund `refund_{order id}-{refund id}`; any other `{plugin event name}_{16 hex}`.
- The database holds no customer personal data: settings, a connected container's name/status/region/URL, the API key's last four characters, and sent-event keys only.
- `npm test`, `npm run typecheck` and `npm run build` pass at the end of every task. Commit after every task: `feat(shopify): …`, ending with the `Co-Authored-By` line the session uses.
- User-facing texts are English and follow the plugin's wording (`wordpress-plugin/trackr-bd/includes/class-trackr-bd-admin-settings-*.php`, `class-trackr-bd-connect.php`, `class-trackr-bd-gtm-loader.php`) with Shopify's terms in place of WordPress and WooCommerce ones.

## Review Focus

1. **An order webhook with customer fields missing or null** (protected customer data not granted, or a guest): the body is still sent, without those keys, and nothing throws. Test in Task 5.
2. **A variant with no SKU while `item_id` is set to SKU:** `item_id` is the variant ID, never the prefix alone. Test in Task 4.
3. **The cart emptied by a finished checkout:** no `remove_from_cart` for every line on the next storefront page. Test in Task 10.
4. **Two webhooks for one order arriving together** (`orders/create` and `orders/paid` on a card payment): one send. Test in Task 7.
5. **Sloppy General settings:** a server URL with a trailing slash or `http://`, a serving path pasted as a full URL, a GTM ID in lower case with spaces. Each is normalised or refused, and the loader URL never contains `//gtm.js`. Test in Task 2.

---

## File Structure

```
shopify-app/
  package.json  tsconfig.json  vite.config.ts  vitest.config.ts  shopify.app.toml  shopify.web.toml  README.md
  prisma/schema.prisma  prisma/.env  prisma/migrations/
  shared/        events.ts  loader.ts  settings.ts  phone.ts  items.ts  cookies.ts  order.ts  decide.ts
  storefront/    types.ts  head.ts  trackr.ts  pixel.ts  pixel-core.ts  build.mjs
                 lib/push.ts  lib/items.ts  lib/cart.ts  lib/product.ts  lib/account.ts  lib/leads.ts  lib/cookies.ts
  app/           shopify.server.ts  db.server.ts  root.tsx  routes.ts  entry.server.tsx
    models/      settings.server.ts  sent-event.server.ts
    services/    forward.server.ts  orders.server.ts  admin-queries.server.ts  metafield.server.ts
                 connect.server.ts  loader-check.server.ts  pixel-code.server.ts
    generated/   pixel-body.ts            (written by storefront/build.mjs, committed)
    routes/      app.tsx  app._index.tsx  app.data-layer.tsx  app.webhooks.tsx
                 webhooks.orders.tsx  webhooks.refunds.tsx  webhooks.compliance.tsx
                 webhooks.app.uninstalled.tsx  webhooks.app.scopes_update.tsx  (+ the template's auth and _index routes)
  extensions/trackr-theme/
    shopify.extension.toml  blocks/trackr.liquid
    snippets/trackr-head.liquid  assets/trackr.js     (both written by storefront/build.mjs, committed)
  tests/         *.test.ts  fixtures/  helpers/
```

`shared/` imports nothing from `app/` or `storefront/` and uses no Node or DOM API, so all three bundles can use it.

---

### Task 1: Scaffold the app

**Files:**
- Create: `shopify-app/**` from the template; `shopify-app/vitest.config.ts`; `shopify-app/tests/smoke.test.ts`; `shopify-app/prisma/.env`
- Remove from the copy: `.git`, `.github`, `.claude`, `.cursor`, `.gemini`, `.mcp.json`, `AGENTS.md`, `CLAUDE.md`, `CHANGELOG.md`, `app/routes/app.additional.tsx`, `app/routes/webhooks.products.update.tsx`

- [ ] **Step 1:** Copy the template into `shopify-app/` without the files above. In `package.json` set `"name": "trackr-bd-shopify"`, `"version": "1.0.0"`; add devDependencies `vitest`, `jsdom`, `liquidjs`, `esbuild`; add scripts `"test": "vitest run"`, `"build:storefront": "node storefront/build.mjs"`, `"prebuild": "npm run build:storefront"`. In `.gitignore` delete the `package-lock.json` line (the lock file is committed) and add `!/prisma/.env` and `/prisma/*.sqlite*`.
- [ ] **Step 2:** `prisma/schema.prisma`: datasource `url = env("DATABASE_URL")`. `prisma/.env`: `DATABASE_URL="file:dev.sqlite"` (not a secret; a real environment variable overrides it in production).
- [ ] **Step 3:** `shopify.app.toml`: `name = "Trackr BD"`, `client_id = ""`, `scopes = "read_orders,read_customers"`, keep `[webhooks] api_version = "2026-10"` with only the `app/uninstalled` and `app/scopes_update` subscriptions, delete the `[events]` block. Rename `shopify.web.toml.liquid` to `shopify.web.toml` with `predev = "npx prisma generate"` and `dev = "npx prisma migrate deploy && npm exec react-router dev"`.
- [ ] **Step 4:** `app/routes/app.tsx` nav: `General` → `/app`, `Data Layer` → `/app/data-layer`, `Webhooks` → `/app/webhooks`. Replace `app/routes/app._index.tsx` with a page that only renders `<s-page heading="Trackr BD">` (later tasks fill it); add the two other routes as the same stub.
- [ ] **Step 5:** `vitest.config.ts`: `environment: 'node'`, `include: ['tests/**/*.test.ts']`, `env: { DATABASE_URL: 'file:./test.sqlite' }`. `tests/smoke.test.ts`: `expect(1 + 1).toBe(2)`.
- [ ] **Step 6:** Run `npm install`, `npx prisma generate`, `npm test`, `npm run typecheck`, `npm run build`. Expected: all exit 0. (`build:storefront` does not exist until Task 9: make `storefront/build.mjs` a file that exits 0 for now.)
- [ ] **Step 7:** Commit `feat(shopify): scaffold the app from Shopify's React Router template`.

### Task 2: Settings, event names and the GTM loader URL

**Files:**
- Create: `shared/events.ts`, `shared/loader.ts`, `shared/settings.ts`
- Test: `tests/events.test.ts`, `tests/loader.test.ts`, `tests/settings.test.ts`

**Interfaces — Produces:**

```ts
// shared/events.ts
export const EVENT_NAMES = [/* the ten names, in the Global Constraints order */] as const;
export type EventName = (typeof EVENT_NAMES)[number];
export const DECORATION = '_trackr';
export interface Naming { decorate: boolean; eventNames: Partial<Record<EventName, string>> }
export function eventName(n: Naming, name: EventName | 'login'): string;   // override > name+'_trackr' > name
export function eventId(name: string, seed?: string | number): string;     // name → [A-Za-z0-9_], seed → [A-Za-z0-9_.-]; no seed: 16 random hex
export function sanitizeEventNames(input: unknown): Partial<Record<EventName, string>>;
//   per known event: strip chars outside [A-Za-z0-9_ .:-], trim; drop '' and a name equal to the default

// shared/loader.ts
export interface Loader { base: string; appendId: boolean }
export const GOOGLE_LOADER: Loader;   // { base: 'https://www.googletagmanager.com/gtm.js?id=', appendId: true }
export function sanitizeServerUrl(v: unknown): string;                       // trimmed, https:// only, no trailing '/', else ''
export function sanitizeGtmId(v: unknown): string;                           // trimmed, upper-cased; '' unless /^GTM-[A-Z0-9]+$/
export function sanitizeServingPath(v: unknown, serverUrl?: string): string | null;
//   port of Trackr_BD_Gtm_Loader::sanitize_path: '' for none, '/abc' for a path, null when invalid
export function loader(s: { serverUrl: string; servingPath: string }): Loader;
//   no serverUrl → GOOGLE_LOADER; path → { base: `${serverUrl}${path}/`, appendId: false }; else { base: `${serverUrl}/gtm.js?id=`, appendId: true }
export function loaderUrl(s: { serverUrl: string; servingPath: string }, gtmId: string): string;

// shared/settings.ts
export type Placement = 'code' | 'consent' | 'disable';
export type PurchaseTiming = 'checkout' | 'confirmed';
export type ItemIdSource = 'variant_id' | 'product_id' | 'sku' | 'shopify_feed';
export type LeadForm = 'contact' | 'newsletter';
export interface Settings {
  placement: Placement; gtmId: string; serverUrl: string; servingPath: string;
  ecommerce: boolean; userData: boolean; decorate: boolean; leads: boolean; leadForms: LeadForm[];
  phoneCountry: string; eventNames: Partial<Record<EventName, string>>;
  itemIdSource: ItemIdSource; itemIdPrefix: string; itemBrand: 'vendor' | 'none';
  webhooks: boolean; webhookUrl: string; webhookPurchase: boolean; purchaseTiming: PurchaseTiming;
  webhookPaid: boolean; webhookFulfilled: boolean; webhookRefund: boolean;
}
export const DEFAULT_SETTINGS: Settings;
//   placement 'code'; ecommerce, userData, leads, webhooks, webhookPurchase, webhookRefund true; decorate, webhookPaid,
//   webhookFulfilled false; itemIdSource 'variant_id'; itemBrand 'vendor'; purchaseTiming 'checkout'; strings '', arrays/objects empty
export function parseSettings(json: string | null | undefined): Settings;    // defaults ← stored; junk or wrong types fall back per key
export function sanitizeGeneral(form: Record<string, unknown>, current: Settings): { settings: Settings; errors: string[] };
export function sanitizeDataLayer(form: Record<string, unknown>, current: Settings): Settings;
export function sanitizeWebhooks(form: Record<string, unknown>, current: Settings): Settings;
export function webhookEndpoint(s: Settings): string | null;                 // (webhookUrl || serverUrl) + '/trackr/wp'; null when both ''
export interface PublicConfig {
  v: 1; placement: Placement; gtmId: string; loader: Loader;
  ecommerce: boolean; userData: boolean; decorate: boolean; leads: boolean; leadForms: LeadForm[];
  phoneCountry: string;      // the setting, else shopCountry, else 'BD'
  shopCountry: string; eventNames: Partial<Record<EventName, string>>;
  itemIdSource: ItemIdSource; itemIdPrefix: string; itemBrand: 'vendor' | 'none';
  cookies: boolean;          // webhooks on and webhookEndpoint() not null
  purchaseTiming: PurchaseTiming;
}
export function publicConfig(s: Settings, shopCountry: string): PublicConfig;
```

Form values arrive as strings (`'on'` for a ticked checkbox, absent when unticked; `leadForms` and `eventNames[...]` as repeated/bracketed keys the route turns into an array and an object before calling).

`sanitizeGeneral` errors, exact text: `'Web Google Tag Manager ID: This field is required.'` (empty or invalid ID while placement is not `disable`; the stored ID is kept) and `'Tag serving path: use only the path shown in GTM, such as /abc123.'` (the stored path is kept). `itemIdPrefix` keeps `[A-Za-z0-9_.-]` only, max 40 characters.

- [ ] **Step 1: Write the failing tests.** Cover at least:

```ts
// events
expect(eventName({ decorate: false, eventNames: {} }, 'view_item')).toBe('view_item');
expect(eventName({ decorate: true, eventNames: {} }, 'view_item')).toBe('view_item_trackr');
expect(eventName({ decorate: true, eventNames: { generate_lead: 'Lead' } }, 'generate_lead')).toBe('Lead');
expect(eventName({ decorate: true, eventNames: {} }, 'login')).toBe('login_trackr');
expect(eventId('purchase', 5512)).toBe('purchase_5512');
expect(eventId('view_item')).toMatch(/^view_item_[0-9a-f]{16}$/);
expect(sanitizeEventNames({ purchase: ' Purchase<script> ', view_item: 'view_item', bogus: 'x' })).toEqual({ purchase: 'Purchasescript' });
// loader (Review Focus 5)
expect(sanitizeServerUrl(' https://data.shop.com/ ')).toBe('https://data.shop.com');
expect(sanitizeServerUrl('http://data.shop.com')).toBe('');
expect(sanitizeGtmId(' gtm-abc123 ')).toBe('GTM-ABC123');
expect(sanitizeGtmId('G-123')).toBe('');
expect(sanitizeServingPath('https://data.shop.com/abc123/', 'https://data.shop.com')).toBe('/abc123');
expect(sanitizeServingPath('gtm.js')).toBe('');
expect(sanitizeServingPath('/a b')).toBeNull();
expect(loaderUrl({ serverUrl: 'https://data.shop.com', servingPath: '' }, 'GTM-ABC123')).toBe('https://data.shop.com/gtm.js?id=GTM-ABC123');
expect(loaderUrl({ serverUrl: 'https://data.shop.com', servingPath: '/abc123' }, 'GTM-ABC123')).toBe('https://data.shop.com/abc123/');
expect(loaderUrl({ serverUrl: '', servingPath: '/abc123' }, 'GTM-ABC123')).toBe('https://www.googletagmanager.com/gtm.js?id=GTM-ABC123');
// settings
expect(parseSettings('not json')).toEqual(DEFAULT_SETTINGS);
expect(parseSettings('{"decorate":"yes","gtmId":"GTM-A1"}')).toMatchObject({ decorate: false, gtmId: 'GTM-A1' });
expect(sanitizeGeneral({ placement: 'code', gtmId: '' }, DEFAULT_SETTINGS).errors).toEqual(['Web Google Tag Manager ID: This field is required.']);
expect(sanitizeGeneral({ placement: 'disable', gtmId: '' }, DEFAULT_SETTINGS).errors).toEqual([]);
expect(webhookEndpoint({ ...DEFAULT_SETTINGS, serverUrl: 'https://data.shop.com' })).toBe('https://data.shop.com/trackr/wp');
expect(webhookEndpoint(DEFAULT_SETTINGS)).toBeNull();
expect(publicConfig(DEFAULT_SETTINGS, 'US')).toMatchObject({ phoneCountry: 'US', cookies: false, loader: GOOGLE_LOADER });
expect(JSON.stringify(publicConfig({ ...DEFAULT_SETTINGS, webhookUrl: 'https://x.y' }, ''))).not.toContain('webhookUrl');
```

- [ ] **Step 2:** Run `npm test`. Expected: FAIL, modules not found.
- [ ] **Step 3:** Implement the three files to the signatures above.
- [ ] **Step 4:** Run `npm test && npm run typecheck`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(shopify): settings, event names and loader URL rules`.

### Task 3: Phone numbers

**Files:**
- Create: `shared/phone.ts`
- Test: `tests/phone.test.ts`

**Interfaces — Produces:**

```ts
export const PHONE_COUNTRIES: Record<string, readonly [code: string, trunk: string, min: number, max: number]>; // the plugin's 14
export function sanitizePhoneCountry(v: unknown): string;                       // a listed country or ''
export function normalizePhone(raw: string, country: string, defaultCountry?: string): string;  // defaultCountry 'BD' when omitted
export function normalizeUserDataPhones<T extends Record<string, unknown>>(data: T, defaultCountry: string): Partial<T>;
//   every string key ending in 'phone'; its country is `${prefix}country`, else billing_country, else defaultCountry; '' values dropped
```

A line-for-line port of `Trackr_BD_Phone` and `Trackr_BD_Helpers::normalize_bd_phone` / `normalize_user_data_phones`.

- [ ] **Step 1: Write the failing test.** `test.each` over all 31 rows of `phones()` in `wordpress-plugin/tests/PhoneTest.php` (same raw, country, expected), plus that file's three `normalize_user_data_phones` tests and its `sanitize_country` test.
- [ ] **Step 2:** Run `npm test -- phone`. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run `npm test -- phone`. Expected: 35+ passing.
- [ ] **Step 5:** Commit `feat(shopify): phone numbers with country codes, as the plugin writes them`.

### Task 4: Item IDs and cookies

**Files:**
- Create: `shared/items.ts`, `shared/cookies.ts`
- Test: `tests/items.test.ts`, `tests/cookies.test.ts`

**Interfaces — Produces:**

```ts
// shared/items.ts
export interface ItemIdConfig { itemIdSource: ItemIdSource; itemIdPrefix: string; shopCountry: string }
export function itemId(c: ItemIdConfig, p: { productId: string | number; variantId?: string | number | null; sku?: string | null }): string;
export function money(v: unknown): number;                // Number(v) rounded to 2 decimals; not finite → 0
export function numericId(v: unknown): string;            // 'gid://shopify/Order/123?x=1' → '123', 123 → '123', null → ''

// shared/cookies.ts
export const COOKIE_ATTRIBUTE = '__trackr_cookies';
export const COOKIE_NAMES: readonly string[];             // every name in Trackr_BD_Helpers::get_request_cookies()
export function pickCookies(all: Record<string, string | null | undefined>): Record<string, string>;  // listed names with a value
export function parseCookieAttribute(v: unknown): Record<string, string>;   // JSON string → listed names, string values ≤ 500 chars; else {}
export function clientId(c: Record<string, string>): string | undefined;    // _dcid, else '111.222' from _ga 'GA1.1.111.222'
export function fbcFromLanding(landingSite: string | null | undefined, timeMs: number): string | undefined; // 'fb.1.{timeMs}.{fbclid}'
```

`itemId`: `variant_id` → prefix + (variantId ?? productId); `product_id` → prefix + productId; `sku` → prefix + (sku, else variantId, else productId); `shopify_feed` → `shopify_{shopCountry || 'BD'}_{productId}_{variantId}`, no prefix.

- [ ] **Step 1: Write the failing tests:**

```ts
const c = { itemIdSource: 'variant_id', itemIdPrefix: '', shopCountry: 'BD' } as const;
expect(itemId(c, { productId: 10, variantId: 77 })).toBe('77');
expect(itemId(c, { productId: 10 })).toBe('10');
expect(itemId({ ...c, itemIdSource: 'sku', itemIdPrefix: 'wc_' }, { productId: 10, variantId: 77, sku: 'TSHIRT-M' })).toBe('wc_TSHIRT-M');
expect(itemId({ ...c, itemIdSource: 'sku', itemIdPrefix: 'wc_' }, { productId: 10, variantId: 77, sku: '' })).toBe('wc_77'); // Review Focus 2
expect(itemId({ ...c, itemIdSource: 'shopify_feed', itemIdPrefix: 'x' }, { productId: 10, variantId: 77 })).toBe('shopify_BD_10_77');
expect(money('2440.005')).toBe(2440.01); expect(money(undefined)).toBe(0);
expect(numericId('gid://shopify/OrderIdentity/5512')).toBe('5512');
expect(parseCookieAttribute('{"_fbp":"fb.1.1.2","evil":"x","_ga":5}')).toEqual({ _fbp: 'fb.1.1.2' });
expect(parseCookieAttribute('{oops')).toEqual({});
expect(clientId({ _ga: 'GA1.1.111.222' })).toBe('111.222');
expect(clientId({ _dcid: 'abc', _ga: 'GA1.1.111.222' })).toBe('abc');
expect(fbcFromLanding('/products/x?fbclid=AbC_1&utm=1', 1700000000000)).toBe('fb.1.1700000000000.AbC_1');
expect(fbcFromLanding('/products/x', 1)).toBeUndefined();
```

- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement. **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): item IDs and the shopper cookie attribute`.

### Task 5: Orders to webhook bodies, and which events to send

**Files:**
- Create: `shared/order.ts`, `shared/decide.ts`, `tests/fixtures/order-cod.json`, `tests/fixtures/order-redacted.json`, `tests/fixtures/refund.json`, `tests/helpers/webhook-client.ts`
- Test: `tests/order.test.ts`, `tests/decide.test.ts`, `tests/webhook-client.test.ts`

**Interfaces — Consumes:** `Settings` (Task 2), `normalizeUserDataPhones` (Task 3), `itemId`, `money`, `numericId`, `parseCookieAttribute`, `clientId`, `fbcFromLanding`, `COOKIE_ATTRIBUTE` (Task 4), `eventId` (Task 2).

**Interfaces — Produces:**

```ts
// shared/order.ts
export interface AddressLike { first_name?: string; last_name?: string; company?: string; address1?: string; address2?: string;
  city?: string; province_code?: string; zip?: string; country_code?: string; phone?: string }
export interface OrderItem { product_id: string; variant_id: string; sku: string; title: string; variant_title: string;
  vendor: string; quantity: number; price: number; discount: number }     // price: unit price; discount: for the whole line
export interface OrderLike {
  id: string; currency: string; total: number; tax: number; shipping: number; discount: number; coupons: string[];
  email?: string; phone?: string;
  customer?: { id: string; email?: string; first_name?: string; last_name?: string; phone?: string };
  billing?: AddressLike; shipping_address?: AddressLike; items: OrderItem[];
  attributes: Record<string, string>; ip?: string; user_agent?: string; storefront_origin?: string; landing_site?: string;
  source_name?: string; processed_at?: string; created_ms: number; cancelled: boolean;
}
export function fromRestOrder(payload: unknown): OrderLike | null;        // the webhook's JSON; null without an id
export interface BodyOptions { settings: Settings; shopCountry: string; newCustomer?: boolean }
export type WebhookBody = Record<string, unknown>;
export function orderBody(o: OrderLike, event: 'purchase' | 'order_paid' | 'order_completed', opt: BodyOptions): WebhookBody;
export function refundBody(o: OrderLike, refundPayload: unknown, opt: BodyOptions): WebhookBody | null;  // null without a refund id

// shared/decide.ts
export function normalizeTopic(t: string): string;                         // 'ORDERS_PARTIALLY_FULFILLED' and 'orders/partially_fulfilled' → 'orders/partially_fulfilled'
export interface Decision { event: 'purchase' | 'order_paid' | 'order_completed'; serverOnly: boolean }
export function decide(topic: string, s: Settings, o: OrderLike, nowMs: number): Decision | null;
```

Field sources for `fromRestOrder` are the names listed in spec §5 and confirmed for API 2026-10: `total_price`, `total_tax`, `total_shipping_price_set.shop_money.amount`, `total_discounts`, `discount_codes[].code`, `email` (else `contact_email`), `phone`, `customer`, `billing_address`, `shipping_address`, `line_items[]` (`price`, `quantity`, discount = sum of `discount_allocations[].amount`), `note_attributes[]` → `attributes`, `browser_ip` (else `client_details.browser_ip`), `client_details.user_agent`, origin of `order_status_url`, `landing_site`, `source_name`, `processed_at`, `created_at`, `cancelled_at`.

`orderBody` keys, exact: `event`, `event_id`, `ecommerce{transaction_id, affiliation: '', value, tax, shipping, currency, coupon (codes joined by ','), discount_amount, items[]}`, `user_data`, `user_agent`, `ip`, `page_location` (`{storefront_origin}/checkout`), `cookies`, `client_id`. Item keys: `item_name`, `item_brand` (vendor, only when the setting is `vendor`), `item_id`, `item_sku`, `price` (unit price minus the line's discount per unit), `discount`, `item_variant` (left out when empty or `Default Title`), `quantity`, `index` (from 1). `user_data` keys are the plugin's `get_order_user_data`: `customer_id`, `billing_first_name`, `billing_last_name`, `billing_address` (`address1 address2`), `billing_postcode`, `billing_country`, `billing_state`, `billing_city`, `billing_email`, `billing_phone`, the same eight `shipping_*` plus `shipping_company`, and `email`, `first_name`, `last_name` from the customer; `billing_email` is the order's email; `billing_phone` is the billing address's phone, else the order's, else the customer's; a missing billing address is filled from the shipping address. Phones are normalised; `new_customer` is `'true'`/`'false'` on `purchase` only and only when `opt.newCustomer` is defined. Cookies: `parseCookieAttribute` of the `__trackr_cookies` attribute, else of `_trackr_cookies`; `_fbc` from `fbcFromLanding(landing_site, created_ms)` when absent. Every key whose value is `''`, `undefined`, `null`, an empty object or an empty array is left out, except `affiliation`.

`refundBody`: `event: 'refund'`, `event_id: refund_{order id}-{refund id}`, `value` = sum of `transactions[]` with `kind: 'refund'` and `status: 'success'`, else sum of `refund_line_items[]` `subtotal + total_tax`; `items` from `refund_line_items[].line_item` with the refunded `quantity`; `currency`, `transaction_id`, `user_data`, `cookies`, `client_id`, `ip`, `user_agent` from the order; no `page_location`.

`decide`, in this order: `!s.webhooks` → null; `o.source_name === 'pos'` → null; `o.processed_at` more than 48 hours before `nowMs` → null; then

| topic | `checkout` timing | `confirmed` timing |
|---|---|---|
| `orders/create` | `webhookPurchase` → `{purchase, false}` | null |
| `orders/paid` | `webhookPaid` → `{order_paid, false}` | `webhookPurchase && !o.cancelled` → `{purchase, true}` |
| `orders/fulfilled`, `orders/partially_fulfilled` | `webhookFulfilled` → `{order_completed, false}` | `webhookPurchase && !o.cancelled` → `{purchase, true}` |
| anything else | null | null |

Fixtures are written by hand to the 2026-10 payload shape: `order-cod.json` is a Dhaka cash-on-delivery order (id `5512`, BDT, one line of 2 units at 1190.00 with a 100.00 discount allocation, shipping 60.00, phone `01712-345678`, `note_attributes` holding `__trackr_cookies` with `_fbp` and `_ga`, `landing_site` with an `fbclid`, `source_name: "web"`, `financial_status: "pending"`); `order-redacted.json` is the same order with `email`, `phone`, `customer`, `billing_address`, `shipping_address`, `client_details`, `browser_ip` null and `note_attributes` empty. Task 14 replaces them with payloads recorded from the development store.

- [ ] **Step 1: Write the failing tests.** Cover at least:

```ts
const o = fromRestOrder(cod)!;
const b = orderBody(o, 'purchase', { settings: DEFAULT_SETTINGS, shopCountry: 'BD', newCustomer: true }) as any;
expect(b).toMatchObject({ event: 'purchase', event_id: 'purchase_5512', ip: cod.browser_ip, page_location: 'https://trackr-bd-test.myshopify.com/checkout' });
expect(b.ecommerce).toMatchObject({ transaction_id: '5512', value: 2340, shipping: 60, currency: 'BDT', affiliation: '' });
expect(b.ecommerce.items[0]).toMatchObject({ item_id: String(cod.line_items[0].variant_id), price: 1140, discount: 100, quantity: 2, index: 1 });
expect(b.user_data).toMatchObject({ billing_phone: '8801712345678', billing_country: 'BD', new_customer: 'true' });
expect(b.cookies._fbc).toMatch(/^fb\.1\.\d+\./); expect(b.client_id).toBe('111.222');
expect(JSON.stringify(b)).not.toContain('order_status_url');   // only its origin is used
// Review Focus 1
const r = orderBody(fromRestOrder(redacted)!, 'purchase', { settings: DEFAULT_SETTINGS, shopCountry: 'BD' }) as any;
expect(r.user_data).toBeUndefined(); expect(r.cookies).toBeUndefined(); expect(r.ecommerce.transaction_id).toBe('5512');
expect(fromRestOrder(null)).toBeNull(); expect(fromRestOrder({})).toBeNull();
// refund
const f = refundBody(o, refund, { settings: DEFAULT_SETTINGS, shopCountry: 'BD' }) as any;
expect(f).toMatchObject({ event: 'refund', event_id: `refund_5512-${refund.id}` }); expect(f.page_location).toBeUndefined();
// decide: one test per cell of the table, plus
expect(decide('orders/create', DEFAULT_SETTINGS, { ...o, source_name: 'pos' }, now)).toBeNull();
expect(decide('orders/create', DEFAULT_SETTINGS, { ...o, processed_at: threeDaysAgo }, now)).toBeNull();
expect(decide('ORDERS_PAID', { ...DEFAULT_SETTINGS, purchaseTiming: 'confirmed' }, { ...o, cancelled: true }, now)).toBeNull();
expect(decide('orders/create', { ...DEFAULT_SETTINGS, webhooks: false }, o, now)).toBeNull();
```

`tests/webhook-client.test.ts` runs the real `wordpress-plugin/sgtm-templates/trackr-webhook-client.tpl` against the body (helper `runWebhookClient(body)` stubs the sGTM APIs the way `wordpress-plugin/sgtm-templates/test/harness.mjs` does) and expects one event with `event_name: 'purchase'`, `transaction_id: '5512'`, `user_data.phone_number: '8801712345678'`, `user_data.address.city: 'Dhaka'`, `'x-fb-ck-fbp'` set, `client_id: '111.222'`, `ip_override` set, and status 200; the refund body gives `event_name: 'refund'`.

- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement. **Step 4:** Run `npm test && npm run typecheck`; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): order webhooks in the plugin's format, read by the Trackr Webhook Client`.

### Task 6: Storage

**Files:**
- Modify: `prisma/schema.prisma`; add a migration with `npx prisma migrate dev --name shop_settings`
- Create: `app/models/settings.server.ts`, `app/models/sent-event.server.ts`, `tests/helpers/db.ts`
- Test: `tests/storage.test.ts`

**Interfaces — Produces:**

```prisma
model ShopSettings { shop String @id  settings String @default("{}")  container String?  keyLast4 String?
                     shopCountry String?  pixelHash String?  updatedAt DateTime @updatedAt }
model SentEvent    { shop String  key String  createdAt DateTime @default(now())  @@id([shop, key]) }
```

```ts
// app/models/settings.server.ts
export interface Container { public_id: string; name: string; status: string; region: string; server_url: string }
export interface ShopRecord { shop: string; settings: Settings; container: Container | null; keyLast4: string; shopCountry: string; pixelHash: string }
export async function getShop(shop: string): Promise<ShopRecord>;                 // defaults when there is no row; never throws on bad JSON
export async function saveSettings(shop: string, settings: Settings): Promise<void>;
export async function saveConnection(shop: string, container: Container, keyLast4: string): Promise<void>;  // also sets settings.serverUrl
export async function setShopCountry(shop: string, country: string): Promise<void>;
export async function setPixelHash(shop: string, hash: string): Promise<void>;
export async function deleteShop(shop: string): Promise<void>;                    // ShopSettings, SentEvent and Session rows

// app/models/sent-event.server.ts
export async function claim(shop: string, key: string): Promise<boolean>;         // false when the row already exists
export async function release(shop: string, key: string): Promise<void>;
```

`tests/helpers/db.ts` runs `npx prisma migrate deploy` once against `file:./test.sqlite` (deleting the file first) and exports `resetDb()`.

- [ ] **Step 1: Write the failing test:** a missing shop gives `DEFAULT_SETTINGS`, `container: null`; `saveSettings` then `getShop` round-trips; `saveConnection` sets `settings.serverUrl` to the container's `server_url` and keeps other settings; `claim` returns `true` then `false`; after `release`, `true` again; `Promise.all([claim, claim])` for one key gives exactly one `true`; `deleteShop` removes all three kinds of row for that shop and leaves another shop's.
- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement (`claim` catches Prisma's unique-constraint error `P2002`). **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): per-shop settings and sent-event claims`.

### Task 7: Receive Shopify's webhooks and forward them

**Files:**
- Create: `app/services/forward.server.ts`, `app/services/orders.server.ts`, `app/services/admin-queries.server.ts`, `app/routes/webhooks.orders.tsx`, `app/routes/webhooks.refunds.tsx`, `app/routes/webhooks.compliance.tsx`
- Modify: `app/routes/webhooks.app.uninstalled.tsx` (call `deleteShop`), `shopify.app.toml`
- Test: `tests/forward.test.ts`, `tests/orders-service.test.ts`

**Interfaces — Consumes:** `getShop`, `claim`, `release`, `deleteShop` (Task 6); `fromRestOrder`, `orderBody`, `refundBody`, `decide`, `OrderLike` (Task 5); `webhookEndpoint` (Task 2).

**Interfaces — Produces:**

```ts
// app/services/forward.server.ts
export async function forward(url: string, body: unknown, opt: { serverOnly: boolean }, fetchImpl?: typeof fetch): Promise<boolean>;
//   POST with the Global Constraints headers and a 3000 ms abort; true on 2xx; false on anything else, never throws

// app/services/orders.server.ts
export interface Deps {
  getShop: typeof getShop; claim: typeof claim; release: typeof release;
  forward: (url: string, body: unknown, opt: { serverOnly: boolean }) => Promise<boolean>;
  isNewCustomer: (o: OrderLike) => Promise<boolean | undefined>;
  fetchOrder: (orderId: string) => Promise<OrderLike | null>;
  now: () => number;
}
export async function handleOrder(d: Deps, shop: string, topic: string, payload: unknown): Promise<200 | 503>;
export async function handleRefund(d: Deps, shop: string, payload: unknown): Promise<200 | 503>;

// app/services/admin-queries.server.ts   (admin = the GraphQL client from authenticate.webhook / authenticate.admin)
export async function isNewCustomer(admin: AdminLike, o: OrderLike): Promise<boolean | undefined>;
//   no customer → true; customer(id){ numberOfOrders } ≤ 1 → true; a failed query → undefined
export async function fetchOrder(admin: AdminLike, orderId: string): Promise<OrderLike | null>;
export async function fetchShopCountry(admin: AdminLike): Promise<string>;     // shop { billingAddress { countryCodeV2 } }, '' on failure
```

`handleOrder`: unparseable order, `decide` null, or no endpoint → 200. Key `purchase:{order id}` for all three events. `claim` false → 200. Then `isNewCustomer` (purchase only), `orderBody`, `forward`; on false → `release` and 503; on true → 200. `handleRefund`: `webhooks` or `webhookRefund` off, no endpoint, or no refund id → 200; key `refund:{refund id}`; the order comes from `fetchOrder(order_id)` (a null order sends a body built from the refund alone); same claim/forward/release rule.

Routes: `const { shop, topic, payload, admin } = await authenticate.webhook(request)`, build `Deps` from the real modules, return `new Response(null, { status })`. With no `admin` (app already uninstalled) return 200 without sending. `webhooks.compliance.tsx`: `shop/redact` → `deleteShop(shop)`; all three topics → 200.

`shopify.app.toml` additions:

```toml
  [[webhooks.subscriptions]]
  topics = ["orders/create", "orders/paid", "orders/fulfilled", "orders/partially_fulfilled"]
  uri = "/webhooks/orders"

  [[webhooks.subscriptions]]
  topics = ["refunds/create"]
  uri = "/webhooks/refunds"

  [[webhooks.subscriptions]]
  uri = "/webhooks/compliance"
  compliance_topics = ["customers/data_request", "customers/redact", "shop/redact"]
```

- [ ] **Step 1: Write the failing tests** with fake `Deps` over the real test database (`tests/helpers/db.ts`):

```ts
// forward: headers and outcome
expect(seen.headers['x-trackr-plugin-version']).toBe('shopify-1.0.0');
expect(seen.headers['x-trackr-server-purchase']).toBeUndefined();          // serverOnly false
expect(await forward(url, {}, { serverOnly: true }, fetch500)).toBe(false); // and with a fetch that rejects
// handleOrder
expect(await handleOrder(d, shop, 'orders/create', cod)).toBe(200); expect(sent).toHaveLength(1);
expect(await handleOrder(d, shop, 'orders/paid', cod)).toBe(200);   expect(sent).toHaveLength(1);    // sent once
// a refused delivery is released and retried
d.forward = async () => false; expect(await handleOrder(d, shop2, 'orders/create', cod)).toBe(503);
d.forward = okForward;         expect(await handleOrder(d, shop2, 'orders/create', cod)).toBe(200); expect(sent).toHaveLength(2);
// Review Focus 4
await Promise.all([handleOrder(d, shop3, 'orders/create', cod), handleOrder(d, shop3, 'orders/create', cod)]);
expect(sentFor(shop3)).toHaveLength(1);
// confirmed timing: orders/create sends nothing, orders/paid sends purchase with serverOnly true
// no server URL: 200 and nothing sent; handleOrder(d, shop, 'orders/create', {}) → 200
// handleRefund: sends 'refund' once per refund id; refund toggle off → nothing
```

- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement. **Step 4:** Run `npm test && npm run typecheck && npm run build`; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): forward orders and refunds to the server container`.

### Task 8: Connect with Trackr BD, and the loader check

**Files:**
- Create: `app/services/connect.server.ts`, `app/services/loader-check.server.ts`
- Test: `tests/connect.test.ts`, `tests/loader-check.test.ts`

**Interfaces — Produces:**

```ts
export async function connect(key: string, fetchImpl?: typeof fetch): Promise<
  { ok: true; container: Container; keyLast4: string } | { ok: false; message: string }>;
//   GET `${process.env.TRACKR_API ?? 'https://api.trackr.bd'}/api/v1/plugin/container`, Authorization: Bearer {key}, Accept: application/json, 15 s
export async function loaderProblem(s: Settings, fetchImpl?: typeof fetch): Promise<string>;   // '' when fine or nothing to check; 8 s
```

`connect` messages, exact: `'Paste your container API key first.'`; `` `Couldn't reach Trackr BD: ${error}` ``; `"That API key wasn't accepted. Copy it again from your container page in Trackr BD."` (401); `` `Trackr BD answered with an error (${code}). Try again in a minute.` `` (not 200, or `server_url` not starting `https://`). The key is trimmed, never returned and never stored.

`loaderProblem` checks nothing when `gtmId` or `serverUrl` is empty or placement is `disable`. Messages, exact: `` `Could not check whether GTM loads from ${url}: ${error}` ``; `` `GTM does not load: ${url} answered with HTTP ${code}. In your server container, open the web container client and check that it allows this GTM ID. If it shows a Tag serving path, enter that path here.` ``; `` `${url} answered, but not with the container ${id}. Check the Tag serving path and the GTM ID.` ``.

- [ ] **Step 1: Write the failing tests:** one per message above, plus success (`container.server_url` without a trailing slash, `keyLast4` the last four characters, the fetch called with the Bearer header) and a loader body containing the ID giving `''`.
- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement. **Step 4:** Run; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): connect with a container API key and check the GTM loader`.

### Task 9: The theme switch: settings, page facts and GTM in the page head

**Files:**
- Create: `storefront/types.ts`, `storefront/head.ts`, `storefront/build.mjs`, `extensions/trackr-theme/shopify.extension.toml`, `extensions/trackr-theme/blocks/trackr.liquid`, `tests/helpers/liquid.ts`
- Generated and committed: `extensions/trackr-theme/snippets/trackr-head.liquid`
- Test: `tests/head.test.ts` (jsdom), `tests/liquid.test.ts`, `tests/generated.test.ts`

**Interfaces — Consumes:** `PublicConfig` (Task 2).

**Interfaces — Produces:**

```ts
// storefront/types.ts
export interface VariantData { id: number; sku: string; title: string; price: number; image?: string }      // price in cents
export interface ProductData { id: number; title: string; vendor: string; type: string; handle: string; image?: string; selected: number; variants: VariantData[] }
export interface CollectionData { id: number; title: string; products: Array<Omit<ProductData, 'variants' | 'selected'> & { variant: VariantData }> }
export interface CartLine { variant_id: number; product_id: number; sku: string; product_title: string; variant_title: string | null;
  vendor: string; product_type: string; quantity: number; final_price: number; image?: string }             // final_price in cents
export interface CartData { token: string | null; currency: string; total_price: number; item_count: number; items: CartLine[] }
export interface CustomerData { id: number; email: string; first_name: string; last_name: string; phone: string; address?: {
  first_name: string; last_name: string; address1: string; address2: string; city: string; province_code: string; zip: string; country_code: string; phone: string } }
export interface PageData { template: string; root: string; currency: string; loggedIn: boolean; customer?: CustomerData;
  product?: ProductData; collection?: CollectionData; cart: CartData }
declare global { interface Window { __trackr?: { config: PublicConfig; page: PageData }; dataLayer: unknown[] } }
```

`blocks/trackr.liquid` (schema `{"name": "Trackr BD", "target": "head", "settings": []}`): when `app.metafields.trackr.config.value` is set, print `<script id="trackr-config" type="application/json">` with it, `<script id="trackr-page" type="application/json">` with a `PageData` built in Liquid (every string through `| json`; `customer` only when the config's `userData` is true; `collection.products limit: 10`; `product.variants limit: 250`; `cart` as `{{ cart | json }}`; `root` from `routes.root_url`), then `{% render 'trackr-head' %}`, then `<script src="{{ 'trackr.js' | asset_url }}" defer></script>`. Otherwise print nothing.

`storefront/head.ts` (runs inline, synchronously): parse the two JSON blocks (give up silently if either is missing or broken), set `window.__trackr`, push `{ login_state: 'logged-in' | 'logged-out' }`, then by placement: `disable` → nothing more; `code` → start GTM; `consent` → start GTM once either Shopify's Customer Privacy API (`Shopify.loadFeatures([{ name: 'consent-tracking-api', version: '1.0' }])`, then `analyticsProcessingAllowed() || marketingAllowed()`, and the `visitorConsentCollected` document event) or a `consent` `default`/`update` entry in `dataLayer` (already there, or pushed later) grants `ad_storage` or `analytics_storage`. Starting GTM is the plugin's snippet (`class-trackr-bd-tracking-code.php`): do nothing if `google_tag_manager[id]` exists or another script already loads this ID; otherwise push `{'gtm.start', event: 'gtm.js'}` and insert an async script with `src = loader.base + (loader.appendId ? gtmId : '')`. It starts at most once.

`storefront/build.mjs` (esbuild, `format: 'iife'`, `minify: true`, `target: 'es2018'`) writes: `snippets/trackr-head.liquid` = `{% raw %}<script>` + bundle of `head.ts` + `</script>{% endraw %}`; `assets/trackr.js` from `trackr.ts`; `app/generated/pixel-body.ts` = `export const PIXEL_BODY = ` + JSON string of the bundle of `pixel.ts`. Entries that do not exist yet are skipped. `--check` writes nothing and exits 1 when a file on disk differs.

- [ ] **Step 1: Write the failing tests.**

```ts
// head.test.ts (jsdom; the document holds the two JSON blocks, then the bundled head script is evaluated)
expect(window.dataLayer[0]).toEqual({ login_state: 'logged-out' });
expect(gtmScript().src).toBe('https://data.shop.com/gtm.js?id=GTM-ABC123'); expect(gtmScript().async).toBe(true);
// serving path → src 'https://data.shop.com/abc123/'; placement 'disable' → no script, login_state still pushed
// a script already loading 'gtm.js?id=GTM-ABC123' on the page → no second script
// consent: no script at first; after dataLayer.push(['consent', 'update', { analytics_storage: 'granted' }]) → exactly one script
// consent already granted in dataLayer before the head script runs → script present; denied → none
// broken config JSON → no throw, no script

// liquid.test.ts (tests/helpers/liquid.ts renders blocks/trackr.liquid with liquidjs: a `schema` tag that prints nothing,
// `asset_url` returning its input, `render` resolving to snippets/)
// product page with a title containing a quote, a </script> and a backslash → both JSON blocks parse; page.product.variants[1].sku matches
// collection of 12 products → 10 in the JSON; logged-in customer with userData false → no 'customer' key and no email in the HTML
// no config metafield → the output is empty

// generated.test.ts
expect(spawnSync('node', ['storefront/build.mjs', '--check']).status).toBe(0);
```

- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement, then run `npm run build:storefront`. **Step 4:** Run `npm test && npm run typecheck`; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): theme app embed with settings, page data and the GTM snippet`.

### Task 10: Storefront events

**Files:**
- Create: `storefront/trackr.ts`, `storefront/lib/push.ts`, `lib/items.ts`, `lib/cart.ts`, `lib/product.ts`, `lib/account.ts`, `lib/leads.ts`, `lib/cookies.ts`
- Generated and committed: `extensions/trackr-theme/assets/trackr.js`
- Test: `tests/storefront-events.test.ts`, `tests/storefront-cart.test.ts`, `tests/storefront-leads.test.ts` (all jsdom)

**Interfaces — Consumes:** `window.__trackr` and the types of Task 9; `eventName`, `eventId` (Task 2); `normalizeUserDataPhones` (Task 3); `itemId`, `money`, `pickCookies`, `COOKIE_ATTRIBUTE` (Task 4).

**Interfaces — Produces:**

```ts
// lib/push.ts
export interface Ctx { config: PublicConfig; page: PageData; cart: CartData; win: Window }
export function push(ctx: Ctx, name: EventName | 'login', data: Record<string, unknown>): void;
//   pushes { ecommerce: null } first when data has `ecommerce`; then { event, event_id, ...data, user_data?, cart_state? }
// lib/items.ts
export function productItem(c: PublicConfig, p: {...}, v: VariantData, extra?: object): Record<string, unknown>;
export function cartItem(c: PublicConfig, l: CartLine, index: number, quantity?: number): Record<string, unknown>;
export function userData(c: PublicConfig, customer: CustomerData | undefined): Record<string, unknown> | undefined;
// lib/cart.ts
export function diffCart(before: CartData, after: CartData): { added: Array<{ line: CartLine; quantity: number }>; removed: Array<{ line: CartLine; quantity: number }> };
export function watchCart(ctx: Ctx): void;
// trackr.ts: start(win): reads win.__trackr and wires everything; runs once on load
```

Behaviour beyond the spec's table:
- `ecomm_pagetype`: `category` (`view_item_list`, `select_item`), `product` (`view_item`, `add_to_cart`), `basket` (`view_cart`). `view_cart` also carries `cart_quantity` (number of lines) and `cart_total`. `select_item` carries `collection_id` and `item_list_name` inside `ecommerce`.
- `value`: `view_item` the variant's price; `add_to_cart` / `remove_from_cart` the sum of price × changed quantity; `view_cart` the cart total.
- With `ecommerce` off: no ecommerce events, no `sign_up`, no `login`. Leads follow `leads` alone.
- `user_data` (when `userData` and a customer): `customer_id`, `email`, `first_name`, `last_name`, `billing_first_name`, `billing_last_name`, `billing_address`, `billing_postcode`, `billing_country`, `billing_state`, `billing_city`, `billing_email`, `billing_phone`, phones normalised with `config.phoneCountry` as the default.
- `cart_state` (when `decorate`): the plugin's `get_cart_data` shape: `cart_id` (cart token), `cart_quantity`, `cart_value`, `currency`, `lines[{ item_variant, item_id, item_sku, item_name, quantity, line_total_price, price }]`.
- Cart: the last known cart is kept in `localStorage['trackr_cart']` (token plus variant → quantity). On load the page's cart is compared with it; a different token, or no stored cart, stores the new one without events. `shopify:cart:lines-update` and any fetch/XHR to a URL matching `/cart/(add|change|update|clear)(\.js)?` schedule one re-read of `{root}cart.js` 150 ms later; the app's own `/cart/update.js` call does not.
- Variant: the current variant is the `variant` URL parameter, else the product form's `[name="id"]` value, else `product.selected`; checked on `change` events, `popstate`, and after `history.pushState` / `replaceState`.
- `login`: `localStorage['trackr_in']` holds `'1'` or `'0'`; `'0'` followed by a logged-in page pushes `login`; no stored value pushes nothing. `sign_up`: submitting a form whose `form_type` input is `create_customer` sets `sessionStorage['trackr_signup']`; the next page clears it and pushes `sign_up` if logged in (then `login` is not also pushed).
- Leads: submitting a form whose `form_type` is `contact` or `customer` stores `{ kind, email, phone }` in `sessionStorage['trackr_lead']` (`customer` is the newsletter form). A page whose URL has `contact_posted=true` (contact) or `customer_posted=true` (newsletter) with a stored lead of that kind pushes `generate_lead` with `form_name` `'Contact form'` / `'Newsletter signup'` and clears it. `leadForms` empty means both. Not pushed when an event of the same name is already in `dataLayer` from this page.
- Cookies: when `config.cookies` and the cart has items, the picked cookies as JSON are posted to `{root}cart/update.js` as `{ attributes: { __trackr_cookies: json } }` if they differ from `localStorage['trackr_ck']` (stored as token + json). Checked on load, 3 s after load, and after every cart change.

- [ ] **Step 1: Write the failing tests.** One test per row of the spec's event table and per bullet above; among them:

```ts
// collection page of 12 products → one view_item_list, 10 items, items[0] = { item_id: '<first variant id>', item_list_id: 5, item_list_name: 'Panjabi', index: 1, quantity: 1, price: 1190 }, preceded by { ecommerce: null }
// product page, then history.replaceState to ?variant=<second id> → a second view_item with that variant's item_id and price; the same URL again → no third
// diffCart: 1→3 of one variant → added quantity 2; a line gone → removed with its old quantity
// fetch('/cart/add.js') while cart.js then returns one more line → exactly one add_to_cart, value = its price, even when shopify:cart:lines-update fires for the same change
// Review Focus 3: stored cart { token: 'a', 2 lines }, page cart { token: null, items: [] } → no remove_from_cart; stored cart replaced
// stored cart with the same token and one line fewer than the page's (a plain form post) → add_to_cart on load
// decorate → event 'add_to_cart_trackr' with cart_state.cart_quantity; eventNames.view_item = 'ViewContent' → pushed as typed
// lead: stored contact lead + ?contact_posted=true → generate_lead { form_name: 'Contact form', user_data: { email, phone: '8801712345678' } }; without the parameter → nothing; leadForms ['newsletter'] → nothing
// cookies: non-empty cart + _fbp cookie → one POST with attributes.__trackr_cookies; a second start() → none; empty cart → none; config.cookies false → none
// ecommerce false → no view_item on a product page, lead still pushed
```

- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement, then `npm run build:storefront`. Keep `assets/trackr.js` under 30 KB minified. **Step 4:** Run `npm test && npm run typecheck`; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): storefront dataLayer events`.

### Task 11: The checkout pixel code

**Files:**
- Create: `storefront/pixel-core.ts`, `storefront/pixel.ts`, `app/services/pixel-code.server.ts`, `tests/fixtures/checkout.json`
- Generated and committed: `app/generated/pixel-body.ts`
- Test: `tests/pixel.test.ts`

**Interfaces — Produces:**

```ts
// storefront/pixel-core.ts
export interface PixelApi {
  analytics: { subscribe(name: string, cb: (event: any) => void | Promise<void>): void };
  browser: { cookie: { get(name: string): Promise<string> } };
  init: any;
}
export function registerPixel(api: PixelApi, config: PublicConfig, win: { dataLayer?: unknown[]; document?: Document }): void;
// storefront/pixel.ts:  registerPixel({ analytics, browser, init }, __TRACKR_CONFIG__, window)   (globals of Shopify's custom pixel sandbox)
// app/services/pixel-code.server.ts
export function pixelCode(config: PublicConfig): string;   // `(function(){var __TRACKR_CONFIG__=${JSON.stringify(config)};${PIXEL_BODY}})();`
export function pixelHash(code: string): string;           // first 16 hex of sha256
```

`registerPixel`: unless placement is `disable`, start GTM in the frame (same loader URL, no consent waiting). With `ecommerce` on, subscribe `checkout_started` → `begin_checkout` (`ecomm_pagetype: 'basket'`) and, unless `purchaseTiming` is `confirmed`, `checkout_completed` → `purchase` (`ecomm_pagetype: 'purchase'`). From `event.data.checkout`: `value` `totalPrice.amount`, `tax` `totalTax.amount`, `shipping` `shippingLine.price.amount`, `currency` `currencyCode`, `coupon` the titles of `discountApplications` of type `DISCOUNT_CODE` joined by `,`, `discount_amount` `discountsAmount.amount`; items from `lineItems` (`variant.product.title`, `.vendor`, `.type`, `variant.id`, `.sku`, `.title`, `variant.price.amount`, `finalLinePrice.amount`, `quantity`) in the storefront's item shape, with `discount` and the discounted unit price as in Task 5. `transaction_id` and the `event_id` seed are `numericId(checkout.order.id)`; without one, `transaction_id` is left out and the ID is random. `user_data` (when `userData`): the Task 5 keys from `email`, `phone`, `billingAddress`, `shippingAddress`, and `new_customer` from `order.customer.isFirstOrder` when it is a boolean. Both events add `page_location` (`event.context.document.location.href`) and `cookies` (each `COOKIE_NAMES` entry read through `browser.cookie.get`, empty ones dropped).

- [ ] **Step 1: Write the failing tests:**

```ts
// checkout_started → dataLayer gets { ecommerce: null } then { event: 'begin_checkout', ecomm_pagetype: 'basket', ecommerce: { currency: 'BDT', value: 2340, items: [{ item_id: '77', quantity: 2, price: 1140, discount: 100, index: 1 }] } }
// checkout_completed with order.id 'gid://shopify/OrderIdentity/5512' → event_id 'purchase_5512', ecommerce.transaction_id '5512', shipping 60, user_data.billing_phone '8801712345678', cookies._fbp, page_location
// the purchase body's ecommerce equals Task 5's orderBody(...).ecommerce for the same order on transaction_id, value, tax, shipping, currency and each item's item_id, price, quantity
// purchaseTiming 'confirmed' → begin_checkout only;  no order id → event_id matches /^purchase_[0-9a-f]{16}$/
// placement 'disable' → no script element, events still pushed;  ecommerce false → nothing subscribed
// pixelCode(config) evaluated with fake analytics/browser/init/window globals pushes begin_checkout; pixelHash is 16 hex and changes with gtmId
```

- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement, then `npm run build:storefront`. **Step 4:** Run `npm test && npm run typecheck`; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): checkout pixel code for begin_checkout and purchase`.

### Task 12: The admin: General, Data Layer, Webhooks

**Files:**
- Create: `app/services/metafield.server.ts`, `app/services/form.server.ts`
- Modify: `app/routes/app._index.tsx`, `app/routes/app.data-layer.tsx`, `app/routes/app.webhooks.tsx`
- Test: `tests/form.test.ts`, `tests/metafield.test.ts`

**Interfaces — Consumes:** everything from Tasks 2, 6, 8, 11; `fetchShopCountry` (Task 7).

**Interfaces — Produces:**

```ts
// app/services/form.server.ts
export function formToObject(fd: FormData): Record<string, unknown>;
//   'leadForms' → string[] of all values; 'eventNames[purchase]' → { eventNames: { purchase } }; other keys → last string value
// app/services/metafield.server.ts
export async function syncConfig(admin: AdminLike, config: PublicConfig): Promise<void>;
//   currentAppInstallation { id } → metafieldsSet { ownerId, namespace: 'trackr', key: 'config', type: 'json', value }; throws on userErrors
export async function saveAndSync(admin: AdminLike, shop: string, settings: Settings): Promise<void>;
//   saveSettings, then (fetching and storing the shop country when it is not stored yet) syncConfig(publicConfig(settings, country))
```

Each route: `loader` → `authenticate.admin`, `getShop`; `action` → `formToObject`, the tab's sanitizer, `saveAndSync`, return `{ ok, errors, warning }`. UI in Polaris web components, a `<form data-save-bar>` submitted through `useFetcher`, a toast on success, errors and the loader warning in `<s-banner>`.

- **General** (`/app`): Connect section (password field, Connect button, the connected line `Connected to {name} with the key ••••{last4}.`); the three placement choices; Web Google Tag Manager ID; Server URL; Tag serving path; a "Theme" section showing whether the embed is on (`shopify.app.extensions()` in the browser; embed handle `trackr`) with a button to `https://{shop}/admin/themes/current/editor?context=apps&activateAppId={SHOPIFY_API_KEY}/trackr` (opened with `target="_top"`). Actions by `intent`: `connect` (`connect` → `saveConnection` → `saveAndSync`; message `Connected to {name} ({status}, {region}). Server URL set to {url}.`) and `save` (`sanitizeGeneral`; when there are no errors, `loaderProblem` becomes `warning`).
- **Data Layer** (`/app/data-layer`): the toggles, lead forms, phone country select, ten event-name fields (placeholder = the name that will be pushed), `item_id` source and prefix, `item_brand`, a note that `sign_up` needs classic customer accounts, and the checkout pixel section: read-only code box with `pixelCode(publicConfig(...))`, a Copy button (copies, then posts `intent=pixel-copied` → `setPixelHash`), the four steps, and a warning banner when the stored hash is set and differs from the current code's.
- **Webhooks** (`/app/webhooks`): the seven fields of the spec.

- [ ] **Step 1: Write the failing tests:** `formToObject` on a `FormData` with two `leadForms`, `eventNames[purchase]` and a checkbox; `syncConfig` with a fake `admin.graphql` records the two operations and the JSON value, and throws when `userErrors` is non-empty; `saveAndSync` stores the country once and reuses it.
- [ ] **Step 2:** Run; expected FAIL. **Step 3:** Implement the services, then the three routes. Use only components and props that exist in `@shopify/polaris-types` (check its `.d.ts`). **Step 4:** Run `npm test && npm run typecheck && npm run build`; expected PASS.
- [ ] **Step 5:** Commit `feat(shopify): admin settings pages`.

### Task 13: Deploy files and the README

**Files:**
- Create: `deploy/Dockerfile.shopify`, `deploy/docker-compose.shopify.yml`, `deploy/.env.shopify.example`, `shopify-app/README.md` (replacing the template's)

- [ ] **Step 1:** `Dockerfile.shopify`: the template's Dockerfile with build context `..` and `COPY shopify-app/ .`; `DATABASE_URL=file:/data/trackr-shopify.sqlite`. Compose file (separate, so the existing deploy command does not start it): service `trackr-shopify`, `env_file: .env.shopify`, volume `trackr-shopify-data:/data`, network `trackr-edge`, Traefik labels for `Host(\`shopify.trackr.bd\`)` on `websecure` with `letsencrypt`, port 3000. `.env.shopify.example`: `SHOPIFY_API_KEY`, `SHOPIFY_API_SECRET`, `SHOPIFY_APP_URL=https://shopify.trackr.bd`, `SCOPES=read_orders,read_customers`, `TRACKR_API=https://api.trackr.bd`. Add `deploy/.env.shopify` to the root `.gitignore`.
- [ ] **Step 2:** README: what the app does, the folder map, `npm install` / `npm test` / `shopify app dev`, how `build:storefront` and the generated files work, the merchant's four setup steps, what needs the Partner account owner (CLI login, protected customer data in the Dev Dashboard, App Store listing), and that deploy is not done.
- [ ] **Step 3:** `docker build -f deploy/Dockerfile.shopify -t trackr-shopify-test .` from the repo root. Expected: image builds. Remove the test image.
- [ ] **Step 4:** Commit `feat(shopify): deploy files and README`.

### Task 14: Run it in the development store

Needs the account owner for: the Shopify CLI login, protected customer data (Dev Dashboard → the app → Settings → Access requests), and pasting a container API key. Store: `trackr-bd-test.myshopify.com`.

- [ ] **Step 1:** `shopify app dev` in `shopify-app/` (creates the app in the "HiveLabs BD" organisation, writes `client_id`), install on the store, switch protected customer data on.
- [ ] **Step 2:** General: connect with a container key, save a GTM ID, confirm the loader check passes; switch the theme embed on from the button; confirm the page shows it as on.
- [ ] **Step 3:** Storefront, with the browser console: `login_state`, GTM loaded from the server URL, then `view_item_list`, `select_item`, `view_item` (and a variant change), `add_to_cart`, `remove_from_cart`, `view_cart`, `generate_lead` from the contact form.
- [ ] **Step 4:** Paste the pixel code as a custom pixel and connect it; place a test order with the bogus gateway; confirm `begin_checkout` and `purchase` in the pixel's frame, and the webhook arriving (app log 200, container request log).
- [ ] **Step 5:** Confirm the `__trackr_cookies` attribute reached the order webhook's `note_attributes`. If not, change `COOKIE_ATTRIBUTE` to `_trackr_cookies`, rebuild and repeat.
- [ ] **Step 6:** Switch to "When the order is confirmed"; place a cash-on-delivery (manual payment) order: no webhook at creation, one `purchase` with `x-trackr-server-purchase: 1` when it is marked paid, none when it is then fulfilled. Refund it: one `refund`.
- [ ] **Step 7:** Save the real `orders/create` and `refunds/create` payloads (personal fields replaced with test values) over the hand-written fixtures; run `npm test`; fix any mapping the real payloads disprove. Commit.
