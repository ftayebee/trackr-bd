import { money } from "../../shared/items";
import type { CartData, CartLine } from "../types";
import { rootPath, syncCookies } from "./cookies";
import { cartItem } from "./items";
import { push, type Ctx } from "./push";
import { read, write } from "./storage";

const SNAPSHOT = "trackr_cart";
const MUTATION = /\/cart\/(add|change|update|clear)(\.js)?$/;
/** Shopify's cart event and the theme's own request both announce one change; they are read once. */
const SETTLE_MS = 150;

export interface CartChange {
  line: CartLine;
  quantity: number;
}

function quantities(cart: CartData): { order: number[]; byVariant: Record<number, { line: CartLine; quantity: number }> } {
  const order: number[] = [];
  const byVariant: Record<number, { line: CartLine; quantity: number }> = {};
  for (const line of cart.items || []) {
    const seen = byVariant[line.variant_id];
    if (seen) {
      seen.quantity += line.quantity;
    } else {
      order.push(line.variant_id);
      byVariant[line.variant_id] = { line, quantity: line.quantity };
    }
  }
  return { order, byVariant };
}

/** What was added to and removed from a cart, by variant. A removed line keeps the details it had. */
export function diffCart(before: CartData, after: CartData): { added: CartChange[]; removed: CartChange[] } {
  const was = quantities(before);
  const is = quantities(after);
  const added: CartChange[] = [];
  const removed: CartChange[] = [];

  for (const id of is.order) {
    const more = is.byVariant[id].quantity - (was.byVariant[id] ? was.byVariant[id].quantity : 0);
    if (more > 0) added.push({ line: is.byVariant[id].line, quantity: more });
  }
  for (const id of was.order) {
    const fewer = was.byVariant[id].quantity - (is.byVariant[id] ? is.byVariant[id].quantity : 0);
    if (fewer > 0) removed.push({ line: was.byVariant[id].line, quantity: fewer });
  }
  return { added, removed };
}

/** A cart's token without the key Shopify appends once the cart is saved. */
function tokenOf(cart: { token: string | null }): string {
  return String(cart.token || "").split("?")[0];
}

function slim(line: CartLine): CartLine {
  return {
    variant_id: line.variant_id,
    product_id: line.product_id,
    sku: line.sku,
    product_title: line.product_title,
    variant_title: line.variant_title,
    vendor: line.vendor,
    product_type: line.product_type,
    quantity: line.quantity,
    final_price: line.final_price,
    image: line.image,
  };
}

function remember(ctx: Ctx): void {
  write(ctx.win, "localStorage", SNAPSHOT, JSON.stringify({ token: ctx.cart.token, items: ctx.cart.items.map(slim) }));
}

function remembered(ctx: Ctx): CartData | null {
  try {
    const stored = JSON.parse(read(ctx.win, "localStorage", SNAPSHOT) || "null");
    if (!stored || !Array.isArray(stored.items)) return null;
    return { token: stored.token ?? null, currency: "", total_price: 0, item_count: 0, items: stored.items };
  } catch {
    return null;
  }
}

function report(ctx: Ctx, before: CartData, events: boolean): void {
  if (!events) return;

  // A filled cart replaced by a different one is a finished checkout or another session, not the shopper
  // taking things out. An empty cart has no stable token yet, so anything in the new one was added.
  if (before.items.length && tokenOf(before) !== tokenOf(ctx.cart)) return;

  const { added, removed } = diffCart(before, ctx.cart);
  const currency = ctx.cart.currency || ctx.page.currency;
  const value = (changes: CartChange[]) => money(changes.reduce((sum, c) => sum + (c.line.final_price * c.quantity) / 100, 0));

  if (added.length) {
    push(ctx, "add_to_cart", {
      ecomm_pagetype: "product",
      ecommerce: { currency, value: value(added), items: added.map((c, i) => cartItem(ctx.config, c.line, i + 1, c.quantity)) },
    });
  }
  if (removed.length) {
    push(ctx, "remove_from_cart", {
      ecomm_pagetype: "basket",
      ecommerce: { currency, value: value(removed), items: removed.map((c, i) => cartItem(ctx.config, c.line, i + 1, c.quantity)) },
    });
  }
}

function pathOf(win: Window, url: unknown): string {
  try {
    const text = typeof url === "string" ? url : url && typeof (url as { url?: string }).url === "string" ? (url as { url: string }).url : String(url);
    const Url = (win as unknown as { URL: typeof URL }).URL;
    return new Url(text, win.location.href).pathname;
  } catch {
    return "";
  }
}

function differs(a: CartData, b: CartData): boolean {
  const { added, removed } = diffCart(a, b);
  return added.length > 0 || removed.length > 0;
}

/**
 * Follow the cart: report what changed since the last page, then watch for changes on this page (Shopify's cart
 * event, and the theme's own cart requests) and report those. Also keeps the cookie attribute up to date.
 *
 * Changes are always measured against the cart remembered in the browser, which every tab shares, and never
 * reported from the page alone: a page can show an old cart (a saved copy, the Back button, another tab having
 * changed it since), so the shop is asked what the cart holds first.
 */
export function watchCart(ctx: Ctx, opt: { events: boolean }): void {
  const win = ctx.win;
  // Our own requests go through the page's original fetch, so they are never taken for the theme's.
  const request: typeof fetch | null = typeof win.fetch === "function" ? win.fetch.bind(win) : null;

  const before = remembered(ctx);
  // The page and the remembered cart disagree: something changed, or the page is old. The shop settles it below.
  const unsure = opt.events && !!before && differs(before, ctx.cart);
  if (!unsure) {
    remember(ctx);
  } else if (!request && before) {
    report(ctx, before, opt.events);
    remember(ctx);
  }
  if (request) {
    syncCookies(ctx, request);
    // Ad-click cookies are often set by tags a moment after the page loads.
    win.setTimeout(() => syncCookies(ctx, request), 3000);
  }

  if (!request) return;

  let timer: number | undefined;
  const refresh = () => {
    timer = undefined;
    request(rootPath(ctx.page.root) + "cart.js", { credentials: "same-origin", headers: { Accept: "application/json" } })
      .then((response) => response.json())
      .then((cart: CartData) => {
        if (!cart || !Array.isArray(cart.items)) return;
        const previous = remembered(ctx) || ctx.cart;
        ctx.cart = cart;
        report(ctx, previous, opt.events);
        remember(ctx);
        syncCookies(ctx, request);
      })
      .catch(() => {
        // The cart could not be read: the next page load catches up.
      });
  };
  const schedule = () => {
    if (timer !== undefined) win.clearTimeout(timer);
    timer = win.setTimeout(refresh, SETTLE_MS);
  };

  if (unsure) refresh();

  win.document.addEventListener("shopify:cart:lines-update", schedule);
  // The Back button can bring this page back exactly as it was left, cart and all.
  win.addEventListener("pageshow", (event) => {
    if ((event as PageTransitionEvent).persisted) schedule();
  });

  win.fetch = function (this: unknown, input: RequestInfo | URL, init?: RequestInit) {
    const result = request(input, init);
    if (MUTATION.test(pathOf(win, input))) result.then(schedule, () => undefined);
    return result;
  } as typeof fetch;

  const xhr = (win as unknown as { XMLHttpRequest?: { prototype: XMLHttpRequest } }).XMLHttpRequest;
  if (xhr && xhr.prototype && typeof xhr.prototype.open === "function") {
    const open = xhr.prototype.open;
    xhr.prototype.open = function (this: XMLHttpRequest, ...args: unknown[]) {
      if (MUTATION.test(pathOf(win, args[1]))) this.addEventListener("loadend", schedule);
      return (open as (...a: unknown[]) => void).apply(this, args);
    } as typeof open;
  }
}
