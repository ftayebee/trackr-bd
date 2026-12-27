import { describe, expect, test } from "vitest";
import { fromRestOrder, orderBody, refundBody, type OrderLike } from "../shared/order";
import { DEFAULT_SETTINGS } from "../shared/settings";
import cod from "./fixtures/order-cod.json";
import refund from "./fixtures/refund.json";

const opt = { settings: DEFAULT_SETTINGS, shopCountry: "BD" };

/** The same order as Shopify sends it when the app may not read customer data. */
const redacted = {
  ...cod,
  email: null,
  contact_email: null,
  phone: null,
  customer: null,
  billing_address: null,
  shipping_address: null,
  client_details: null,
  browser_ip: null,
  note_attributes: [],
  landing_site: null,
};

function order(): OrderLike {
  return fromRestOrder(cod)!;
}

describe("reading an order webhook", () => {
  test("totals, items and the browser", () => {
    const o = order();
    expect(o).toMatchObject({
      id: "5512",
      currency: "BDT",
      total: 2340,
      tax: 0,
      shipping: 60,
      discount: 100,
      coupons: ["EID100"],
      email: "rahim@example.com",
      ip: "103.4.145.2",
      storefront_origin: "https://trackr-bd-test.myshopify.com",
      source_name: "web",
      cancelled: false,
    });
    expect(o.items).toEqual([
      { product_id: "10", variant_id: "77", sku: "PNJ-M", title: "Panjabi", variant_title: "M", vendor: "Trackr Test", quantity: 2, price: 1190, discount: 100 },
    ]);
    expect(o.attributes.gift).toBe("no");
    expect(o.created_ms).toBe(Date.parse("2026-12-28T10:00:00+06:00"));
  });

  test("a cancelled order is marked", () => {
    expect(fromRestOrder({ ...cod, cancelled_at: "2026-12-28T11:00:00+06:00" })!.cancelled).toBe(true);
  });

  test("something that is not an order is null", () => {
    expect(fromRestOrder(null)).toBeNull();
    expect(fromRestOrder({})).toBeNull();
    expect(fromRestOrder("order")).toBeNull();
    expect(fromRestOrder([1])).toBeNull();
  });
});

describe("the purchase webhook body", () => {
  test("the event, its ID and where it happened", () => {
    const b = orderBody(order(), "purchase", { ...opt, newCustomer: true }) as any;
    expect(b).toMatchObject({
      event: "purchase",
      event_id: "purchase_5512",
      ip: "103.4.145.2",
      user_agent: cod.client_details.user_agent,
      page_location: "https://trackr-bd-test.myshopify.com/checkout",
    });
    expect(JSON.stringify(b)).not.toContain("order_status_url"); // only its origin is used
    expect(JSON.stringify(b)).not.toContain("key=xyz");
  });

  test("the order's money", () => {
    const b = orderBody(order(), "purchase", opt) as any;
    expect(b.ecommerce).toMatchObject({
      transaction_id: "5512",
      affiliation: "",
      value: 2340,
      tax: 0,
      shipping: 60,
      currency: "BDT",
      coupon: "EID100",
      discount_amount: 100,
    });
  });

  test("items carry the discounted unit price", () => {
    const b = orderBody(order(), "purchase", opt) as any;
    expect(b.ecommerce.items).toEqual([
      {
        item_name: "Panjabi",
        item_brand: "Trackr Test",
        item_id: "77",
        item_sku: "PNJ-M",
        price: 1140,
        discount: 50,
        item_variant: "M",
        quantity: 2,
        index: 1,
      },
    ]);
  });

  test("item_id follows the setting; a default variant title and an unwanted brand are left out", () => {
    const o = order();
    o.items[0].variant_title = "Default Title";
    const settings = { ...DEFAULT_SETTINGS, itemIdSource: "sku" as const, itemIdPrefix: "wc_", itemBrand: "none" as const };
    const item = (orderBody(o, "purchase", { ...opt, settings }) as any).ecommerce.items[0];
    expect(item.item_id).toBe("wc_PNJ-M");
    expect(item).not.toHaveProperty("item_variant");
    expect(item).not.toHaveProperty("item_brand");
  });

  test("user data in the plugin's keys, phones with the country code", () => {
    const b = orderBody(order(), "purchase", { ...opt, newCustomer: true }) as any;
    expect(b.user_data).toEqual({
      customer_id: "7001",
      billing_first_name: "Rahim",
      billing_last_name: "Uddin",
      billing_address: "House 12, Road 5 Dhanmondi",
      billing_postcode: "1207",
      billing_country: "BD",
      billing_state: "C",
      billing_city: "Dhaka",
      billing_email: "rahim@example.com",
      billing_phone: "8801712345678",
      shipping_first_name: "Rahim",
      shipping_last_name: "Uddin",
      shipping_company: "Uddin Traders",
      shipping_address: "House 12, Road 5 Dhanmondi",
      shipping_postcode: "1207",
      shipping_country: "BD",
      shipping_state: "C",
      shipping_city: "Dhaka",
      shipping_phone: "8801712345678",
      email: "rahim@example.com",
      first_name: "Rahim",
      last_name: "Uddin",
      new_customer: "true",
    });
  });

  test("new_customer is sent on purchase only, and only when known", () => {
    expect((orderBody(order(), "purchase", opt) as any).user_data).not.toHaveProperty("new_customer");
    expect((orderBody(order(), "purchase", { ...opt, newCustomer: false }) as any).user_data.new_customer).toBe("false");
    expect((orderBody(order(), "order_paid", { ...opt, newCustomer: true }) as any).user_data).not.toHaveProperty("new_customer");
  });

  test("the billing phone falls back to the order's, then the customer's", () => {
    const a = fromRestOrder({ ...cod, phone: "+8801812345678", billing_address: { ...cod.billing_address, phone: null } })!;
    expect((orderBody(a, "purchase", opt) as any).user_data.billing_phone).toBe("8801812345678");
    const c = fromRestOrder({
      ...cod,
      billing_address: { ...cod.billing_address, phone: "" },
      customer: { ...cod.customer, phone: "01912345678" },
    })!;
    expect((orderBody(c, "purchase", opt) as any).user_data.billing_phone).toBe("8801912345678");
  });

  test("an order without a billing address uses the shipping address", () => {
    const o = fromRestOrder({ ...cod, billing_address: null })!;
    const u = (orderBody(o, "purchase", opt) as any).user_data;
    expect(u).toMatchObject({ billing_first_name: "Rahim", billing_city: "Dhaka", billing_phone: "8801712345678" });
  });

  test("cookies from the cart attribute, _fbc rebuilt from the landing address, client ID from _ga", () => {
    const b = orderBody(order(), "purchase", opt) as any;
    expect(b.cookies).toEqual({
      _fbp: "fb.1.1700000000000.123",
      _ga: "GA1.1.111.222",
      _fbc: `fb.1.${Date.parse("2026-12-28T10:00:00+06:00")}.AbC_123`,
    });
    expect(b.client_id).toBe("111.222");
  });

  test("a _fbc cookie the shopper already had is kept", () => {
    const o = order();
    o.attributes.__trackr_cookies = JSON.stringify({ _fbc: "fb.1.1.real" });
    expect((orderBody(o, "purchase", opt) as any).cookies._fbc).toBe("fb.1.1.real");
  });

  test("the public attribute name is read when the private one is missing", () => {
    const o = order();
    delete o.attributes.__trackr_cookies;
    o.attributes._trackr_cookies = JSON.stringify({ _ttp: "abc" });
    expect((orderBody(o, "purchase", opt) as any).cookies._ttp).toBe("abc");
  });

  test("order_paid and order_completed keep the purchase event ID", () => {
    expect(orderBody(order(), "order_paid", opt)).toMatchObject({ event: "order_paid", event_id: "purchase_5512" });
    expect(orderBody(order(), "order_completed", opt)).toMatchObject({ event: "order_completed", event_id: "purchase_5512" });
  });

  test("an order with no customer data still gives a body, without those keys", () => {
    const o = fromRestOrder(redacted)!;
    const b = orderBody(o, "purchase", opt) as any;
    expect(b.event_id).toBe("purchase_5512");
    expect(b.ecommerce).toMatchObject({ transaction_id: "5512", value: 2340, currency: "BDT" });
    expect(b.ecommerce.items).toHaveLength(1);
    for (const key of ["user_data", "cookies", "client_id", "ip", "user_agent"]) expect(b).not.toHaveProperty(key);
  });

  test("an order with almost nothing in it does not throw", () => {
    const b = orderBody(fromRestOrder({ id: 1 })!, "purchase", { ...opt, newCustomer: true }) as any;
    expect(b.ecommerce).toEqual({ transaction_id: "1", affiliation: "", value: 0, tax: 0, shipping: 0, discount_amount: 0 });
    expect(b.user_data).toEqual({ new_customer: "true" });
  });
});

describe("the refund webhook body", () => {
  test("the refunded amount and items, with the order's shopper", () => {
    const f = refundBody(order(), refund, opt) as any;
    expect(f).toMatchObject({ event: "refund", event_id: "refund_5512-880", ip: "103.4.145.2" });
    expect(f.ecommerce).toEqual({
      transaction_id: "5512",
      value: 1140,
      currency: "BDT",
      items: [
        { item_name: "Panjabi", item_brand: "Trackr Test", item_id: "77", item_sku: "PNJ-M", price: 1140, discount: 50, item_variant: "M", quantity: 1, index: 1 },
      ],
    });
    expect(f.user_data.billing_email).toBe("rahim@example.com");
    expect(f.user_data).not.toHaveProperty("new_customer");
    expect(f.cookies._fbp).toBe("fb.1.1700000000000.123");
    expect(f).not.toHaveProperty("page_location");
  });

  test("without a successful transaction the value is the refunded lines", () => {
    const f = refundBody(order(), { ...refund, transactions: [] }, opt) as any;
    expect(f.ecommerce.value).toBe(1140);
  });

  test("a refund without an ID is nothing", () => {
    expect(refundBody(order(), {}, opt)).toBeNull();
    expect(refundBody(order(), null, opt)).toBeNull();
  });
});

describe("an order paid in another currency than the shop's", () => {
  const set = (shop: string, shopper: string) => ({
    shop_money: { amount: shop, currency_code: "BDT" },
    presentment_money: { amount: shopper, currency_code: "USD" },
  });
  const foreign = {
    ...cod,
    presentment_currency: "USD",
    total_price_set: set("2340.00", "19.50"),
    total_tax_set: set("0.00", "0.00"),
    total_discounts_set: set("100.00", "0.84"),
    total_shipping_price_set: set("60.00", "0.50"),
    line_items: [
      {
        ...cod.line_items[0],
        price_set: set("1190.00", "9.92"),
        discount_allocations: [{ amount: "100.00", amount_set: set("100.00", "0.84"), discount_application_index: 0 }],
      },
    ],
  };

  test("is reported in the shopper's currency, as the checkout pixel reports it", () => {
    const body = orderBody(fromRestOrder(foreign)!, "purchase", opt) as any;
    expect(body.ecommerce).toMatchObject({ currency: "USD", value: 19.5, tax: 0, shipping: 0.5, discount_amount: 0.84 });
    expect(body.ecommerce.items[0]).toMatchObject({ price: 9.5, discount: 0.42, quantity: 2 });
  });

  test("an order without those amounts keeps the plain ones", () => {
    const body = orderBody(fromRestOrder({ ...cod, total_shipping_price_set: undefined })!, "purchase", opt) as any;
    expect(body.ecommerce).toMatchObject({ currency: "BDT", value: 2340, shipping: 0 });
  });

  test("its refund is in the currency the money went back in", () => {
    const usd = {
      ...refund,
      transactions: [{ id: 1, kind: "refund", status: "success", amount: "9.50", currency: "USD" }],
    };
    const body = refundBody(fromRestOrder(foreign)!, usd, opt) as any;
    expect(body.ecommerce).toMatchObject({ currency: "USD", value: 9.5 });
  });
});
