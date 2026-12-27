import type { OrderLike } from "./order";
import type { Settings } from "./settings";

/** Two days: past this, an order that only now appears is an import, not a sale. */
const MAX_AGE_MS = 48 * 60 * 60 * 1000;

/** Shopify names a topic `orders/create` in configuration and `ORDERS_CREATE` in code. Both become the first. */
export function normalizeTopic(t: string): string {
  const topic = String(t || "").trim();
  if (topic.indexOf("/") !== -1) return topic.toLowerCase();
  const lower = topic.toLowerCase();
  const cut = lower.indexOf("_");
  return cut === -1 ? lower : lower.slice(0, cut) + "/" + lower.slice(cut + 1);
}

export interface Decision {
  event: "purchase" | "order_paid" | "order_completed";
  /** True when no browser copy of the purchase exists: the gateway then counts it for the Purchases chart. */
  serverOnly: boolean;
}

/** Which webhook, if any, an order topic sends for this shop's settings. */
export function decide(topic: string, s: Settings, o: OrderLike, nowMs: number): Decision | null {
  if (!s.webhooks) return null;
  if ((o.source_name || "").toLowerCase() === "pos") return null;

  const processed = Date.parse(o.processed_at || "");
  const kind = normalizeTopic(topic);
  // An order created in Shopify long after it was processed was imported from another system: never a new sale.
  if (processed && o.created_ms && o.created_ms - processed > MAX_AGE_MS) return null;
  // The same for a new-order webhook that arrives days late. Paid and fulfilled have no such limit: a cash on
  // delivery order is often confirmed a week after it was placed.
  if (kind === "orders/create" && processed && nowMs - processed > MAX_AGE_MS) return null;

  const confirmed = s.purchaseTiming === "confirmed";

  switch (kind) {
    case "orders/create":
      return !confirmed && s.webhookPurchase ? { event: "purchase", serverOnly: false } : null;
    case "orders/paid":
      if (confirmed) return s.webhookPurchase && !o.cancelled ? { event: "purchase", serverOnly: true } : null;
      return s.webhookPaid ? { event: "order_paid", serverOnly: false } : null;
    case "orders/fulfilled":
    case "orders/partially_fulfilled":
      if (confirmed) return s.webhookPurchase && !o.cancelled ? { event: "purchase", serverOnly: true } : null;
      return s.webhookFulfilled ? { event: "order_completed", serverOnly: false } : null;
    default:
      return null;
  }
}
