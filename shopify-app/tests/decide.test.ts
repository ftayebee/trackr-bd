import { describe, expect, test } from "vitest";
import { decide, normalizeTopic } from "../shared/decide";
import { fromRestOrder } from "../shared/order";
import { DEFAULT_SETTINGS, type Settings } from "../shared/settings";
import cod from "./fixtures/order-cod.json";

const o = fromRestOrder(cod)!;
const now = Date.parse(cod.processed_at) + 60 * 60 * 1000;
const all: Settings = { ...DEFAULT_SETTINGS, webhookPaid: true, webhookFulfilled: true };
const confirmed: Settings = { ...all, purchaseTiming: "confirmed" };

describe("topic names", () => {
  test("both of Shopify's spellings are understood", () => {
    expect(normalizeTopic("ORDERS_PARTIALLY_FULFILLED")).toBe("orders/partially_fulfilled");
    expect(normalizeTopic("orders/partially_fulfilled")).toBe("orders/partially_fulfilled");
    expect(normalizeTopic("ORDERS_CREATE")).toBe("orders/create");
    expect(normalizeTopic("REFUNDS_CREATE")).toBe("refunds/create");
  });
});

describe("purchase at checkout", () => {
  test("a new order is a purchase", () => {
    expect(decide("orders/create", all, o, now)).toEqual({ event: "purchase", serverOnly: false });
    expect(decide("ORDERS_CREATE", all, o, now)).toEqual({ event: "purchase", serverOnly: false });
  });

  test("paid and fulfilled send their own events when switched on", () => {
    expect(decide("orders/paid", all, o, now)).toEqual({ event: "order_paid", serverOnly: false });
    expect(decide("orders/fulfilled", all, o, now)).toEqual({ event: "order_completed", serverOnly: false });
    expect(decide("orders/partially_fulfilled", all, o, now)).toEqual({ event: "order_completed", serverOnly: false });
  });

  test("each switch that is off sends nothing", () => {
    expect(decide("orders/create", { ...all, webhookPurchase: false }, o, now)).toBeNull();
    expect(decide("orders/paid", DEFAULT_SETTINGS, o, now)).toBeNull();
    expect(decide("orders/fulfilled", DEFAULT_SETTINGS, o, now)).toBeNull();
  });
});

describe("purchase when the order is confirmed", () => {
  test("a new order sends nothing", () => {
    expect(decide("orders/create", confirmed, o, now)).toBeNull();
  });

  test("paid or fulfilled is the purchase, marked as server-only", () => {
    expect(decide("orders/paid", confirmed, o, now)).toEqual({ event: "purchase", serverOnly: true });
    expect(decide("ORDERS_PAID", confirmed, o, now)).toEqual({ event: "purchase", serverOnly: true });
    expect(decide("orders/fulfilled", confirmed, o, now)).toEqual({ event: "purchase", serverOnly: true });
    expect(decide("orders/partially_fulfilled", confirmed, o, now)).toEqual({ event: "purchase", serverOnly: true });
  });

  test("the extra paid and fulfilled events are not sent on top", () => {
    expect(decide("orders/paid", { ...confirmed, webhookPurchase: false }, o, now)).toBeNull();
  });

  test("a cancelled order is never a purchase", () => {
    expect(decide("ORDERS_PAID", confirmed, { ...o, cancelled: true }, now)).toBeNull();
    expect(decide("orders/fulfilled", confirmed, { ...o, cancelled: true }, now)).toBeNull();
  });
});

describe("orders that are never sent", () => {
  test("webhooks switched off", () => {
    expect(decide("orders/create", { ...all, webhooks: false }, o, now)).toBeNull();
  });

  test("point-of-sale orders", () => {
    expect(decide("orders/create", all, { ...o, source_name: "pos" }, now)).toBeNull();
  });

  test("orders processed more than two days ago", () => {
    const threeDaysAgo = new Date(now - 3 * 24 * 60 * 60 * 1000).toISOString();
    expect(decide("orders/create", all, { ...o, processed_at: threeDaysAgo }, now)).toBeNull();
    const yesterday = new Date(now - 24 * 60 * 60 * 1000).toISOString();
    expect(decide("orders/create", all, { ...o, processed_at: yesterday }, now)).not.toBeNull();
  });

  test("topics the app does not handle", () => {
    expect(decide("orders/cancelled", all, o, now)).toBeNull();
    expect(decide("refunds/create", all, o, now)).toBeNull();
  });
});

describe("orders confirmed long after they were placed", () => {
  const day = 24 * 60 * 60 * 1000;
  const fiveDaysLater = now + 5 * day;

  test("a cash-on-delivery order paid or fulfilled on day five is still the purchase", () => {
    expect(decide("orders/paid", confirmed, o, fiveDaysLater)).toEqual({ event: "purchase", serverOnly: true });
    expect(decide("orders/fulfilled", confirmed, o, fiveDaysLater)).toEqual({ event: "purchase", serverOnly: true });
    expect(decide("ORDERS_PARTIALLY_FULFILLED", confirmed, o, fiveDaysLater)).toEqual({ event: "purchase", serverOnly: true });
  });

  test("order_paid and order_completed are sent however late", () => {
    expect(decide("orders/paid", all, o, fiveDaysLater)).toEqual({ event: "order_paid", serverOnly: false });
    expect(decide("orders/fulfilled", all, o, fiveDaysLater)).toEqual({ event: "order_completed", serverOnly: false });
  });

  test("an imported order, created in Shopify long after it was processed, is never sent", () => {
    const imported = { ...o, processed_at: new Date(o.created_ms - 30 * day).toISOString() };
    for (const topic of ["orders/create", "orders/paid", "orders/fulfilled"]) {
      expect(decide(topic, all, imported, o.created_ms + 60_000)).toBeNull();
      expect(decide(topic, confirmed, imported, o.created_ms + 60_000)).toBeNull();
    }
  });
});
