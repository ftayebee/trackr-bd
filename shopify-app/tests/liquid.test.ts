import { readFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, test } from "vitest";
import { DEFAULT_SETTINGS, publicConfig } from "../shared/settings";
import type { PageData } from "../storefront/types";
import { jsonBlock, renderEmbed } from "./helpers/liquid";

const config = publicConfig({ ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" }, "BD");
const app = (c: object | null) => ({ metafields: { trackr: { config: { value: c } } } });

const cart = {
  token: "tok1",
  currency: { iso_code: "BDT" },
  total_price: 119000,
  item_count: 1,
  items: [{ variant_id: 77, product_id: 10, sku: "PNJ-M", product_title: "Panjabi", variant_title: "M", vendor: "Trackr Test", product_type: "Clothing", quantity: 1, final_price: 119000 }],
};

const variant = (id: number, sku: string, title: string, price: number) => ({ id, sku, title, price, featured_image: null });
const product = (id: number, title: string) => ({
  id,
  title,
  vendor: "Trackr Test",
  type: "Clothing",
  handle: `p-${id}`,
  featured_image: { src: `p-${id}.jpg` },
  selected_or_first_available_variant: variant(id * 10, `SKU-${id}`, "Default Title", 119000),
  variants: [variant(id * 10, `SKU-${id}`, "M", 119000), variant(id * 10 + 1, `SKU-${id}-L`, "L", 129000)],
});

const base = {
  app: app(config),
  template: { name: "index" },
  routes: { root_url: "/" },
  cart,
  current_page: 1,
};

describe("the theme app embed", () => {
  test("prints nothing until the app has saved its settings", () => {
    expect(renderEmbed({ ...base, app: app(null) }).trim()).toBe("");
    expect(renderEmbed({ ...base, app: {} }).trim()).toBe("");
  });

  test("prints the settings, the page data, the head script and the events script", () => {
    const html = renderEmbed(base);
    expect(jsonBlock(html, "trackr-config")).toEqual(config);
    const page = jsonBlock<PageData>(html, "trackr-page");
    expect(page).toMatchObject({ template: "index", root: "/", currency: "BDT", loggedIn: false });
    expect(page.cart.items[0].variant_id).toBe(77);
    expect(page).not.toHaveProperty("product");
    expect(page).not.toHaveProperty("collection");
    expect(page).not.toHaveProperty("customer");
    expect(html).toContain('<script src="https://cdn.test/extensions/trackr.js" defer></script>');
    expect(html).toMatch(/<script>[\s\S]*gtm\.start[\s\S]*<\/script>/);
    expect(html).not.toContain("{% schema %}");
    expect(html).not.toContain('"target"');
  });

  test("a product page lists the product and its variants", () => {
    const html = renderEmbed({ ...base, template: { name: "product" }, product: product(10, "Panjabi") });
    const page = jsonBlock<PageData>(html, "trackr-page");
    expect(page.product).toEqual({
      id: 10,
      title: "Panjabi",
      vendor: "Trackr Test",
      type: "Clothing",
      handle: "p-10",
      image: "//cdn.test/p-10.jpg",
      selected: 100,
      variants: [
        { id: 100, sku: "SKU-10", title: "M", price: 119000 },
        { id: 101, sku: "SKU-10-L", title: "L", price: 129000 },
      ],
    });
  });

  test("a title with quotes, a closing script tag and a backslash can't break the page", () => {
    const nasty = 'Shirt "Eid" </script><script>alert(1)</script> \\ 100%';
    const html = renderEmbed({ ...base, template: { name: "product" }, product: product(10, nasty) });
    expect(jsonBlock<PageData>(html, "trackr-page").product!.title).toBe(nasty);
    expect(html).not.toContain("<script>alert(1)");
    expect(jsonBlock(html, "trackr-config")).toEqual(config);
  });

  test("a product without an image or a variant SKU is still valid JSON", () => {
    const p = { ...product(10, "Panjabi"), featured_image: null, variants: [{ id: 100, sku: null, title: "Default Title", price: 119000, featured_image: null }] };
    const page = jsonBlock<PageData>(renderEmbed({ ...base, template: { name: "product" }, product: p }), "trackr-page");
    expect(page.product).not.toHaveProperty("image");
    expect(page.product!.variants).toEqual([{ id: 100, sku: null, title: "Default Title", price: 119000 }]);
  });

  test("a collection page lists its first ten products", () => {
    const products = Array.from({ length: 12 }, (_, i) => product(i + 1, `Product ${i + 1}`));
    const html = renderEmbed({ ...base, template: { name: "collection" }, collection: { id: 5, title: "Panjabi", products } });
    const page = jsonBlock<PageData>(html, "trackr-page");
    expect(page.collection!.id).toBe(5);
    expect(page.collection!.title).toBe("Panjabi");
    expect(page.collection!.products).toHaveLength(10);
    expect(page.collection!.products[0]).toEqual({
      id: 1,
      title: "Product 1",
      vendor: "Trackr Test",
      type: "Clothing",
      handle: "p-1",
      image: "//cdn.test/p-1.jpg",
      variant: { id: 10, sku: "SKU-1", title: "Default Title", price: 119000 },
    });
  });

  test("an empty collection and a later page of a collection are valid JSON without a wrong list", () => {
    const empty = jsonBlock<PageData>(
      renderEmbed({ ...base, template: { name: "collection" }, collection: { id: 5, title: "Empty", products: [] } }),
      "trackr-page",
    );
    expect(empty.collection!.products).toEqual([]);
    const later = jsonBlock<PageData>(
      renderEmbed({ ...base, current_page: 2, template: { name: "collection" }, collection: { id: 5, title: "Panjabi", products: [product(1, "A")] } }),
      "trackr-page",
    );
    expect(later).not.toHaveProperty("collection");
  });

  test("a product page reached through a collection is a product page only", () => {
    const html = renderEmbed({
      ...base,
      template: { name: "product" },
      product: product(10, "Panjabi"),
      collection: { id: 5, title: "Panjabi", products: [product(10, "Panjabi")] },
    });
    const page = jsonBlock<PageData>(html, "trackr-page");
    expect(page).toHaveProperty("product");
    expect(page).not.toHaveProperty("collection");
  });

  const customer = {
    id: 7001,
    email: "rahim@example.com",
    first_name: "Rahim",
    last_name: 'Uddin "Jr"',
    phone: "+8801712345678",
    default_address: { first_name: "Rahim", last_name: "Uddin", address1: "House 12", address2: null, city: "Dhaka", province_code: "C", zip: "1207", country_code: "BD", phone: "01712-345678" },
  };

  test("a logged-in customer's details are printed when user data is on", () => {
    const page = jsonBlock<PageData>(renderEmbed({ ...base, customer }), "trackr-page");
    expect(page.loggedIn).toBe(true);
    expect(page.customer).toEqual({
      id: 7001,
      email: "rahim@example.com",
      first_name: "Rahim",
      last_name: 'Uddin "Jr"',
      phone: "+8801712345678",
      address: { first_name: "Rahim", last_name: "Uddin", address1: "House 12", address2: null, city: "Dhaka", province_code: "C", zip: "1207", country_code: "BD", phone: "01712-345678" },
    });
  });

  test("a customer without an address", () => {
    const page = jsonBlock<PageData>(renderEmbed({ ...base, customer: { ...customer, default_address: null } }), "trackr-page");
    expect(page.customer).not.toHaveProperty("address");
    expect(page.customer!.email).toBe("rahim@example.com");
  });

  test("with user data off, nothing about the customer is in the page", () => {
    const html = renderEmbed({ ...base, app: app({ ...config, userData: false }), customer });
    const page = jsonBlock<PageData>(html, "trackr-page");
    expect(page.loggedIn).toBe(true);
    expect(page).not.toHaveProperty("customer");
    expect(html).not.toContain("rahim@example.com");
    expect(html).not.toContain("1712345678");
  });
});

describe("the embed's schema", () => {
  const liquid = readFileSync(
    join(dirname(fileURLToPath(import.meta.url)), "..", "extensions", "trackr-theme", "blocks", "trackr.liquid"),
    "utf8",
  );

  test("is an app embed in the head", () => {
    const schema = JSON.parse(/{% schema %}([\s\S]*?){% endschema %}/.exec(liquid)![1]);
    expect(schema).toMatchObject({ name: "Trackr BD", target: "head" });
    expect(schema.name.length).toBeLessThanOrEqual(25);
  });
});
