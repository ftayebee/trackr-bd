import type { ItemIdSource } from "./settings";

export interface ItemIdConfig {
  itemIdSource: ItemIdSource;
  itemIdPrefix: string;
  shopCountry: string;
}

/** A Shopify ID as its number: 123, "123" and "gid://shopify/Order/123?x=1" all give "123". */
export function numericId(v: unknown): string {
  if (typeof v === "number" && isFinite(v)) return String(Math.trunc(v));
  if (typeof v !== "string") return "";
  const match = /(\d+)(?:[?#].*)?$/.exec(v.trim());
  return match ? match[1] : "";
}

/**
 * The item_id of a product, chosen so it can match the product feed the shop gives Meta, Google or TikTok.
 * A variant with no SKU falls back to its variant ID: an ID made of the prefix alone would match every product.
 */
export function itemId(
  c: ItemIdConfig,
  p: { productId: string | number; variantId?: string | number | null; sku?: string | null },
): string {
  const product = numericId(p.productId);
  const variant = numericId(p.variantId) || product;

  switch (c.itemIdSource) {
    case "product_id":
      return c.itemIdPrefix + product;
    case "sku": {
      const sku = typeof p.sku === "string" ? p.sku.trim() : "";
      return c.itemIdPrefix + (sku || variant);
    }
    case "shopify_feed":
      return "shopify_" + (c.shopCountry || "BD") + "_" + product + "_" + variant;
    default:
      return c.itemIdPrefix + variant;
  }
}

/** An amount as a number with two decimals. Anything that is not a number is 0. */
export function money(v: unknown): number {
  if (v === null || v === undefined || v === "") return 0;
  const n = Number(v);
  if (!isFinite(n)) return 0;
  // Shifting the decimal point in text avoids 1.005 * 100 = 100.49999999999999.
  const shifted = Number(n + "e2");
  const rounded = isFinite(shifted) ? Number(Math.round(shifted) + "e-2") : Math.round(n * 100) / 100;
  return isFinite(rounded) ? rounded : 0;
}
