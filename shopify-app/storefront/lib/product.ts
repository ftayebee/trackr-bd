import { money } from "../../shared/items";
import type { CollectionData, ProductData, VariantData } from "../types";
import { cartItem, productItem } from "./items";
import { push, type Ctx } from "./push";

function currency(ctx: Ctx): string {
  return ctx.page.currency || ctx.cart.currency;
}

/** view_item for the variant the page shows, and again whenever the shopper picks another one. */
export function watchProduct(ctx: Ctx, product: ProductData): void {
  const win = ctx.win;
  const find = (id: number | null): VariantData | undefined => {
    if (id === null) return undefined;
    for (const v of product.variants) if (v.id === id) return v;
    return undefined;
  };

  // Themes say which variant is chosen in the address (?variant=), in the product form's hidden input, or both.
  const fromUrl = (): number | null => {
    const match = /[?&]variant=(\d+)/.exec(win.location.search);
    return match ? Number(match[1]) : null;
  };
  const fromForm = (): number | null => {
    const input = win.document.querySelector<HTMLInputElement | HTMLSelectElement>('form[action*="/cart/add"] [name="id"]');
    return input && /^\d+$/.test(input.value) ? Number(input.value) : null;
  };

  const view = (variant: VariantData) => {
    push(ctx, "view_item", {
      ecomm_pagetype: "product",
      ecommerce: { currency: currency(ctx), value: money(variant.price / 100), items: [productItem(ctx.config, product, variant)] },
    });
  };

  let lastUrl = fromUrl();
  let lastForm = fromForm();
  let shown = find(lastUrl) || find(lastForm) || find(product.selected) || product.variants[0];
  if (!shown) return;
  view(shown);

  const check = () => {
    const url = fromUrl();
    const form = fromForm();
    // Whichever of the two changed is the one the theme keeps up to date.
    let next: VariantData | undefined;
    if (url !== lastUrl) next = find(url);
    if (!next && form !== lastForm) next = find(form);
    lastUrl = url;
    lastForm = form;
    if (next && next.id !== shown.id) {
      shown = next;
      view(next);
    }
  };
  const later = () => {
    win.setTimeout(check, 0);
  };

  win.document.addEventListener("change", later, true);
  win.addEventListener("popstate", later);
  for (const method of ["pushState", "replaceState"] as const) {
    const original = win.history[method];
    win.history[method] = function (this: History, ...args: Parameters<History["pushState"]>) {
      const result = original.apply(this, args);
      later();
      return result;
    };
  }
}

/** view_item_list for the products a collection page lists, and select_item when one of them is clicked. */
export function watchCollection(ctx: Ctx, collection: CollectionData): void {
  if (!collection.products || !collection.products.length) return;

  const list = { item_list_id: collection.id, item_list_name: collection.title };
  const item = (index: number) => {
    const p = collection.products[index];
    return productItem(ctx.config, p, p.variant, { ...list, index: index + 1 });
  };

  push(ctx, "view_item_list", {
    ecomm_pagetype: "category",
    ecommerce: { currency: currency(ctx), ...list, items: collection.products.map((_, i) => item(i)) },
  });

  ctx.win.document.addEventListener(
    "click",
    (event) => {
      const target = event.target as Element | null;
      const link = target && typeof target.closest === "function" ? target.closest("a[href]") : null;
      if (!link) return;
      const match = /\/products\/([^/?#]+)/.exec(link.getAttribute("href") || "");
      if (!match) return;
      let handle = match[1];
      try {
        handle = decodeURIComponent(handle);
      } catch {
        // Keep the handle as written.
      }
      for (let i = 0; i < collection.products.length; i++) {
        if (collection.products[i].handle === handle) {
          push(ctx, "select_item", {
            ecomm_pagetype: "category",
            ecommerce: { currency: currency(ctx), collection_id: collection.id, ...list, items: [item(i)] },
          });
          return;
        }
      }
    },
    true,
  );
}

/** view_cart on the cart page. */
export function viewCart(ctx: Ctx): void {
  if (!ctx.cart.items.length) return;
  const total = money(ctx.cart.total_price / 100);
  push(ctx, "view_cart", {
    ecomm_pagetype: "basket",
    cart_quantity: ctx.cart.items.length,
    cart_total: total,
    ecommerce: {
      currency: ctx.cart.currency || ctx.page.currency,
      value: total,
      items: ctx.cart.items.map((l, i) => cartItem(ctx.config, l, i + 1)),
    },
  });
}
