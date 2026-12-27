import { decide, normalizeTopic } from "../../shared/decide";
import { emptyOrder, fromRestOrder, orderBody, refundBody, type OrderLike } from "../../shared/order";
import { numericId } from "../../shared/items";
import { webhookEndpoint } from "../../shared/settings";
import type { ShopRecord } from "../models/settings.server";

/** What handling a webhook needs from outside, so tests can stand in for Shopify and the server container. */
export interface Deps {
  getShop: (shop: string) => Promise<ShopRecord>;
  claim: (shop: string, key: string) => Promise<boolean>;
  release: (shop: string, key: string) => Promise<void>;
  /** Whether an event's key was claimed: it was sent, or is being sent. */
  wasSent: (shop: string, key: string) => Promise<boolean>;
  forward: (url: string, body: unknown, opt: { serverOnly: boolean }) => Promise<boolean>;
  isNewCustomer: (o: OrderLike) => Promise<boolean | undefined>;
  fetchOrder: (orderId: string) => Promise<OrderLike | null>;
  now: () => number;
  /** One line per webhook: shop, topic, order ID and what became of it. Never anything about the shopper. */
  log: (line: string) => void;
}

/** 200 tells Shopify the webhook is dealt with; 503 asks it to send the webhook again later. */
type Status = 200 | 503;

type Outcome = "sent" | "already-sent" | "failed";

async function sendOnce(
  d: Deps,
  shop: string,
  key: string,
  url: string,
  serverOnly: boolean,
  build: () => Promise<unknown>,
): Promise<Outcome> {
  // The claim is taken before sending, so two webhooks for one order can't both send.
  if (!(await d.claim(shop, key))) return "already-sent";

  let delivered = false;
  try {
    const body = await build();
    delivered = body ? await d.forward(url, body, { serverOnly }) : true;
  } catch {
    delivered = false;
  }

  if (!delivered) {
    await d.release(shop, key);
    return "failed";
  }
  return "sent";
}

function report(d: Deps, shop: string, topic: string, orderId: string, rest: string): void {
  try {
    d.log(`trackr webhook shop=${shop} topic=${normalizeTopic(topic)} order=${orderId || "unknown"} ${rest}`);
  } catch {
    // A log that can't be written must not lose the webhook.
  }
}

/** An orders/create, orders/paid, orders/fulfilled or orders/partially_fulfilled webhook. */
export async function handleOrder(d: Deps, shop: string, topic: string, payload: unknown): Promise<Status> {
  const order = fromRestOrder(payload);
  if (!order) {
    report(d, shop, topic, "", "outcome=skipped reason=not-an-order");
    return 200;
  }

  const record = await d.getShop(shop);
  const url = webhookEndpoint(record.settings);
  if (!url) {
    report(d, shop, topic, order.id, "outcome=skipped reason=no-server-url");
    return 200;
  }
  const decision = decide(topic, record.settings, order, d.now());
  if (!decision) {
    report(d, shop, topic, order.id, "outcome=skipped reason=not-wanted");
    return 200;
  }

  // One key for all three events: an order is one purchase to the ad platforms, whichever event reports it.
  const outcome = await sendOnce(d, shop, `purchase:${order.id}`, url, decision.serverOnly, async () => {
    let newCustomer: boolean | undefined;
    if (decision.event === "purchase") {
      try {
        newCustomer = await d.isNewCustomer(order);
      } catch {
        newCustomer = undefined;
      }
    }
    return orderBody(order, decision.event, {
      settings: record.settings,
      shopCountry: record.shopCountry,
      newCustomer,
    });
  });
  report(d, shop, topic, order.id, `event=${decision.event} outcome=${outcome}`);
  return outcome === "failed" ? 503 : 200;
}

/** A refunds/create webhook. The refund has no shopper in it, so the order is read for that. */
export async function handleRefund(d: Deps, shop: string, payload: unknown): Promise<Status> {
  const topic = "refunds/create";
  const p = payload && typeof payload === "object" ? (payload as Record<string, unknown>) : {};
  const refundId = numericId(p.id);
  const orderId = numericId(p.order_id);
  if (refundId === "" || orderId === "") {
    report(d, shop, topic, orderId, "outcome=skipped reason=not-a-refund");
    return 200;
  }

  const record = await d.getShop(shop);
  const url = webhookEndpoint(record.settings);
  if (!url) {
    report(d, shop, topic, orderId, "outcome=skipped reason=no-server-url");
    return 200;
  }
  if (!record.settings.webhooks || !record.settings.webhookRefund) {
    report(d, shop, topic, orderId, "outcome=skipped reason=not-wanted");
    return 200;
  }
  // When purchases wait for confirmation, an order cancelled before it was confirmed was never reported:
  // refunding it would take away revenue that was never counted.
  if (record.settings.purchaseTiming === "confirmed" && !(await d.wasSent(shop, `purchase:${orderId}`))) {
    report(d, shop, topic, orderId, "outcome=skipped reason=purchase-not-sent");
    return 200;
  }

  const outcome = await sendOnce(d, shop, `refund:${refundId}`, url, false, async () => {
    let order: OrderLike | null = null;
    try {
      order = await d.fetchOrder(orderId);
    } catch {
      order = null;
    }
    return refundBody(order ?? emptyOrder(orderId), payload, {
      settings: record.settings,
      shopCountry: record.shopCountry,
    });
  });
  report(d, shop, topic, orderId, `event=refund outcome=${outcome}`);
  return outcome === "failed" ? 503 : 200;
}
