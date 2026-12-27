import { beforeEach, describe, expect, test } from "vitest";
import { claim, release, wasSent } from "../app/models/sent-event.server";
import { getShop, saveSettings } from "../app/models/settings.server";
import { handleOrder, handleRefund, type Deps } from "../app/services/orders.server";
import { fromRestOrder } from "../shared/order";
import { DEFAULT_SETTINGS, type Settings } from "../shared/settings";
import cod from "./fixtures/order-cod.json";
import refund from "./fixtures/refund.json";
import { resetDb } from "./helpers/db";

interface Sent {
  url: string;
  body: any;
  serverOnly: boolean;
}

const shop = "one.myshopify.com";
const now = Date.parse(cod.processed_at) + 60_000;
const connected: Settings = { ...DEFAULT_SETTINGS, serverUrl: "https://data.shop.com" };

let sent: Sent[];
let logs: string[];
let deps: Deps;

beforeEach(async () => {
  await resetDb();
  await saveSettings(shop, connected);
  sent = [];
  logs = [];
  deps = {
    getShop,
    claim,
    release,
    wasSent,
    log: (line) => logs.push(line),
    forward: async (url, body, opt) => {
      sent.push({ url, body, serverOnly: opt.serverOnly });
      return true;
    },
    isNewCustomer: async () => true,
    fetchOrder: async () => fromRestOrder(cod),
    now: () => now,
  };
});

describe("an order webhook from Shopify", () => {
  test("a new order is sent to the server container as a purchase", async () => {
    expect(await handleOrder(deps, shop, "orders/create", cod)).toBe(200);
    expect(sent).toHaveLength(1);
    expect(sent[0].url).toBe("https://data.shop.com/trackr/wp");
    expect(sent[0].serverOnly).toBe(false);
    expect(sent[0].body).toMatchObject({ event: "purchase", event_id: "purchase_5512" });
    expect(sent[0].body.user_data.new_customer).toBe("true");
  });

  test("an order is sent once, whatever topics follow", async () => {
    const all = { ...connected, webhookPaid: true, webhookFulfilled: true };
    await saveSettings(shop, all);
    await handleOrder(deps, shop, "orders/create", cod);
    expect(await handleOrder(deps, shop, "orders/paid", cod)).toBe(200);
    expect(await handleOrder(deps, shop, "ORDERS_FULFILLED", cod)).toBe(200);
    expect(sent).toHaveLength(1);
  });

  test("a refused delivery answers 503 and Shopify's retry sends it", async () => {
    deps.forward = async () => false;
    expect(await handleOrder(deps, shop, "orders/create", cod)).toBe(503);
    deps.forward = async (url, body, opt) => {
      sent.push({ url, body, serverOnly: opt.serverOnly });
      return true;
    };
    expect(await handleOrder(deps, shop, "orders/create", cod)).toBe(200);
    expect(sent).toHaveLength(1);
  });

  test("the same webhook arriving twice at once is sent once", async () => {
    const results = await Promise.all([
      handleOrder(deps, shop, "orders/create", cod),
      handleOrder(deps, shop, "orders/create", cod),
    ]);
    expect(results).toEqual([200, 200]);
    expect(sent).toHaveLength(1);
  });

  test("with 'when confirmed', the order is sent when paid, as a server-only purchase", async () => {
    await saveSettings(shop, { ...connected, purchaseTiming: "confirmed" });
    expect(await handleOrder(deps, shop, "orders/create", cod)).toBe(200);
    expect(sent).toHaveLength(0);
    expect(await handleOrder(deps, shop, "orders/paid", cod)).toBe(200);
    expect(sent).toHaveLength(1);
    expect(sent[0]).toMatchObject({ serverOnly: true });
    expect(sent[0].body.event).toBe("purchase");
    expect(await handleOrder(deps, shop, "orders/fulfilled", cod)).toBe(200);
    expect(sent).toHaveLength(1);
  });

  test("order_paid does not carry new_customer and does not ask for it", async () => {
    await saveSettings(shop, { ...connected, webhookPurchase: false, webhookPaid: true });
    let asked = 0;
    deps.isNewCustomer = async () => {
      asked++;
      return true;
    };
    await handleOrder(deps, shop, "orders/paid", cod);
    expect(asked).toBe(0);
    expect(sent[0].body.event).toBe("order_paid");
    expect(sent[0].body.user_data).not.toHaveProperty("new_customer");
  });

  test("a failed first-order lookup still sends the purchase", async () => {
    deps.isNewCustomer = async () => {
      throw new Error("throttled");
    };
    expect(await handleOrder(deps, shop, "orders/create", cod)).toBe(200);
    expect(sent[0].body.user_data).not.toHaveProperty("new_customer");
  });

  test("nothing is sent without a server URL, with webhooks off, or for something that is not an order", async () => {
    await saveSettings(shop, DEFAULT_SETTINGS);
    expect(await handleOrder(deps, shop, "orders/create", cod)).toBe(200);
    await saveSettings(shop, { ...connected, webhooks: false });
    expect(await handleOrder(deps, shop, "orders/create", cod)).toBe(200);
    await saveSettings(shop, connected);
    expect(await handleOrder(deps, shop, "orders/create", {})).toBe(200);
    expect(await handleOrder(deps, "unknown.myshopify.com", "orders/create", cod)).toBe(200);
    expect(sent).toHaveLength(0);
  });

  test("the webhook URL setting wins over the server URL", async () => {
    await saveSettings(shop, { ...connected, webhookUrl: "https://hook.shop.com" });
    await handleOrder(deps, shop, "orders/create", cod);
    expect(sent[0].url).toBe("https://hook.shop.com/trackr/wp");
  });
});

describe("a refund webhook from Shopify", () => {
  test("is sent once per refund, with the order's shopper", async () => {
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    expect(sent).toHaveLength(1);
    expect(sent[0].body).toMatchObject({ event: "refund", event_id: "refund_5512-880" });
    expect(sent[0].body.ecommerce.value).toBe(1140);
    expect(sent[0].body.user_data.billing_email).toBe("rahim@example.com");
    expect(sent[0].serverOnly).toBe(false);
  });

  test("a second refund of the same order is sent too", async () => {
    await handleRefund(deps, shop, refund);
    await handleRefund(deps, shop, { ...refund, id: 881 });
    expect(sent.map((s) => s.body.event_id)).toEqual(["refund_5512-880", "refund_5512-881"]);
  });

  test("a refund and its order's purchase don't block each other", async () => {
    await handleOrder(deps, shop, "orders/create", cod);
    await handleRefund(deps, shop, refund);
    expect(sent.map((s) => s.body.event)).toEqual(["purchase", "refund"]);
  });

  test("when the order can't be read, the refund is still sent", async () => {
    deps.fetchOrder = async () => null;
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    expect(sent[0].body.ecommerce).toMatchObject({ transaction_id: "5512", value: 1140, currency: "BDT" });
    expect(sent[0].body).not.toHaveProperty("user_data");
  });

  test("a failing order lookup is treated like an unreadable order", async () => {
    deps.fetchOrder = async () => {
      throw new Error("boom");
    };
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    expect(sent).toHaveLength(1);
  });

  test("a refused delivery answers 503 and can be retried", async () => {
    deps.forward = async () => false;
    expect(await handleRefund(deps, shop, refund)).toBe(503);
    deps.forward = async (url, body, opt) => {
      sent.push({ url, body, serverOnly: opt.serverOnly });
      return true;
    };
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    expect(sent).toHaveLength(1);
  });

  test("nothing is sent with refunds or webhooks off, or without a refund ID", async () => {
    await saveSettings(shop, { ...connected, webhookRefund: false });
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    await saveSettings(shop, { ...connected, webhooks: false });
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    await saveSettings(shop, connected);
    expect(await handleRefund(deps, shop, { order_id: 5512 })).toBe(200);
    expect(sent).toHaveLength(0);
  });
});

describe("refunds when purchases wait for confirmation", () => {
  const confirmed: Settings = { ...connected, purchaseTiming: "confirmed" };

  test("a refund of an order whose purchase was never sent is not sent", async () => {
    await saveSettings(shop, confirmed);
    await handleOrder(deps, shop, "orders/create", cod);
    expect(await handleRefund(deps, shop, refund)).toBe(200);
    expect(sent).toHaveLength(0);
  });

  test("a refund of a confirmed order is sent", async () => {
    await saveSettings(shop, confirmed);
    await handleOrder(deps, shop, "orders/paid", cod);
    await handleRefund(deps, shop, refund);
    expect(sent.map((s) => s.body.event)).toEqual(["purchase", "refund"]);
  });

  test("with purchases at checkout, a refund is sent even for an order from before the app", async () => {
    await handleRefund(deps, shop, refund);
    expect(sent.map((s) => s.body.event)).toEqual(["refund"]);
  });
});

describe("what the log says about each webhook", () => {
  test("sent, already sent, refused and skipped are told apart, without personal data", async () => {
    await handleOrder(deps, shop, "orders/create", cod);
    await handleOrder(deps, shop, "ORDERS_CREATE", cod);
    await handleOrder(deps, shop, "orders/create", { ...cod, id: 6000, source_name: "pos" });
    deps.forward = async () => false;
    await handleOrder(deps, shop, "orders/create", { ...cod, id: 6001 });
    await handleRefund(deps, shop, refund);
    await saveSettings(shop, { ...connected, serverUrl: "" });
    await handleOrder(deps, shop, "orders/create", { ...cod, id: 6002 });

    expect(logs).toEqual([
      "trackr webhook shop=one.myshopify.com topic=orders/create order=5512 event=purchase outcome=sent",
      "trackr webhook shop=one.myshopify.com topic=orders/create order=5512 event=purchase outcome=already-sent",
      "trackr webhook shop=one.myshopify.com topic=orders/create order=6000 outcome=skipped reason=not-wanted",
      "trackr webhook shop=one.myshopify.com topic=orders/create order=6001 event=purchase outcome=failed",
      "trackr webhook shop=one.myshopify.com topic=refunds/create order=5512 event=refund outcome=failed",
      "trackr webhook shop=one.myshopify.com topic=orders/create order=6002 outcome=skipped reason=no-server-url",
    ]);
    expect(logs.join("\n")).not.toMatch(/rahim|example\.com|01712/i);
  });
});
