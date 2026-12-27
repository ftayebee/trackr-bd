import { watchAccount } from "./account";
import { watchCart } from "./cart";
import { watchLeads } from "./leads";
import { viewCart, watchCollection, watchProduct } from "./product";
import type { Ctx } from "./push";
import type { CartData } from "../types";

/**
 * The cart's token. Shopify's theme code gives the page a cart without one; the shop's own `cart` cookie holds
 * it, as /cart.js reports it.
 */
function cartToken(win: Window): string | null {
  const found = /(?:^|;\s*)cart=([^;]*)/.exec(win.document.cookie || "");
  if (!found || !found[1]) return null;
  try {
    return decodeURIComponent(found[1]);
  } catch {
    return found[1];
  }
}

/**
 * The events script: runs once per page, after the head script has put the settings and page data on
 * `window.__trackr`.
 */
export function start(win: Window): void {
  const trackr = win.__trackr;
  if (!trackr || trackr.started || !trackr.config || !trackr.page) return;
  trackr.started = true;

  const { config, page } = trackr;
  const cart: CartData = page.cart && Array.isArray(page.cart.items) ? page.cart : { token: null, currency: page.currency, total_price: 0, item_count: 0, items: [] };
  if (!cart.token) cart.token = cartToken(win);
  const ctx: Ctx = { config, page, cart, win };
  const ecommerce = !!config.ecommerce;

  const step = (run: () => void) => {
    try {
      run();
    } catch {
      // One part failing must not stop the others, or the shop's page.
    }
  };

  step(() => watchAccount(ctx, { events: ecommerce }));
  if (ecommerce) {
    step(() => {
      if (page.product) watchProduct(ctx, page.product);
      else if (page.collection) watchCollection(ctx, page.collection);
      else if (page.template === "cart") viewCart(ctx);
    });
  }
  step(() => watchCart(ctx, { events: ecommerce }));
  if (config.leads) step(() => watchLeads(ctx));
}
