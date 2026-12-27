import { watchAccount } from "./account";
import { watchCart } from "./cart";
import { watchLeads } from "./leads";
import { viewCart, watchCollection, watchProduct } from "./product";
import type { Ctx } from "./push";

/**
 * The events script: runs once per page, after the head script has put the settings and page data on
 * `window.__trackr`.
 */
export function start(win: Window): void {
  const trackr = win.__trackr;
  if (!trackr || trackr.started || !trackr.config || !trackr.page) return;
  trackr.started = true;

  const { config, page } = trackr;
  const cart = page.cart && Array.isArray(page.cart.items) ? page.cart : { token: null, currency: page.currency, total_price: 0, item_count: 0, items: [] };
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
