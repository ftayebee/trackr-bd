import { eventId, eventName, type EventName } from "../../shared/events";
import { money } from "../../shared/items";
import type { PublicConfig } from "../../shared/settings";
import type { CartData, PageData } from "../types";
import { cartLineId, userData } from "./items";

/** What every part of the events script works with. `cart` is the cart as last seen. */
export interface Ctx {
  config: PublicConfig;
  page: PageData;
  cart: CartData;
  win: Window;
  /** The cookie write that is on its way to the shop, so the same one is not sent twice. */
  cookieWrite?: string;
}

/** The whole cart, added to e-commerce events when "Decorate" is on. */
function cartState(ctx: Ctx): Record<string, unknown> {
  return {
    cart_id: ctx.cart.token,
    cart_quantity: ctx.cart.item_count,
    cart_value: money(ctx.cart.total_price / 100),
    currency: ctx.cart.currency || ctx.page.currency,
    lines: ctx.cart.items.map((l) => ({
      item_variant: l.variant_title,
      item_id: cartLineId(ctx.config, l),
      item_sku: l.sku,
      item_name: l.product_title,
      quantity: l.quantity,
      line_total_price: money((l.final_price * l.quantity) / 100),
      price: money(l.final_price / 100),
    })),
  };
}

/**
 * Push an event to the dataLayer under the name the shop chose, with an event ID, the logged-in customer's
 * details, and (for e-commerce events) a cleared `ecommerce` first, as Google recommends.
 */
export function push(ctx: Ctx, name: EventName | "login", data: Record<string, unknown>): void {
  const dataLayer = (ctx.win.dataLayer = ctx.win.dataLayer || []);
  const event: Record<string, unknown> = { event: eventName(ctx.config, name), event_id: eventId(name) };
  for (const key of Object.keys(data)) event[key] = data[key];

  const customer = userData(ctx.config, ctx.page.customer);
  const own = data.user_data as Record<string, unknown> | undefined;
  if (customer || own) event.user_data = { ...customer, ...own };

  if (data.ecommerce) {
    if (ctx.config.decorate) event.cart_state = cartState(ctx);
    dataLayer.push({ ecommerce: null });
  }
  dataLayer.push(event);
}
