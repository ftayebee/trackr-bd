import { describe, expect, test } from "vitest";
import { start } from "../storefront/lib/start";
import type { CollectionData, CustomerData, ProductData } from "../storefront/types";
import { cart, line, shop, wait } from "./helpers/storefront";

const product: ProductData = {
  id: 10,
  title: "Panjabi",
  vendor: "Trackr Test",
  type: "Clothing",
  handle: "panjabi",
  image: "//cdn.test/p.jpg",
  selected: 100,
  variants: [
    { id: 100, sku: "PNJ-M", title: "M", price: 119000 },
    { id: 101, sku: "", title: "L", price: 129000, image: "//cdn.test/l.jpg" },
  ],
};

const collection: CollectionData = {
  id: 5,
  title: "Panjabi",
  products: Array.from({ length: 10 }, (_, i) => ({
    id: i + 1,
    title: `Product ${i + 1}`,
    vendor: "Trackr Test",
    type: "Clothing",
    handle: `product-${i + 1}`,
    variant: { id: (i + 1) * 10, sku: `SKU-${i + 1}`, title: "Default Title", price: 119000 },
  })),
};

const customer: CustomerData = {
  id: 7001,
  email: "rahim@example.com",
  first_name: "Rahim",
  last_name: "Uddin",
  phone: null,
  address: { first_name: "Rahim", last_name: "Uddin", address1: "House 12", address2: "Dhanmondi", city: "Dhaka", province_code: "C", zip: "1207", country_code: "BD", phone: "01712-345678" },
};

describe("a collection page", () => {
  const page = { template: "collection", collection };
  const links = collection.products.map((p) => `<a id="l${p.id}" href="/collections/panjabi/products/${p.handle}?x=1"><img></a>`).join("");

  test("reports the products it lists", () => {
    const s = shop({ page });
    start(s.win);
    const lists = s.events("view_item_list");
    expect(lists).toHaveLength(1);
    expect(lists[0].ecomm_pagetype).toBe("category");
    expect(lists[0].event_id).toMatch(/^view_item_list_[0-9a-f]{16}$/);
    expect(lists[0].ecommerce).toMatchObject({ currency: "BDT", item_list_id: 5, item_list_name: "Panjabi" });
    expect(lists[0].ecommerce.items).toHaveLength(10);
    expect(lists[0].ecommerce.items[0]).toEqual({
      item_name: "Product 1",
      item_brand: "Trackr Test",
      item_id: "10",
      item_sku: "SKU-1",
      item_category: "Clothing",
      price: 1190,
      quantity: 1,
      item_list_id: 5,
      item_list_name: "Panjabi",
      index: 1,
    });
    expect(s.win.dataLayer[0]).toEqual({ ecommerce: null });
  });

  test("an empty collection reports nothing", () => {
    const s = shop({ page: { template: "collection", collection: { ...collection, products: [] } } });
    start(s.win);
    expect(s.events()).toEqual([]);
  });

  test("a click on a listed product is a select_item", () => {
    const s = shop({ page, body: links + '<a id="other" href="/pages/about">About</a><a id="unknown" href="/products/not-listed">x</a>' });
    start(s.win);
    s.win.document.querySelector<HTMLElement>("#l3 img")!.click();
    const selected = s.events("select_item");
    expect(selected).toHaveLength(1);
    expect(selected[0].ecomm_pagetype).toBe("category");
    expect(selected[0].ecommerce).toMatchObject({ collection_id: 5, item_list_id: 5, item_list_name: "Panjabi", currency: "BDT" });
    expect(selected[0].ecommerce.items).toHaveLength(1);
    expect(selected[0].ecommerce.items[0]).toMatchObject({ item_id: "30", item_name: "Product 3", index: 3 });
    s.win.document.getElementById("other")!.click();
    s.win.document.getElementById("unknown")!.click();
    expect(s.events("select_item")).toHaveLength(1);
  });
});

describe("a product page", () => {
  const page = { template: "product", product };

  test("reports the variant it opened on", () => {
    const s = shop({ url: "https://shop.test/products/panjabi", page });
    start(s.win);
    const views = s.events("view_item");
    expect(views).toHaveLength(1);
    expect(views[0].ecomm_pagetype).toBe("product");
    expect(views[0].ecommerce).toEqual({
      currency: "BDT",
      value: 1190,
      items: [
        { item_name: "Panjabi", item_brand: "Trackr Test", item_id: "100", item_sku: "PNJ-M", item_category: "Clothing", price: 1190, item_variant: "M", quantity: 1, imageUrl: "https://cdn.test/p.jpg" },
      ],
    });
  });

  test("a variant in the address wins over the default one", () => {
    const s = shop({ url: "https://shop.test/products/panjabi?variant=101", page });
    start(s.win);
    expect(s.events("view_item")[0].ecommerce.items[0]).toMatchObject({ item_id: "101", price: 1290, item_variant: "L", imageUrl: "https://cdn.test/l.jpg" });
  });

  test("choosing another variant reports it once", async () => {
    const s = shop({ url: "https://shop.test/products/panjabi", page });
    start(s.win);
    s.win.history.replaceState({}, "", "/products/panjabi?variant=101");
    await wait(30);
    s.win.history.replaceState({}, "", "/products/panjabi?variant=101");
    await wait(30);
    const views = s.events("view_item");
    expect(views).toHaveLength(2);
    expect(views[1].ecommerce).toMatchObject({ value: 1290 });
    expect(views[1].ecommerce.items[0].item_id).toBe("101");
  });

  test("a theme that only updates the product form is followed too", async () => {
    const body = '<form action="/cart/add"><input type="hidden" name="id" value="100"><select id="size"><option>M</option><option>L</option></select></form>';
    const s = shop({ url: "https://shop.test/products/panjabi", page, body });
    start(s.win);
    s.win.document.querySelector<HTMLInputElement>('[name="id"]')!.value = "101";
    s.win.document.getElementById("size")!.dispatchEvent(new (s.win as any).Event("change", { bubbles: true }));
    await wait(30);
    expect(s.events("view_item").map((e) => e.ecommerce.items[0].item_id)).toEqual(["100", "101"]);
  });

  test("a variant that is not this product's is ignored", async () => {
    const s = shop({ url: "https://shop.test/products/panjabi?variant=999", page });
    start(s.win);
    expect(s.events("view_item")[0].ecommerce.items[0].item_id).toBe("100");
  });

  test("item_id follows the setting, and a variant without a SKU falls back to its ID", () => {
    const s = shop({ url: "https://shop.test/products/panjabi?variant=101", page, config: { itemIdSource: "sku", itemIdPrefix: "wc_", itemBrand: "none" } });
    start(s.win);
    const item = s.events("view_item")[0].ecommerce.items[0];
    expect(item.item_id).toBe("wc_101");
    expect(item).not.toHaveProperty("item_brand");
    expect(item).not.toHaveProperty("item_sku");
  });

  test("a typed event name is pushed as typed, and Decorate renames the rest", () => {
    const typed = shop({ page, config: { decorate: true, eventNames: { view_item: "ViewContent" } } });
    start(typed.win);
    expect(typed.events("ViewContent")).toHaveLength(1);
    expect(typed.events("ViewContent")[0].event_id).toMatch(/^view_item_[0-9a-f]{16}$/);
    const decorated = shop({ page, config: { decorate: true } });
    start(decorated.win);
    expect(decorated.events("view_item_trackr")).toHaveLength(1);
    expect(decorated.events("view_item_trackr")[0].cart_state).toMatchObject({ cart_quantity: 0 });
  });

  test("with e-commerce events off, nothing is reported", () => {
    const s = shop({ page, config: { ecommerce: false } });
    start(s.win);
    expect(s.events()).toEqual([]);
  });

  test("starting twice reports once", () => {
    const s = shop({ page });
    start(s.win);
    start(s.win);
    expect(s.events("view_item")).toHaveLength(1);
  });
});

describe("the cart page", () => {
  test("reports the cart", () => {
    const s = shop({ page: { template: "cart", cart: cart("tok1", [line(11, 2), line(21, 1, 50000, { variant_title: null })]) } });
    start(s.win);
    const views = s.events("view_cart");
    expect(views).toHaveLength(1);
    expect(views[0]).toMatchObject({ ecomm_pagetype: "basket", cart_quantity: 2, cart_total: 2880 });
    expect(views[0].ecommerce).toMatchObject({ currency: "BDT", value: 2880 });
    expect(views[0].ecommerce.items.map((i: any) => [i.item_id, i.quantity, i.index])).toEqual([["11", 2, 1], ["21", 1, 2]]);
    expect(views[0].ecommerce.items[1]).not.toHaveProperty("item_variant");
  });

  test("an empty cart page reports nothing", () => {
    const s = shop({ page: { template: "cart" } });
    start(s.win);
    expect(s.events()).toEqual([]);
  });
});

describe("who the visitor is", () => {
  const page = { template: "product", product, loggedIn: true, customer };

  test("a logged-in customer's details ride on every event, phone with its country code", () => {
    const s = shop({ page, local: { trackr_in: "1" } });
    start(s.win);
    expect(s.events("view_item")[0].user_data).toEqual({
      customer_id: "7001",
      email: "rahim@example.com",
      first_name: "Rahim",
      last_name: "Uddin",
      billing_first_name: "Rahim",
      billing_last_name: "Uddin",
      billing_address: "House 12 Dhanmondi",
      billing_postcode: "1207",
      billing_country: "BD",
      billing_state: "C",
      billing_city: "Dhaka",
      billing_email: "rahim@example.com",
      billing_phone: "8801712345678",
    });
  });

  test("a customer without an address still gives what is known", () => {
    const s = shop({ page: { ...page, customer: { ...customer, address: undefined, phone: "+1 212 555 0123" } }, local: { trackr_in: "1" } });
    start(s.win);
    expect(s.events("view_item")[0].user_data).toEqual({
      customer_id: "7001",
      email: "rahim@example.com",
      first_name: "Rahim",
      last_name: "Uddin",
      billing_email: "rahim@example.com",
      billing_phone: "12125550123",
    });
  });

  test("with user data off, events carry none", () => {
    const s = shop({ page, config: { userData: false }, local: { trackr_in: "1" } });
    start(s.win);
    expect(s.events("view_item")[0]).not.toHaveProperty("user_data");
  });

  test("a visitor who was logged out on the last page and is logged in now has logged in", () => {
    const s = shop({ page: { loggedIn: true, customer }, local: { trackr_in: "0" } });
    start(s.win);
    const logins = s.events("login");
    expect(logins).toHaveLength(1);
    expect(logins[0].user_data.email).toBe("rahim@example.com");
    expect(logins[0].event_id).toMatch(/^login_[0-9a-f]{16}$/);
    expect(s.win.localStorage.getItem("trackr_in")).toBe("1");
  });

  test("staying logged in, a first visit, and logging out are not logins", () => {
    const staying = shop({ page: { loggedIn: true }, local: { trackr_in: "1" } });
    start(staying.win);
    const first = shop({ page: { loggedIn: true } });
    start(first.win);
    const out = shop({ page: { loggedIn: false }, local: { trackr_in: "1" } });
    start(out.win);
    expect([...staying.events(), ...first.events(), ...out.events()]).toEqual([]);
    expect(first.win.localStorage.getItem("trackr_in")).toBe("1");
    expect(out.win.localStorage.getItem("trackr_in")).toBe("0");
  });

  test("the theme's create-account form, then a logged-in page, is a sign_up and not also a login", () => {
    const form = '<form id="f" action="/account"><input type="hidden" name="form_type" value="create_customer"><input name="customer[email]"></form>';
    const register = shop({ url: "https://shop.test/account/register", body: form, local: { trackr_in: "0" } });
    start(register.win);
    register.win.document.getElementById("f")!.dispatchEvent(new (register.win as any).Event("submit", { bubbles: true, cancelable: true }));
    expect(register.win.sessionStorage.getItem("trackr_signup")).toBe("1");

    const next = shop({ page: { loggedIn: true, customer }, local: { trackr_in: "0" }, session: { trackr_signup: "1" } });
    start(next.win);
    expect(next.events("sign_up")).toHaveLength(1);
    expect(next.events("login")).toHaveLength(0);
    expect(next.win.sessionStorage.getItem("trackr_signup")).toBeNull();
  });

  test("a create-account form that failed (still logged out) is not a sign_up", () => {
    const s = shop({ page: { loggedIn: false }, session: { trackr_signup: "1" } });
    start(s.win);
    expect(s.events()).toEqual([]);
    expect(s.win.sessionStorage.getItem("trackr_signup")).toBeNull();
  });

  test("with Decorate on, login is renamed too", () => {
    const s = shop({ config: { decorate: true }, page: { loggedIn: true }, local: { trackr_in: "0" } });
    start(s.win);
    expect(s.events("login_trackr")).toHaveLength(1);
  });
});
