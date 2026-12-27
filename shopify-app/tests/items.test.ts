import { describe, expect, test } from "vitest";
import { itemId, money, numericId } from "../shared/items";

const c = { itemIdSource: "variant_id", itemIdPrefix: "", shopCountry: "BD" } as const;

describe("item_id", () => {
  test("the variant ID by default, the product ID when there is no variant", () => {
    expect(itemId(c, { productId: 10, variantId: 77 })).toBe("77");
    expect(itemId(c, { productId: 10 })).toBe("10");
    expect(itemId(c, { productId: 10, variantId: null })).toBe("10");
  });

  test("the product ID when chosen", () => {
    expect(itemId({ ...c, itemIdSource: "product_id" }, { productId: 10, variantId: 77 })).toBe("10");
  });

  test("the SKU with a prefix", () => {
    expect(
      itemId({ ...c, itemIdSource: "sku", itemIdPrefix: "wc_" }, { productId: 10, variantId: 77, sku: "TSHIRT-M" }),
    ).toBe("wc_TSHIRT-M");
  });

  test("a variant without a SKU uses its variant ID, never the prefix alone", () => {
    expect(itemId({ ...c, itemIdSource: "sku", itemIdPrefix: "wc_" }, { productId: 10, variantId: 77, sku: "" })).toBe("wc_77");
    expect(itemId({ ...c, itemIdSource: "sku", itemIdPrefix: "wc_" }, { productId: 10, variantId: 77, sku: "  " })).toBe("wc_77");
    expect(itemId({ ...c, itemIdSource: "sku" }, { productId: 10, sku: null })).toBe("10");
  });

  test("the Shopify product feed's ID ignores the prefix", () => {
    expect(itemId({ ...c, itemIdSource: "shopify_feed", itemIdPrefix: "x" }, { productId: 10, variantId: 77 })).toBe(
      "shopify_BD_10_77",
    );
    expect(itemId({ ...c, itemIdSource: "shopify_feed", shopCountry: "" }, { productId: 10, variantId: 77 })).toBe(
      "shopify_BD_10_77",
    );
    expect(itemId({ ...c, itemIdSource: "shopify_feed", shopCountry: "US" }, { productId: 10, variantId: 77 })).toBe(
      "shopify_US_10_77",
    );
  });

  test("Shopify's long IDs are cut down to their number", () => {
    expect(itemId(c, { productId: "gid://shopify/Product/10", variantId: "gid://shopify/ProductVariant/77" })).toBe("77");
  });
});

describe("money", () => {
  test("a number with two decimals", () => {
    expect(money("2440.005")).toBe(2440.01);
    expect(money("1190.00")).toBe(1190);
    expect(money(59.999)).toBe(60);
    expect(money(1.005)).toBe(1.01);
  });

  test("anything that is not a number is 0", () => {
    expect(money(undefined)).toBe(0);
    expect(money("abc")).toBe(0);
    expect(money(null)).toBe(0);
  });
});

describe("numeric IDs", () => {
  test("from a number, a string or a Shopify global ID", () => {
    expect(numericId(123)).toBe("123");
    expect(numericId("123")).toBe("123");
    expect(numericId("gid://shopify/Order/123?x=1")).toBe("123");
    expect(numericId("gid://shopify/OrderIdentity/5512")).toBe("5512");
  });

  test("nothing gives ''", () => {
    expect(numericId(null)).toBe("");
    expect(numericId(undefined)).toBe("");
    expect(numericId("abc")).toBe("");
  });
});
