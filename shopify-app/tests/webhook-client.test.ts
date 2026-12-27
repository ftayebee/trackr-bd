import { describe, expect, test } from "vitest";
import { fromRestOrder, orderBody, refundBody } from "../shared/order";
import { DEFAULT_SETTINGS } from "../shared/settings";
import cod from "./fixtures/order-cod.json";
import refund from "./fixtures/refund.json";
import { runWebhookClient } from "./helpers/webhook-client";

const opt = { settings: DEFAULT_SETTINGS, shopCountry: "BD", newCustomer: true };
const order = fromRestOrder(cod)!;

describe("the Trackr Webhook Client reads what the app sends", () => {
  test("a purchase becomes one purchase event with the shopper's details", () => {
    const body = orderBody(order, "purchase", opt);
    const r = runWebhookClient(JSON.parse(JSON.stringify(body)));
    expect(r.claimed).toBe(true);
    expect(r.status).toBe(200);
    expect(r.events).toHaveLength(1);
    const e = r.events[0];
    expect(e).toMatchObject({
      event_name: "purchase",
      event_id: "purchase_5512",
      transaction_id: "5512",
      value: 2340,
      currency: "BDT",
      shipping: 60,
      coupon: "EID100",
      client_id: "111.222",
      ip_override: "103.4.145.2",
      page_location: "https://trackr-bd-test.myshopify.com/checkout",
    });
    expect(e.items[0]).toMatchObject({ item_id: "77", price: 1140, quantity: 2 });
    expect(e.user_data.email_address).toBe("rahim@example.com");
    expect(e.user_data.phone_number).toBe("8801712345678");
    expect(e.user_data.address).toEqual({
      first_name: "Rahim",
      last_name: "Uddin",
      city: "Dhaka",
      postal_code: "1207",
      country: "BD",
    });
    expect(e["x-fb-ck-fbp"]).toBe("fb.1.1700000000000.123");
    expect(e["x-fb-ck-fbc"]).toMatch(/^fb\.1\.\d+\.AbC_123$/);
    expect(e.user_agent).toContain("Mozilla/5.0");
  });

  test("order_paid and order_completed are read as purchases", () => {
    for (const event of ["order_paid", "order_completed"] as const) {
      const e = runWebhookClient(JSON.parse(JSON.stringify(orderBody(order, event, opt)))).events[0];
      expect(e.event_name).toBe("purchase");
      expect(e.event_id).toBe("purchase_5512");
    }
  });

  test("a refund stays a refund", () => {
    const r = runWebhookClient(JSON.parse(JSON.stringify(refundBody(order, refund, opt))));
    expect(r.status).toBe(200);
    expect(r.events[0]).toMatchObject({ event_name: "refund", event_id: "refund_5512-880", transaction_id: "5512", value: 1140 });
  });
});
