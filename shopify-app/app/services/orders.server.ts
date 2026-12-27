import { decide } from "../../shared/decide";
import { emptyOrder, fromRestOrder, orderBody, refundBody, type OrderLike } from "../../shared/order";
import { numericId } from "../../shared/items";
import { webhookEndpoint } from "../../shared/settings";
import type { ShopRecord } from "../models/settings.server";

/** What handling a webhook needs from outside, so tests can stand in for Shopify and the server container. */
export interface Deps {
  getShop: (shop: string) => Promise<ShopRecord>;
  claim: (shop: string, key: string) => Promise<boolean>;
  release: (shop: string, key: string) => Promise<void>;
  forward: (url: string, body: unknown, opt: { serverOnly: boolean }) => Promise<boolean>;
  isNewCustomer: (o: OrderLike) => Promise<boolean | undefined>;
  fetchOrder: (orderId: string) => Promise<OrderLike | null>;
  now: () => number;
}

/** 200 tells Shopify the webhook is dealt with; 503 asks it to send the webhook again later. */
type Status = 200 | 503;

async function sendOnce(
  d: Deps,
  shop: string,
  key: string,
  url: string,
  serverOnly: boolean,
  build: () => Promise<unknown>,
): Promise<Status> {
  // The claim is taken before sending, so two webhooks for one order can't both send.
  if (!(await d.claim(shop, key))) return 200;

  let delivered = false;
  try {
    const body = await build();
    delivered = body ? await d.forward(url, body, { serverOnly }) : true;
  } catch {
    delivered = false;
  }

  if (!delivered) {
    await d.release(shop, key);
    return 503;
  }
  return 200;
}

/** An orders/create, orders/paid, orders/fulfilled or orders/partially_fulfilled webhook. */
export async function handleOrder(d: Deps, shop: string, topic: string, payload: unknown): Promise<Status> {
  const order = fromRestOrder(payload);
  if (!order) return 200;

  const record = await d.getShop(shop);
  const url = webhookEndpoint(record.settings);
  const decision = decide(topic, record.settings, order, d.now());
  if (!url || !decision) return 200;

  // One key for all three events: an order is one purchase to the ad platforms, whichever event reports it.
  return sendOnce(d, shop, `purchase:${order.id}`, url, decision.serverOnly, async () => {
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
}

/** A refunds/create webhook. The refund has no shopper in it, so the order is read for that. */
export async function handleRefund(d: Deps, shop: string, payload: unknown): Promise<Status> {
  const p = payload && typeof payload === "object" ? (payload as Record<string, unknown>) : {};
  const refundId = numericId(p.id);
  const orderId = numericId(p.order_id);
  if (refundId === "" || orderId === "") return 200;

  const record = await d.getShop(shop);
  const url = webhookEndpoint(record.settings);
  if (!url || !record.settings.webhooks || !record.settings.webhookRefund) return 200;

  return sendOnce(d, shop, `refund:${refundId}`, url, false, async () => {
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
}
