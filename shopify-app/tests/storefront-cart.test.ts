import { describe, expect, test } from "vitest";
import { diffCart } from "../storefront/lib/cart";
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

  test("an item added by a plain form post is reported on the next page", () => {
    const before = cart("tok1", [line(11)]);
    const s = shop({ page: { cart: cart("tok1", [line(11), line(21, 2, 50000)]) }, local: { trackr_cart: snapshot(before) } });
    start(s.win);
    const added = s.events("add_to_cart");
    expect(added).toHaveLength(1);
    expect(added[0].ecommerce).toMatchObject({ currency: "BDT", value: 1000 });
    expect(added[0].ecommerce.items).toEqual([
      { item_name: "Product 2", item_brand: "Trackr Test", item_id: "21", item_sku: "SKU-21", item_category: "Clothing", price: 500, item_variant: "M", quantity: 2, index: 1 },
    ]);
    expect(added[0].event_id).toMatch(/^add_to_cart_[0-9a-f]{16}$/);
  });

  test("an item removed by a plain link is reported on the next page", () => {
    const before = cart("tok1", [line(11), line(21)]);
    const s = shop({ page: { cart: cart("tok1", [line(11)]) }, local: { trackr_cart: snapshot(before) } });
    start(s.win);
    expect(s.events("remove_from_cart")).toHaveLength(1);
    expect(s.events("remove_from_cart")[0].ecommerce.items[0]).toMatchObject({ item_id: "21", quantity: 1 });
  });

  test("a cart emptied by a finished checkout is not a removal", () => {
    const before = cart("tok1", [line(11), line(21)]);
    for (const after of [cart("tok2"), cart(null)]) {
      const s = shop({ page: { cart: after }, local: { trackr_cart: snapshot(before) } });
      start(s.win);
      expect(s.events()).toEqual([]);
      expect(JSON.parse(s.win.localStorage.getItem("trackr_cart")!)).toEqual({ token: after.token, items: [] });
    }
  });

  test("another cart replacing a filled one is not reported", () => {
    const s = shop({ page: { cart: cart("tok2", [line(31)]) }, local: { trackr_cart: snapshot(cart("tok1", [line(11)])) } });
    start(s.win);
    expect(s.events()).toEqual([]);
  });

  test("the first item of a new cart is an addition even though the cart's token is new", () => {
    const s = shop({ page: { cart: cart("tok2", [line(11)]) }, local: { trackr_cart: snapshot(cart("tok1")) } });
    start(s.win);
    expect(s.events("add_to_cart")).toHaveLength(1);
  });

  test("a token that only gained a key is the same cart", () => {
    const s = shop({ page: { cart: cart("tok1?key=abc", [line(11)]) }, local: { trackr_cart: snapshot(cart("tok1", [line(11), line(21)])) } });
    start(s.win);
    expect(s.events("remove_from_cart")).toHaveLength(1);
  });

  test("an unreadable stored cart is treated as a first visit", () => {
    const s = shop({ page: { cart: cart("tok1", [line(11)]) }, local: { trackr_cart: "{oops" } });
    start(s.win);
    expect(s.events()).toEqual([]);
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

describe("the shopper's cookies on the cart", () => {
  const cookie = ["_fbp=fb.1.1700000000000.123", "_ga=GA1.1.111.222", "session=secret"];
  const updates = (s: ReturnType<typeof shop>) => s.requests.filter((r) => /cart\/update\.js/.test(r.url));

  test("are written to a private cart attribute once", () => {
    const s = shop({ cookie, page: { cart: cart("tok1", [line(11)]) } });
    start(s.win);
    expect(updates(s)).toHaveLength(1);
    expect(updates(s)[0].method).toBe("POST");
    const body = JSON.parse(updates(s)[0].body!);
    expect(JSON.parse(body.attributes.__trackr_cookies)).toEqual({ _fbp: "fb.1.1700000000000.123", _ga: "GA1.1.111.222" });

    const again = shop({ cookie, page: { cart: cart("tok1", [line(11)]) }, local: { trackr_ck: s.win.localStorage.getItem("trackr_ck")! } });
    start(again.win);
    expect(updates(again)).toHaveLength(0);
  });

  test("are written again when a cookie changes or the cart is a new one", () => {
    const first = shop({ cookie, page: { cart: cart("tok1", [line(11)]) } });
    start(first.win);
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
});
