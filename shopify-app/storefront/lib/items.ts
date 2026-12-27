import { itemId, money } from "../../shared/items";
import { normalizeUserDataPhones } from "../../shared/phone";
import type { PublicConfig } from "../../shared/settings";
import type { CartLine, CustomerData, VariantData } from "../types";

type Item = Record<string, unknown>;

/** Drop keys with nothing in them. */
function compact(item: Item): Item {
  const out: Item = {};
  for (const key of Object.keys(item)) {
    const value = item[key];
    if (value !== "" && value !== null && value !== undefined) out[key] = value;
  }
  return out;
}

/** Shopify's image addresses come without a scheme. */
function imageUrl(src: string | null | undefined): string {
  if (!src) return "";
  return src.indexOf("//") === 0 ? "https:" + src : src;
}

function idConfig(c: PublicConfig) {
  return { itemIdSource: c.itemIdSource, itemIdPrefix: c.itemIdPrefix, shopCountry: c.shopCountry };
}

/** An item for a product and one of its variants, as on product and collection pages. */
export function productItem(
  c: PublicConfig,
  p: { id: number; title: string; vendor: string; type: string; image?: string },
  v: VariantData,
  extra: Item = {},
): Item {
  return compact({
    item_name: p.title,
    item_brand: c.itemBrand === "vendor" ? p.vendor : "",
    item_id: itemId(idConfig(c), { productId: p.id, variantId: v.id, sku: v.sku }),
    item_sku: v.sku,
    item_category: p.type,
    price: money(v.price / 100),
    item_variant: v.title === "Default Title" ? "" : v.title,
    quantity: 1,
    imageUrl: imageUrl(v.image || p.image),
    ...extra,
  });
}

export function cartLineId(c: PublicConfig, l: CartLine): string {
  return itemId(idConfig(c), { productId: l.product_id, variantId: l.variant_id, sku: l.sku });
}

/** An item for a cart line. `quantity` is the changed quantity for add and remove events. */
export function cartItem(c: PublicConfig, l: CartLine, index: number, quantity = l.quantity): Item {
  return compact({
    item_name: l.product_title,
    item_brand: c.itemBrand === "vendor" ? l.vendor : "",
    item_id: cartLineId(c, l),
    item_sku: l.sku,
    item_category: l.product_type,
    price: money(l.final_price / 100),
    item_variant: l.variant_title === "Default Title" ? "" : l.variant_title,
    quantity,
    index,
    imageUrl: imageUrl(l.image),
  });
}

/** The logged-in customer's details in the plugin's keys, or nothing when user data is off or nobody is logged in. */
export function userData(c: PublicConfig, customer: CustomerData | undefined): Record<string, unknown> | undefined {
  if (!c.userData || !customer) return undefined;
  const a = customer.address;
  const data = normalizeUserDataPhones(
    {
      customer_id: customer.id ? String(customer.id) : "",
      email: customer.email || "",
      first_name: customer.first_name || "",
      last_name: customer.last_name || "",
      billing_first_name: (a && a.first_name) || "",
      billing_last_name: (a && a.last_name) || "",
      billing_address: a ? [a.address1 || "", a.address2 || ""].join(" ").trim() : "",
      billing_postcode: (a && a.zip) || "",
      billing_country: (a && a.country_code) || "",
      billing_state: (a && a.province_code) || "",
      billing_city: (a && a.city) || "",
      billing_email: customer.email || "",
      billing_phone: (a && a.phone) || customer.phone || "",
    },
    c.phoneCountry,
  );
  return Object.keys(data).length ? data : undefined;
}
