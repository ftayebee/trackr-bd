import { clientId, COOKIE_ATTRIBUTE, fbcFromLanding, parseCookieAttribute } from "./cookies";
import { eventId } from "./events";
import { itemId, money, numericId } from "./items";
import { normalizeUserDataPhones } from "./phone";
import type { Settings } from "./settings";

/** The cookie attribute's name if Shopify turns out not to pass private (double underscore) attributes on. */
const PUBLIC_COOKIE_ATTRIBUTE = "_trackr_cookies";

export interface AddressLike {
  first_name?: string;
  last_name?: string;
  company?: string;
  address1?: string;
  address2?: string;
  city?: string;
  province_code?: string;
  zip?: string;
  country_code?: string;
  phone?: string;
}

/** One line of an order. `price` is for one unit before discounts; `discount` is for the whole line. */
export interface OrderItem {
  product_id: string;
  variant_id: string;
  sku: string;
  title: string;
  variant_title: string;
  vendor: string;
  quantity: number;
  price: number;
  discount: number;
}

/** An order, however it reached us (webhook JSON or the Admin API), in the few fields the webhooks need. */
export interface OrderLike {
  id: string;
  currency: string;
  total: number;
  tax: number;
  shipping: number;
  discount: number;
  coupons: string[];
  email?: string;
  phone?: string;
  customer?: { id: string; email?: string; first_name?: string; last_name?: string; phone?: string };
  billing?: AddressLike;
  shipping_address?: AddressLike;
  items: OrderItem[];
  attributes: Record<string, string>;
  ip?: string;
  user_agent?: string;
  storefront_origin?: string;
  landing_site?: string;
  source_name?: string;
  processed_at?: string;
  created_ms: number;
  cancelled: boolean;
}

type Json = Record<string, unknown>;

function obj(v: unknown): Json | null {
  return v && typeof v === "object" && !Array.isArray(v) ? (v as Json) : null;
}

function list(v: unknown): unknown[] {
  return Array.isArray(v) ? v : [];
}

function str(v: unknown): string {
  if (typeof v === "string") return v.trim();
  if (typeof v === "number" && isFinite(v)) return String(v);
  return "";
}

function address(v: unknown): AddressLike | undefined {
  const a = obj(v);
  if (!a) return undefined;
  return {
    first_name: str(a.first_name),
    last_name: str(a.last_name),
    company: str(a.company),
    address1: str(a.address1),
    address2: str(a.address2),
    city: str(a.city),
    province_code: str(a.province_code),
    zip: str(a.zip),
    country_code: str(a.country_code).toUpperCase(),
    phone: str(a.phone),
  };
}

/**
 * An amount in the shopper's currency. Shopify gives most amounts twice: plain, in the shop's currency, and as a
 * "set" that also holds what the shopper saw and paid. The set's amount is used when it is in `currency`.
 */
function shopperMoney(set: unknown, plain: unknown, currency: string): number {
  const shown = obj(obj(set)?.presentment_money);
  if (currency !== "" && shown && str(shown.currency_code) === currency && shown.amount !== undefined) {
    return money(shown.amount);
  }
  return money(plain);
}

/** A line item as the order and refund webhooks write it, with amounts in `currency` where the line has them. */
export function restLineItem(v: unknown, currency = ""): OrderItem | null {
  const l = obj(v);
  if (!l) return null;
  let discount = 0;
  for (const allocation of list(l.discount_allocations)) {
    const a = obj(allocation);
    discount += shopperMoney(a?.amount_set, a?.amount, currency);
  }
  if (discount === 0) discount = shopperMoney(l.total_discount_set, l.total_discount, currency);
  return {
    product_id: numericId(l.product_id),
    variant_id: numericId(l.variant_id),
    sku: str(l.sku),
    title: str(l.title) || str(l.name),
    variant_title: str(l.variant_title),
    vendor: str(l.vendor),
    quantity: Math.max(0, Math.trunc(Number(l.quantity) || 0)),
    price: shopperMoney(l.price_set, l.price, currency),
    discount: money(discount),
  };
}

/** An order with nothing known about it but its ID: what a refund is built on when its order can't be read. */
export function emptyOrder(id: string, currency = ""): OrderLike {
  return {
    id,
    currency,
    total: 0,
    tax: 0,
    shipping: 0,
    discount: 0,
    coupons: [],
    items: [],
    attributes: {},
    created_ms: 0,
    cancelled: false,
  };
}

/** Read the JSON of an orders/* webhook. Null when it has no order ID. */
export function fromRestOrder(payload: unknown): OrderLike | null {
  const p = obj(payload);
  if (!p) return null;
  const id = numericId(p.id);
  if (id === "") return null;

  // The shopper's currency, which is what the checkout pixel reports: the two copies of a purchase must agree.
  const currency = str(p.presentment_currency) || str(p.currency);
  const order = emptyOrder(id, currency);
  order.total = shopperMoney(p.total_price_set, p.total_price, currency);
  order.tax = shopperMoney(p.total_tax_set, p.total_tax, currency);
  const shipping = obj(p.total_shipping_price_set);
  order.shipping = shopperMoney(shipping, obj(shipping?.shop_money)?.amount, currency);
  order.discount = shopperMoney(p.total_discounts_set, p.total_discounts, currency);
  order.coupons = list(p.discount_codes)
    .map((d) => str(obj(d)?.code))
    .filter((code) => code !== "");
  order.email = str(p.email) || str(p.contact_email);
  order.phone = str(p.phone);

  const customer = obj(p.customer);
  if (customer && numericId(customer.id) !== "") {
    order.customer = {
      id: numericId(customer.id),
      email: str(customer.email),
      first_name: str(customer.first_name),
      last_name: str(customer.last_name),
      phone: str(customer.phone),
    };
  }

  order.billing = address(p.billing_address);
  order.shipping_address = address(p.shipping_address);

  for (const line of list(p.line_items)) {
    const item = restLineItem(line, currency);
    if (item) order.items.push(item);
  }

  for (const attribute of list(p.note_attributes)) {
    const a = obj(attribute);
    const name = str(a?.name);
    if (name !== "" && typeof a?.value === "string") order.attributes[name] = a.value;
  }

  const client = obj(p.client_details);
  order.ip = str(p.browser_ip) || str(client?.browser_ip);
  order.user_agent = str(client?.user_agent);

  const origin = /^(https:\/\/[^/?#\s]+)/.exec(str(p.order_status_url));
  order.storefront_origin = origin ? origin[1] : "";
  order.landing_site = str(p.landing_site);
  order.source_name = str(p.source_name);
  order.processed_at = str(p.processed_at);
  order.created_ms = Date.parse(str(p.created_at)) || Date.parse(order.processed_at) || 0;
  order.cancelled = str(p.cancelled_at) !== "";

  return order;
}

export interface BodyOptions {
  settings: Settings;
  shopCountry: string;
  /** Whether this is the customer's first order. Left out of the body when not known. */
  newCustomer?: boolean;
}

export type WebhookBody = Record<string, unknown>;

/** Drop empty strings, nulls, and empty lists and objects, at every depth. `affiliation` is kept, as the plugin sends it empty. */
export function prune(value: unknown): unknown {
  if (Array.isArray(value)) {
    const items = value.map(prune).filter((v) => v !== undefined);
    return items.length ? items : undefined;
  }
  if (value && typeof value === "object") {
    const out: Json = {};
    for (const key of Object.keys(value as Json)) {
      const v = prune((value as Json)[key]);
      if (v !== undefined || key === "affiliation") out[key] = v === undefined ? "" : v;
    }
    return Object.keys(out).length ? out : undefined;
  }
  if (value === "" || value === null || value === undefined) return undefined;
  return value;
}

/** The settings that decide how an item is written. */
export interface ItemOptions {
  itemBrand: Settings["itemBrand"];
  itemIdSource: Settings["itemIdSource"];
  itemIdPrefix: string;
  shopCountry: string;
}

function items(list: OrderItem[], opt: BodyOptions, quantities?: number[]): Json[] {
  const s = opt.settings;
  return orderItems(
    list,
    { itemBrand: s.itemBrand, itemIdSource: s.itemIdSource, itemIdPrefix: s.itemIdPrefix, shopCountry: opt.shopCountry },
    quantities,
  );
}

/** Order lines as items. The webhooks and the checkout pixel both use this, so the two copies of a purchase agree. */
export function orderItems(list: OrderItem[], s: ItemOptions, quantities?: number[]): Json[] {
  return list.map((line, i) => {
    const perUnit = line.quantity > 0 ? money(line.discount / line.quantity) : 0;
    return {
      item_name: line.title,
      item_brand: s.itemBrand === "vendor" ? line.vendor : "",
      item_id: itemId(
        { itemIdSource: s.itemIdSource, itemIdPrefix: s.itemIdPrefix, shopCountry: s.shopCountry },
        { productId: line.product_id, variantId: line.variant_id, sku: line.sku },
      ),
      item_sku: line.sku,
      price: money(line.price - perUnit),
      discount: perUnit,
      item_variant: line.variant_title === "Default Title" ? "" : line.variant_title,
      quantity: quantities ? quantities[i] : line.quantity,
      index: i + 1,
    };
  });
}

function userData(o: OrderLike, opt: BodyOptions): Json {
  return orderUserData(o, opt.settings.phoneCountry || opt.shopCountry || "BD");
}

/** The shopper of an order in the plugin's user_data keys, phones with their country code. Empty values are kept. */
export function orderUserData(o: OrderLike, defaultCountry: string): Json {
  const billing = o.billing || o.shipping_address || {};
  const shipping = o.shipping_address || {};
  const join = (a: AddressLike) => [a.address1 || "", a.address2 || ""].join(" ").trim();

  const data: Json = {
    customer_id: o.customer?.id || "",
    billing_first_name: billing.first_name || "",
    billing_last_name: billing.last_name || "",
    billing_address: join(billing),
    billing_postcode: billing.zip || "",
    billing_country: billing.country_code || "",
    billing_state: billing.province_code || "",
    billing_city: billing.city || "",
    billing_email: o.email || "",
    billing_phone: billing.phone || o.phone || o.customer?.phone || "",
    shipping_first_name: shipping.first_name || "",
    shipping_last_name: shipping.last_name || "",
    shipping_company: shipping.company || "",
    shipping_address: join(shipping),
    shipping_postcode: shipping.zip || "",
    shipping_country: shipping.country_code || "",
    shipping_state: shipping.province_code || "",
    shipping_city: shipping.city || "",
    shipping_phone: shipping.phone || "",
    email: o.customer?.email || "",
    first_name: o.customer?.first_name || "",
    last_name: o.customer?.last_name || "",
  };

  return normalizeUserDataPhones(data, defaultCountry) as Json;
}

function cookies(o: OrderLike): Record<string, string> {
  let found = parseCookieAttribute(o.attributes[COOKIE_ATTRIBUTE]);
  if (Object.keys(found).length === 0) found = parseCookieAttribute(o.attributes[PUBLIC_COOKIE_ATTRIBUTE]);
  if (!found._fbc) {
    const fbc = fbcFromLanding(o.landing_site, o.created_ms || Date.parse(o.processed_at || "") || Date.now());
    if (fbc) found._fbc = fbc;
  }
  return found;
}

/**
 * The body of an order webhook, in the format the WordPress plugin sends and the Trackr Webhook Client reads.
 * Customer fields Shopify left out are simply absent.
 */
export function orderBody(
  o: OrderLike,
  event: "purchase" | "order_paid" | "order_completed",
  opt: BodyOptions,
): WebhookBody {
  const user = userData(o, opt);
  if (event === "purchase" && opt.newCustomer !== undefined) user.new_customer = opt.newCustomer ? "true" : "false";
  const shopperCookies = cookies(o);

  return prune({
    event,
    event_id: eventId("purchase", o.id),
    ecommerce: {
      transaction_id: o.id,
      affiliation: "",
      value: o.total,
      tax: o.tax,
      shipping: o.shipping,
      currency: o.currency,
      coupon: o.coupons.join(","),
      discount_amount: o.discount,
      items: items(o.items, opt),
    },
    user_data: user,
    user_agent: o.user_agent,
    ip: o.ip,
    page_location: o.storefront_origin ? o.storefront_origin + "/checkout" : "",
    cookies: shopperCookies,
    client_id: clientId(shopperCookies),
  }) as WebhookBody;
}

/** The body of a refund webhook. Null when the payload has no refund ID. */
export function refundBody(o: OrderLike, refundPayload: unknown, opt: BodyOptions): WebhookBody | null {
  const r = obj(refundPayload);
  const refundId = numericId(r?.id);
  if (!r || refundId === "") return null;

  // The money that went back, in the currency it went back in.
  let value = 0;
  let paidBack = "";
  for (const transaction of list(r.transactions)) {
    const t = obj(transaction);
    if (t && t.kind === "refund" && t.status === "success") {
      value += money(t.amount);
      if (!paidBack) paidBack = str(t.currency);
    }
  }
  const currency = paidBack || o.currency;

  const lines: OrderItem[] = [];
  const quantities: number[] = [];
  let lineValue = 0;
  for (const refunded of list(r.refund_line_items)) {
    const l = obj(refunded);
    const item = restLineItem(l?.line_item, currency);
    if (!l || !item) continue;
    lines.push(item);
    quantities.push(Math.max(0, Math.trunc(Number(l.quantity) || 0)));
    lineValue += shopperMoney(l.subtotal_set, l.subtotal, currency) + shopperMoney(l.total_tax_set, l.total_tax, currency);
  }
  // No money moved (an unpaid order cancelled and restocked): the refunded lines and the shipping given back
  // with them say what the sale was worth.
  if (value === 0) {
    value = lineValue;
    for (const shipping of list(r.refund_shipping_lines)) {
      const s = obj(shipping);
      for (const set of [s?.subtotal_amount_set, s?.tax_amount_set]) {
        value += shopperMoney(set, obj(obj(set)?.shop_money)?.amount, currency);
      }
    }
  }

  const shopperCookies = cookies(o);

  return prune({
    event: "refund",
    event_id: eventId("refund", o.id + "-" + refundId),
    ecommerce: {
      transaction_id: o.id,
      value: money(value),
      currency,
      items: items(lines, opt, quantities),
    },
    user_data: userData(o, opt),
    user_agent: o.user_agent,
    ip: o.ip,
    cookies: shopperCookies,
    client_id: clientId(shopperCookies),
  }) as WebhookBody;
}
