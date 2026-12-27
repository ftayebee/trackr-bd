import { describe, expect, test } from "vitest";
import { diffCart } from "../storefront/lib/cart";
import { syncCookies } from "../storefront/lib/cookies";
import type { Ctx } from "../storefront/lib/push";
import { start } from "../storefront/lib/start";
import { cart, line, shop, snapshot, wait } from "./helpers/storefront";

describe("what changed between two carts", () => {
  test("a new line and a bigger quantity are additions", () => {
    const d = diffCart(cart("t", [line(11, 1)]), cart("t", [line(11, 3), line(21, 1)]));
    expect(d.added.map((a) => [a.line.variant_id, a.quantity])).toEqual([[11, 2], [21, 1]]);
    expect(d.removed).toEqual([]);
  });

  test("a missing line and a smaller quantity are removals, with the old line's details", () => {
    const d = diffCart(cart("t", [line(11, 3), line(21, 2)]), cart("t", [line(11, 1)]));
    expect(d.removed.map((r) => [r.line.variant_id, r.quantity])).toEqual([[11, 2], [21, 2]]);
    expect(d.removed[1].line.product_title).toBe("Product 2");
    expect(d.added).toEqual([]);
  });

  test("the same variant on two lines counts together", () => {
    const d = diffCart(cart("t", [line(11, 1)]), cart("t", [line(11, 1), line(11, 2)]));
    expect(d.added.map((a) => [a.line.variant_id, a.quantity])).toEqual([[11, 2]]);
  });

  test("identical carts have no changes", () => {
    expect(diffCart(cart("t", [line(11, 2)]), cart("t", [line(11, 2)]))).toEqual({ added: [], removed: [] });
  });
});

describe("the cart when a page loads", () => {
  test("a first visit with items in the cart reports nothing and remembers the cart", () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    expect(s.events()).toEqual([]);
    expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!).items).toHaveLength(1);
  });

  test("an item added by a plain form post is reported on the next page", async () => {
    const before = cart("tok1", [line(11)]);
    const s = shop({ page: { cart: cart("tok1", [line(11), line(21, 2, 50000)]) }, local: { trackr_cart: snapshot(before) } });
    start(s.win);
    await wait(20);
    const added = s.events("add_to_cart");
    expect(added).toHaveLength(1);
    expect(added[0].ecommerce).toMatchObject({ currency: "BDT", value: 1000 });
    expect(added[0].ecommerce.items).toEqual([
      { item_name: "Product 2", item_brand: "Trackr Test", item_id: "21", item_sku: "SKU-21", item_category: "Clothing", price: 500, item_variant: "M", quantity: 2, index: 1 },
    ]);
    expect(added[0].event_id).toMatch(/^add_to_cart_[0-9a-f]{16}$/);
  });

  test("an item removed by a plain link is reported on the next page", async () => {
    const before = cart("tok1", [line(11), line(21)]);
    const s = shop({ page: { cart: cart("tok1", [line(11)]) }, local: { trackr_cart: snapshot(before) } });
    start(s.win);
    await wait(20);
    expect(s.events("remove_from_cart")).toHaveLength(1);
    expect(s.events("remove_from_cart")[0].ecommerce.items[0]).toMatchObject({ item_id: "21", quantity: 1 });
  });

  test("a cart emptied by a finished checkout is not a removal", async () => {
    const before = cart("tok1", [line(11), line(21)]);
    for (const after of [cart("tok2"), cart(null)]) {
      const s = shop({ page: { cart: after }, local: { trackr_cart: snapshot(before) } });
      start(s.win);
      await wait(20);
      expect(s.events()).toEqual([]);
      expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!)).toEqual({ token: after.token, items: [] });
    }
  });

  test("another cart replacing a filled one is not reported", async () => {
    const s = shop({ page: { cart: cart("tok2", [line(31)]) }, local: { trackr_cart: snapshot(cart("tok1", [line(11)])) } });
    start(s.win);
    await wait(20);
    expect(s.events()).toEqual([]);
  });

  test("the first item of a new cart is an addition even though the cart's token is new", async () => {
    const s = shop({ page: { cart: cart("tok2", [line(11)]) }, local: { trackr_cart: snapshot(cart("tok1")) } });
    start(s.win);
    await wait(20);
    expect(s.events("add_to_cart")).toHaveLength(1);
  });

  test("a token that only gained a key is the same cart", async () => {
    const s = shop({ page: { cart: cart("tok1?key=abc", [line(11)]) }, local: { trackr_cart: snapshot(cart("tok1", [line(11), line(21)])) } });
    start(s.win);
    await wait(20);
    expect(s.events("remove_from_cart")).toHaveLength(1);
  });

  test("an unreadable stored cart is treated as a first visit", () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) }, local: { trackr_cart: "{oops" } });
    start(s.win);
    expect(s.events()).toEqual([]);
  });
  test("a page showing an old cart reports nothing: the shop is asked what the cart really holds", async () => {
    // The browser shows a saved copy of the page from before the second item was added.
    const now = cart("tok1", [line(11), line(21)]);
    const s = shop({ page: { cart: cart("tok1", [line(11)]) }, local: { trackr_cart: snapshot(now) } });
    s.server.cart = now;
    start(s.win);
    await wait(20);
    expect(s.events()).toEqual([]);
    expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!).items).toHaveLength(2);
  });

  test("a cart that matches what was remembered is not asked about", async () => {
    const same = cart("tok1", [line(11)]);
    const s = shop({ page: { cart: same }, local: { trackr_cart: snapshot(same) } });
    start(s.win);
    await wait(20);
    expect(s.requests.filter((r) => /cart\.js/.test(r.url))).toHaveLength(0);
  });

  test("when the shop can't be asked, nothing is reported and the next page catches up", async () => {
    const s = shop({ page: { cart: cart("tok1", [line(11), line(21)]) }, local: { trackr_cart: snapshot(cart("tok1", [line(11)])) } });
    (s.win as any).fetch = async () => {
      throw new Error("offline");
    };
    start(s.win);
    await wait(20);
    expect(s.events()).toEqual([]);
    expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!).items).toHaveLength(1);
  });
});

describe("the cart changing on the page", () => {
  test("an add through the theme's fetch is one add_to_cart, even when Shopify's cart event fires too", async () => {
    const s = shop({ page: { template: "product", cart: cart("tok1", [line(11)]) } });
    start(s.win);
    s.server.cart = cart("tok1", [line(11), line(21, 1, 59000)]);
    await s.win.fetch("/cart/add.js", { method: "POST", body: "{}" });
    s.win.document.dispatchEvent(new (s.win as any).CustomEvent("shopify:cart:lines-update"));
    await wait();
    const added = s.events("add_to_cart");
    expect(added).toHaveLength(1);
    expect(added[0].ecomm_pagetype).toBe("product");
    expect(added[0].ecommerce.value).toBe(590);
    expect(added[0].ecommerce.items[0]).toMatchObject({ item_id: "21", quantity: 1, price: 590 });
    expect(s.win.dataLayer[s.win.dataLayer.indexOf(added[0]) - 1]).toEqual({ ecommerce: null });
    expect(s.requests.filter((r) => /cart\.js/.test(r.url))).toHaveLength(1);
  });

  test("Shopify's cart event alone is enough", async () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    s.server.cart = cart("tok1", [line(11, 3)]);
    s.win.document.dispatchEvent(new (s.win as any).CustomEvent("shopify:cart:lines-update"));
    await wait();
    expect(s.events("add_to_cart")[0].ecommerce.items[0]).toMatchObject({ item_id: "11", quantity: 2 });
  });

  test("a removal through XMLHttpRequest is a remove_from_cart", async () => {
    const s = shop({ page: { template: "cart", cart: cart("tok1", [line(11), line(21)]) } });
    start(s.win);
    s.server.cart = cart("tok1", [line(11)]);
    const xhr = new (s.win as any).XMLHttpRequest();
    xhr.open("POST", "https://shop.test/cart/change.js");
    xhr.dispatchEvent(new (s.win as any).Event("loadend"));
    await wait();
    const removed = s.events("remove_from_cart");
    expect(removed).toHaveLength(1);
    expect(removed[0].ecommerce.items[0]).toMatchObject({ item_id: "21", quantity: 1 });
    expect(removed[0].ecommerce.value).toBe(1190);
  });

  test("a request that is not a cart change does not re-read the cart", async () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    await s.win.fetch("/products/x.js");
    await s.win.fetch("/cart.js");
    await s.win.fetch("/search/suggest.json?q=cart/add");
    await wait();
    expect(s.requests.filter((r) => /cart\.js/.test(r.url))).toHaveLength(1);
    expect(s.events()).toEqual([]);
  });

  test("the cart is re-read at the shop's root, also on a translated storefront", async () => {
    const s = shop({ url: "https://shop.test/bn/products/x", page: { root: "/bn", cart: cart("tok1", [line(11)]) } });
    start(s.win);
    s.server.cart = cart("tok1", [line(11, 2)]);
    await s.win.fetch("/bn/cart/add.js", { method: "POST" });
    await wait();
    expect(s.requests.some((r) => r.url === "/bn/cart.js")).toBe(true);
    expect(s.events("add_to_cart")).toHaveLength(1);
  });

  test("a failing cart request is not an error", async () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    (s.win as any).fetch = async () => {
      throw new Error("offline");
    };
    s.win.document.dispatchEvent(new (s.win as any).CustomEvent("shopify:cart:lines-update"));
    await wait();
    expect(s.events()).toEqual([]);
  });

  test("with Decorate on, the event is renamed and carries the cart's state", async () => {
    const s = shop({ config: { decorate: true }, page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    s.server.cart = cart("tok1", [line(11), line(21, 2, 50000)]);
    await s.win.fetch("/cart/add.js", { method: "POST" });
    await wait();
    const added = s.events("add_to_cart_trackr");
    expect(added).toHaveLength(1);
    expect(added[0].cart_state).toEqual({
      cart_id: "tok1",
      cart_quantity: 3,
      cart_value: 2190,
      currency: "BDT",
      lines: [
        { item_variant: "M", item_id: "11", item_sku: "SKU-11", item_name: "Product 1", quantity: 1, line_total_price: 1190, price: 1190 },
        { item_variant: "M", item_id: "21", item_sku: "SKU-21", item_name: "Product 2", quantity: 2, line_total_price: 1000, price: 500 },
      ],
    });
  });

  test("with e-commerce events off, nothing is pushed but the cart is still remembered", async () => {
    const s = shop({ config: { ecommerce: false }, page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    s.server.cart = cart("tok1", [line(11), line(21)]);
    await s.win.fetch("/cart/add.js", { method: "POST" });
    await wait();
    expect(s.events()).toEqual([]);
    expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!).items).toHaveLength(2);
  });
});

describe("a cart that changed somewhere else", () => {
  test("an item another tab added and reported is not reported again here", async () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    // The other tab added item 21, reported it and remembered the cart.
    s.win.localStorage.setItem("trackr_cart", snapshot(cart("tok1", [line(11), line(21)])));
    s.server.cart = cart("tok1", [line(11), line(21), line(31)]);
    await s.win.fetch("/cart/add.js", { method: "POST" });
    await wait();
    const added = s.events("add_to_cart");
    expect(added).toHaveLength(1);
    expect(added[0].ecommerce.items.map((i: any) => i.item_id)).toEqual(["31"]);
  });

  test("coming back with the Back button re-reads the cart and repeats nothing", async () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    // On the next page item 21 was added and reported; Back restores this page as it was.
    const now = cart("tok1", [line(11), line(21)]);
    s.win.localStorage.setItem("trackr_cart", snapshot(now));
    s.server.cart = now;
    const back = new (s.win as any).Event("pageshow");
    Object.defineProperty(back, "persisted", { value: true });
    s.win.dispatchEvent(back);
    await wait();
    expect(s.requests.filter((r) => /cart\.js/.test(r.url))).toHaveLength(1);
    expect(s.events()).toEqual([]);

    // The page now knows the real cart: taking item 21 out is one removal.
    s.server.cart = cart("tok1", [line(11)]);
    await s.win.fetch("/cart/change.js", { method: "POST" });
    await wait();
    expect(s.events("remove_from_cart")).toHaveLength(1);
    expect(s.events("add_to_cart")).toHaveLength(0);
  });

  test("an ordinary page load is not a return with the Back button", async () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    s.win.dispatchEvent(new (s.win as any).Event("pageshow"));
    await wait();
    expect(s.requests.filter((r) => /cart\.js/.test(r.url))).toHaveLength(0);
  });
});

describe("the shopper's cookies on the cart", () => {
  const cookie = ["_fbp=fb.1.1700000000000.123", "_ga=GA1.1.111.222", "session=secret"];
  const updates = (s: ReturnType<typeof shop>) => s.requests.filter((r) => /cart\/update\.js/.test(r.url));

  test("are written to a private cart attribute once", async () => {
    const s = shop({ cookie, page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    await wait(20);
    expect(updates(s)).toHaveLength(1);
    expect((s as any).inits[0].keepalive).toBe(true);
    expect(updates(s)[0].method).toBe("POST");
    const body = JSON.parse(updates(s)[0].body!);
    expect(JSON.parse(body.attributes.__trackr_cookies)).toEqual({ _fbp: "fb.1.1700000000000.123", _ga: "GA1.1.111.222" });

    const again = shop({ cookie, page: { cart: cart("tok1", [line(11)]) }, local: { trackr_ck: s.win.localStorage.getItem("trackr_ck")! } });
    start(again.win);
    expect(updates(again)).toHaveLength(0);
  });

  test("are written again when a cookie changes or the cart is a new one", async () => {
    const first = shop({ cookie, page: { cart: cart("tok1", [line(11)]) } });
    start(first.win);
    await wait(20);
    const mark = first.win.localStorage.getItem("trackr_ck")!;
    const changed = shop({ cookie: [...cookie, "_fbc=fb.1.1.click"], page: { cart: cart("tok1", [line(11)]) }, local: { trackr_ck: mark } });
    start(changed.win);
    expect(updates(changed)).toHaveLength(1);
    const newCart = shop({ cookie, page: { cart: cart("tok9", [line(11)]) }, local: { trackr_ck: mark } });
    start(newCart.win);
    expect(updates(newCart)).toHaveLength(1);
  });

  test("are not written to an empty cart, without tracking cookies, or when webhooks can't be sent", () => {
    const empty = shop({ cookie });
    start(empty.win);
    const none = shop({ cookie: ["session=secret"], page: { cart: cart("tok1", [line(11)]) } });
    start(none.win);
    const off = shop({ cookie, config: { cookies: false }, page: { cart: cart("tok1", [line(11)]) } });
    start(off.win);
    expect(updates(empty).length + updates(none).length + updates(off).length).toBe(0);
  });

  test("are written when the first item is added, and that write is not taken for a cart change", async () => {
    const s = shop({ cookie });
    start(s.win);
    s.server.cart = cart("tok1", [line(11)]);
    await s.win.fetch("/cart/add.js", { method: "POST" });
    await wait();
    expect(updates(s)).toHaveLength(1);
    await wait();
    expect(s.requests.filter((r) => /cart\.js/.test(r.url))).toHaveLength(1);
    expect(s.events("add_to_cart")).toHaveLength(1);
  });

  test("are not written again because Analytics counted a hit or a consent tool stamped the time", async () => {
    const ga = (lastHit: number) => `_ga_ABC123=GS1.1.1766900000.3.1.${lastHit}.60.0.0`;
    const first = shop({ cookie: [...cookie, ga(1766900010), "OptanonConsent=datestamp=10:00&groups=C0001:1"], page: { cart: cart("tok1", [line(11)]) } });
    start(first.win);
    await wait(20);
    expect(JSON.parse(JSON.parse(updates(first)[0].body!).attributes.__trackr_cookies)._ga_ABC123).toContain("1766900010");

    const mark = first.win.localStorage.getItem("trackr_ck")!;
    const next = shop({ cookie: [...cookie, ga(1766900999), "OptanonConsent=datestamp=10:05&groups=C0001:1"], page: { cart: cart("tok1", [line(11)]) }, local: { trackr_ck: mark } });
    start(next.win);
    await wait(20);
    expect(updates(next)).toHaveLength(0);
  });

  test("a write the shop refused, or that never finished, is tried again on the next page", async () => {
    const s = shop({ cookie, page: { cart: cart("tok1", [line(11)]) } });
    const real = s.win.fetch;
    (s.win as any).fetch = async (input: any, init: any) => {
      await real(input, init);
      return { ok: false, status: 429, json: async () => ({}) };
    };
    start(s.win);
    await wait(20);
    expect(updates(s)).toHaveLength(1);
    expect(s.win.localStorage.getItem("trackr_ck")).toBeNull();

    const cut = shop({ cookie, page: { cart: cart("tok1", [line(11)]) } });
    (cut.win as any).fetch = () => new Promise(() => undefined);
    start(cut.win);
    await wait(20);
    expect(cut.win.localStorage.getItem("trackr_ck")).toBeNull();
  });

  test("while one write is on its way, the same cookies are not sent a second time", () => {
    const s = shop({ cookie, page: { cart: cart("tok1", [line(11)]) } });
    let calls = 0;
    const never = (() => {
      calls++;
      return new Promise(() => undefined);
    }) as unknown as typeof fetch;
    const ctx: Ctx = { config: s.win.__trackr!.config, page: s.win.__trackr!.page, cart: cart("tok1", [line(11)]), win: s.win };
    syncCookies(ctx, never);
    syncCookies(ctx, never);
    expect(calls).toBe(1);
  });
});

// Seen on a real shop: the cart Shopify's theme code gives the page has no `token` at all; only the cart cookie
// and /cart.js carry it, as "<token>?key=<key>".
describe("a page whose cart has no token, as Shopify's themes give it", () => {
  const tokenless = (items: ReturnType<typeof line>[]) => {
    const { token: _token, ...rest } = cart(null, items);
    return rest as unknown as ReturnType<typeof cart>;
  };
  const cartCookie = "cart=tok1%3Fkey%3Dabc";

  test("a second item added to a filled cart is still an add_to_cart", async () => {
    const s = shop({ cookie: [cartCookie], page: { template: "product", cart: tokenless([line(11)]) } });
    start(s.win);
    s.server.cart = cart("tok1?key=abc", [line(11), line(21, 1, 59000)]);
    await s.win.fetch("/cart/add.js", { method: "POST" });
    await wait();
    expect(s.events("add_to_cart")).toHaveLength(1);
    expect(s.events("add_to_cart")[0].ecommerce.items[0]).toMatchObject({ item_id: "21", quantity: 1 });
  });

  test("the cart is remembered under the token from the cart cookie", () => {
    const s = shop({ cookie: [cartCookie], page: { cart: tokenless([line(11)]) } });
    start(s.win);
    expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!).token).toBe("tok1?key=abc");
  });

  test("the cookies are written again for the next cart, after an order took the first", async () => {
    const cookie = ["_fbp=fb.1.1.2", "_ga=GA1.1.1.2"];
    const first = shop({ cookie: [...cookie, cartCookie], page: { cart: tokenless([line(11)]) } });
    start(first.win);
    await wait(20);
    const mark = first.win.localStorage.getItem("trackr_ck")!;
    expect(mark.split("|")[0]).toBe("tok1");

    const next = shop({ cookie: [...cookie, "cart=tok2%3Fkey%3Dxyz"], page: { cart: tokenless([line(31)]) }, local: { trackr_ck: mark } });
    start(next.win);
    await wait(20);
    expect(next.requests.filter((r) => /cart\/update\.js/.test(r.url))).toHaveLength(1);
  });

  test("a page cart that does carry a token keeps it", () => {
    const s = shop({ cookie: [cartCookie], page: { cart: cart("tok7", [line(11)]) } });
    start(s.win);
    expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!).token).toBe("tok7");
  });
});
