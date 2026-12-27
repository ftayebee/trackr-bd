import { describe, expect, test } from "vitest";
import { fetchOrder, fetchShopCountry, isNewCustomer, type AdminLike } from "../app/services/admin-queries.server";
import { fromRestOrder } from "../shared/order";
import cod from "./fixtures/order-cod.json";

function admin(data: unknown, seen: Array<{ query: string; variables?: Record<string, unknown> }> = []): AdminLike {
  return {
    graphql: async (query, options) => {
      seen.push({ query, variables: options?.variables });
      return { json: async () => ({ data }) };
    },
  };
}

const failing: AdminLike = {
  graphql: async () => {
    throw new Error("throttled");
  },
};

const order = fromRestOrder(cod)!;

describe("is this the customer's first order", () => {
  test("a guest order is a new customer, without asking Shopify", async () => {
    const seen: any[] = [];
    expect(await isNewCustomer(admin({}, seen), { ...order, customer: undefined })).toBe(true);
    expect(seen).toHaveLength(0);
  });

  test("one order so far is new, more is returning", async () => {
    const seen: any[] = [];
    expect(await isNewCustomer(admin({ customer: { numberOfOrders: "1" } }, seen), order)).toBe(true);
    expect(seen[0].variables).toEqual({ id: "gid://shopify/Customer/7001" });
    expect(await isNewCustomer(admin({ customer: { numberOfOrders: "4" } }), order)).toBe(false);
    expect(await isNewCustomer(admin({ customer: { numberOfOrders: 0 } }), order)).toBe(true);
  });

  test("when Shopify can't say, neither do we", async () => {
    expect(await isNewCustomer(failing, order)).toBeUndefined();
    expect(await isNewCustomer(admin({ customer: null }), order)).toBeUndefined();
  });
});

describe("reading an order for a refund", () => {
  const data = {
    order: {
      id: "gid://shopify/Order/5512",
      currencyCode: "BDT",
      email: "rahim@example.com",
      phone: null,
      createdAt: "2026-12-28T04:00:00Z",
      processedAt: "2026-12-28T04:00:00Z",
      cancelledAt: null,
      sourceName: "web",
      clientIp: "103.4.145.2",
      statusPageUrl: "https://trackr-bd-test.myshopify.com/70000000000/orders/abcdef0123/authenticate?key=xyz",
      customAttributes: [{ key: "__trackr_cookies", value: '{"_fbp":"fb.1.1700000000000.123"}' }],
      customer: {
        id: "gid://shopify/Customer/7001",
        firstName: "Rahim",
        lastName: "Uddin",
        defaultEmailAddress: { emailAddress: "rahim@example.com" },
        defaultPhoneNumber: null,
      },
      billingAddress: {
        firstName: "Rahim",
        lastName: "Uddin",
        company: null,
        address1: "House 12, Road 5",
        address2: "Dhanmondi",
        city: "Dhaka",
        provinceCode: "C",
        zip: "1207",
        countryCodeV2: "BD",
        phone: "01712-345678",
      },
      shippingAddress: null,
    },
  };

  test("the shopper's details are mapped", async () => {
    const seen: any[] = [];
    const o = await fetchOrder(admin(data, seen), "5512");
    expect(seen[0].variables).toEqual({ id: "gid://shopify/Order/5512" });
    expect(o).toMatchObject({
      id: "5512",
      currency: "BDT",
      email: "rahim@example.com",
      ip: "103.4.145.2",
      storefront_origin: "https://trackr-bd-test.myshopify.com",
      source_name: "web",
      cancelled: false,
      customer: { id: "7001", email: "rahim@example.com", first_name: "Rahim", last_name: "Uddin" },
      billing: { first_name: "Rahim", city: "Dhaka", country_code: "BD", zip: "1207", phone: "01712-345678" },
      attributes: { __trackr_cookies: '{"_fbp":"fb.1.1700000000000.123"}' },
    });
    expect(o!.shipping_address).toBeUndefined();
  });

  test("an order paid in another currency is read in the shopper's currency", async () => {
    const seen: any[] = [];
    const o = await fetchOrder(admin({ order: { ...data.order, presentmentCurrencyCode: "USD" } }, seen), "5512");
    expect(seen[0].query).toContain("presentmentCurrencyCode");
    expect(o!.currency).toBe("USD");
    expect((await fetchOrder(admin(data), "5512"))!.currency).toBe("BDT");
  });

  test("an order Shopify doesn't return, or a failed query, is null", async () => {
    expect(await fetchOrder(admin({ order: null }), "5512")).toBeNull();
    expect(await fetchOrder(failing, "5512")).toBeNull();
    expect(await fetchOrder(admin({}), "")).toBeNull();
  });
});

describe("the shop's country", () => {
  test("from its billing address", async () => {
    expect(await fetchShopCountry(admin({ shop: { billingAddress: { countryCodeV2: "BD" } } }))).toBe("BD");
  });

  test("'' when it can't be read", async () => {
    expect(await fetchShopCountry(failing)).toBe("");
    expect(await fetchShopCountry(admin({ shop: null }))).toBe("");
  });
});
