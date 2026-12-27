// The checkout pixel: begin_checkout and purchase from Shopify's checkout events. It runs in the sandboxed frame
// of a custom pixel, where the theme's scripts can't reach, so it brings its own GTM and dataLayer.
import { COOKIE_NAMES, pickCookies } from "../shared/cookies";
import { eventId, eventName } from "../shared/events";
import { money, numericId } from "../shared/items";
import { emptyOrder, orderItems, orderUserData, prune, type AddressLike, type OrderLike } from "../shared/order";
import type { PublicConfig } from "../shared/settings";
import { loadGtm } from "./lib/gtm";

export type PixelHandler = (event: any) => void | Promise<void>;

export interface PixelApi {
  analytics: { subscribe(name: string, cb: PixelHandler): void };
  browser: { cookie: { get(name: string): Promise<string> } };
  init: any;
}

/** What to do on each of Shopify's checkout events. An event the settings switch off has no handler. */
export interface PixelHandlers {
  checkout_started?: PixelHandler;
  checkout_completed?: PixelHandler;
}

type Json = Record<string, unknown>;

/** A sandbox that never answers a cookie read must not hold the event back. */
const COOKIE_WAIT_MS = 1000;

function obj(v: unknown): Json | null {
  return v && typeof v === "object" && !Array.isArray(v) ? (v as Json) : null;
}

function str(v: unknown): string {
  return typeof v === "string" ? v.trim() : typeof v === "number" && isFinite(v) ? String(v) : "";
}

function amount(v: unknown): number {
  return money(obj(v)?.amount);
}

function address(v: unknown): AddressLike | undefined {
  const a = obj(v);
  if (!a) return undefined;
  return {
    first_name: str(a.firstName),
    last_name: str(a.lastName),
    company: str(a.company),
    address1: str(a.address1),
    address2: str(a.address2),
    city: str(a.city),
    province_code: str(a.provinceCode),
    zip: str(a.zip),
    country_code: str(a.countryCode).toUpperCase(),
    phone: str(a.phone),
  };
}

/** Shopify's checkout object as the order the webhooks describe, plus each line's product type. */
function fromCheckout(checkout: Json): { order: OrderLike; categories: string[]; firstOrder?: boolean } {
  const placed = obj(checkout.order);
  const order = emptyOrder(numericId(placed?.id), str(checkout.currencyCode));
  order.total = amount(checkout.totalPrice);
  order.tax = amount(checkout.totalTax);
  order.shipping = amount(obj(checkout.shippingLine)?.price);
  order.discount = amount(checkout.discountsAmount);
  order.email = str(checkout.email);
  order.phone = str(checkout.phone);
  order.billing = address(checkout.billingAddress);
  order.shipping_address = address(checkout.shippingAddress);

  for (const application of Array.isArray(checkout.discountApplications) ? checkout.discountApplications : []) {
    const a = obj(application);
    if (a && a.type === "DISCOUNT_CODE" && str(a.title) !== "") order.coupons.push(str(a.title));
  }

  const customer = obj(placed?.customer);
  if (customer && numericId(customer.id) !== "") order.customer = { id: numericId(customer.id) };

  const categories: string[] = [];
  for (const entry of Array.isArray(checkout.lineItems) ? checkout.lineItems : []) {
    const line = obj(entry);
    if (!line) continue;
    const variant = obj(line.variant) || {};
    const product = obj(variant.product) || {};
    const quantity = Math.max(0, Math.trunc(Number(line.quantity) || 0));
    const price = amount(variant.price);

    // The discounts spread over this line, as the order webhook counts them; else what the line's final price shows.
    let discount = 0;
    for (const allocation of Array.isArray(line.discountAllocations) ? line.discountAllocations : []) {
      discount += amount(obj(allocation)?.amount);
    }
    if (discount === 0 && obj(line.finalLinePrice)) discount = Math.max(0, price * quantity - amount(line.finalLinePrice));

    order.items.push({
      product_id: numericId(product.id),
      variant_id: numericId(variant.id),
      sku: str(variant.sku),
      title: str(product.title) || str(line.title),
      variant_title: str(variant.title),
      vendor: str(product.vendor),
      quantity,
      price,
      discount: money(discount),
    });
    categories.push(str(product.type));
  }

  const first = customer ? customer.isFirstOrder : undefined;
  return { order, categories, firstOrder: typeof first === "boolean" ? first : undefined };
}

async function readCookies(api: Pick<PixelApi, "browser">): Promise<Record<string, string>> {
  const found: Record<string, string> = {};
  const reads = Promise.all(
    COOKIE_NAMES.map(async (name) => {
      try {
        let value = await api.browser.cookie.get(name);
        if (typeof value !== "string" || value === "") return;
        try {
          value = decodeURIComponent(value);
        } catch {
          // Keep the raw value.
        }
        found[name] = value;
      } catch {
        // A cookie that can't be read is left out.
      }
    }),
  );
  await Promise.race([reads, new Promise((resolve) => setTimeout(resolve, COOKIE_WAIT_MS))]);
  return pickCookies(found);
}

/**
 * Start GTM in the pixel's frame and push begin_checkout and purchase to its dataLayer.
 * The purchase carries the order's ID as its event ID, the same one the order webhook sends.
 */
/**
 * The page address tags are given: the shop's checkout, without the rest of the real address. That holds the
 * checkout's token, and whoever has the token can open the order, so it must not reach an ad platform.
 */
function checkoutAddress(event: unknown): string {
  const href = str(obj(obj(obj(obj(event)?.context)?.document)?.location)?.href);
  const origin = /^(https:\/\/[^/?#\s]+)/.exec(href);
  return origin ? origin[1] + "/checkout" : "";
}

/**
 * Loads GTM in the pixel's frame and returns the handlers for Shopify's checkout events. The pasted code
 * subscribes them itself (pixel.ts): Shopify's editor only counts a subscription it can read there.
 */
export function pixelHandlers(
  api: Pick<PixelApi, "browser">,
  config: PublicConfig,
  win: { dataLayer?: unknown[]; document?: Document },
): PixelHandlers {
  if (config.placement !== "disable" && config.gtmId && win.document) {
    try {
      loadGtm(win as Window, config.loader, config.gtmId, { ownFrame: true });
    } catch {
      // Events are still pushed; a container loaded another way can read them.
    }
  }
  if (!config.ecommerce) return {};

  const handle = async (event: any, name: "begin_checkout" | "purchase") => {
    try {
      const checkout = obj(obj(obj(event)?.data)?.checkout);
      if (!checkout) return;

      const { order, categories, firstOrder } = fromCheckout(checkout);
      const items = orderItems(order.items, config).map((item, i) => ({ ...item, item_category: categories[i] }));
      const coupon = order.coupons.join(",");

      const ecommerce: Json =
        name === "purchase"
          ? {
              transaction_id: order.id,
              affiliation: "",
              value: order.total,
              tax: order.tax,
              shipping: order.shipping,
              currency: order.currency,
              coupon,
              discount_amount: order.discount,
              items,
            }
          : { currency: order.currency, value: order.total, coupon, items };

      let user: Json | undefined;
      if (config.userData) {
        user = orderUserData(order, config.phoneCountry);
        if (name === "purchase" && firstOrder !== undefined) user.new_customer = firstOrder ? "true" : "false";
      }

      const cookies = await readCookies(api);
      const pushed = prune({
        event: eventName(config, name),
        event_id: eventId(name, name === "purchase" ? order.id : undefined),
        ecomm_pagetype: name === "purchase" ? "purchase" : "basket",
        ecommerce,
        user_data: user,
        page_location: checkoutAddress(event),
        cookies,
      });

      const dataLayer = (win.dataLayer = win.dataLayer || []);
      dataLayer.push({ ecommerce: null });
      dataLayer.push(pushed);
    } catch {
      // Tracking must never break the checkout.
    }
  };

  const handlers: PixelHandlers = { checkout_started: (event) => handle(event, "begin_checkout") };
  if (config.purchaseTiming !== "confirmed") handlers.checkout_completed = (event) => handle(event, "purchase");
  return handlers;
}
