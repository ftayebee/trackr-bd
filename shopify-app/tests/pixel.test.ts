import { JSDOM } from "jsdom";
import { describe, expect, test } from "vitest";
import { pixelCode, pixelHash } from "../app/services/pixel-code.server";
import { fromRestOrder, orderBody } from "../shared/order";
import { DEFAULT_SETTINGS, publicConfig, type PublicConfig } from "../shared/settings";
import { pixelHandlers, type PixelApi } from "../storefront/pixel-core";
import checkout from "./fixtures/checkout.json";
import cod from "./fixtures/order-cod.json";

const settings = { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" };
const config: PublicConfig = publicConfig(settings, "BD");

function sandbox(cookies: Record<string, string> = { _fbp: "fb.1.1700000000000.123", _ga: "GA1.1.111.222" }) {
  const win = new JSDOM("<!doctype html><html><head><script></script></head><body></body></html>", {
    url: "https://trackr-bd-test.myshopify.com/wpm@abc/custom/web-pixel-1@1/sandbox/modern/checkouts/cn/c0ffee",
  }).window as unknown as Window;
  const handlers: Record<string, (event: any) => void | Promise<void>> = {};
  const api: PixelApi = {
    analytics: { subscribe: (name, cb) => void (handlers[name] = cb) },
    browser: {
      cookie: {
        get: async (name) => {
          if (name === "boom") throw new Error("no");
          return cookies[name] ?? "";
        },
      },
    },
    init: {},
  };
  /** Subscribes the pixel's handlers the way the pasted code does. */
  const register = (cfg: PublicConfig) => {
    const on = pixelHandlers(api, cfg, win);
    if (on.checkout_started) api.analytics.subscribe("checkout_started", on.checkout_started);
    if (on.checkout_completed) api.analytics.subscribe("checkout_completed", on.checkout_completed);
  };
  const emit = async (name: string, c: unknown = checkout) => {
    if (!handlers[name]) return;
    await handlers[name]({
      name,
      data: { checkout: c },
      context: { document: { location: { href: "https://trackr-bd-test.myshopify.com/checkouts/cn/c0ffee" } } },
    });
  };
  const events = (name?: string) => (win.dataLayer as any[]).filter((e) => e && e.event && e.event !== "gtm.js" && (!name || e.event === name));
  const scripts = () => Array.from(win.document.scripts).filter((s) => s.src !== "");
  return { win, api, register, emit, events, scripts, handlers };
}

describe("the checkout pixel", () => {
  test("loads GTM from the server URL in its own frame", () => {
    const s = sandbox();
    s.register(config);
    expect(s.scripts().map((x) => x.src)).toEqual(["https://data.shop.com/gtm.js?id=GTM-ABC123"]);
  });

  test("with GTM switched off no script is added, and events are still pushed", async () => {
    const s = sandbox();
    s.register({ ...config, placement: "disable" });
    await s.emit("checkout_started");
    expect(s.scripts()).toHaveLength(0);
    expect(s.events("begin_checkout")).toHaveLength(1);
  });

  test("with e-commerce events off it listens to nothing", () => {
    const s = sandbox();
    s.register({ ...config, ecommerce: false });
    expect(Object.keys(s.handlers)).toEqual([]);
  });

  test("a started checkout is a begin_checkout", async () => {
    const s = sandbox();
    s.register(config);
    await s.emit("checkout_started", { ...checkout, order: null });
    const begun = s.events("begin_checkout");
    expect(begun).toHaveLength(1);
    expect(begun[0].ecomm_pagetype).toBe("basket");
    expect(begun[0].event_id).toMatch(/^begin_checkout_[0-9a-f]{16}$/);
    expect(begun[0].ecommerce).toEqual({
      currency: "BDT",
      value: 2340,
      coupon: "EID100",
      items: [
        { item_name: "Panjabi", item_brand: "Trackr Test", item_id: "77", item_sku: "PNJ-M", item_category: "Clothing", price: 1140, discount: 50, item_variant: "M", quantity: 2, index: 1 },
      ],
    });
    // Not the real address: it holds the checkout's token, which opens the order to whoever has it.
    expect(begun[0].page_location).toBe("https://trackr-bd-test.myshopify.com/checkout");
    expect(begun[0].cookies).toEqual({ _fbp: "fb.1.1700000000000.123", _ga: "GA1.1.111.222" });
    const dataLayer = s.win.dataLayer as any[];
    expect(dataLayer[dataLayer.indexOf(begun[0]) - 1]).toEqual({ ecommerce: null });
  });

  test("a completed checkout is a purchase with the order's ID", async () => {
    const s = sandbox();
    s.register(config);
    await s.emit("checkout_completed");
    const bought = s.events("purchase");
    expect(bought).toHaveLength(1);
    expect(bought[0]).toMatchObject({ event_id: "purchase_5512", ecomm_pagetype: "purchase" });
    expect(bought[0].ecommerce).toMatchObject({
      transaction_id: "5512",
      affiliation: "",
      value: 2340,
      tax: 0,
      shipping: 60,
      currency: "BDT",
      coupon: "EID100",
      discount_amount: 100,
    });
    expect(bought[0].user_data).toMatchObject({
      customer_id: "7001",
      billing_email: "rahim@example.com",
      billing_phone: "8801712345678",
      billing_city: "Dhaka",
      billing_country: "BD",
      shipping_postcode: "1207",
      new_customer: "true",
    });
    expect(bought[0].cookies._fbp).toBe("fb.1.1700000000000.123");
  });

  test("the browser's purchase and the webhook's purchase agree", async () => {
    const s = sandbox();
    s.register(config);
    await s.emit("checkout_completed");
    const browser = s.events("purchase")[0];
    const server = orderBody(fromRestOrder(cod)!, "purchase", { settings, shopCountry: "BD", newCustomer: true }) as any;
    expect(browser.event_id).toBe(server.event_id);
    for (const key of ["transaction_id", "value", "tax", "shipping", "currency", "coupon", "discount_amount"]) {
      expect(browser.ecommerce[key]).toEqual(server.ecommerce[key]);
    }
    for (const key of ["item_id", "item_name", "item_sku", "price", "discount", "quantity", "index"]) {
      expect(browser.ecommerce.items[0][key]).toEqual(server.ecommerce.items[0][key]);
    }
    expect(browser.user_data.billing_phone).toBe(server.user_data.billing_phone);
  });

  test("when purchases are sent on confirmation, the browser pushes no purchase", async () => {
    const s = sandbox();
    s.register({ ...config, purchaseTiming: "confirmed" });
    await s.emit("checkout_started");
    await s.emit("checkout_completed");
    expect(s.events().map((e) => e.event)).toEqual(["begin_checkout"]);
  });

  test("a purchase without an order ID gets a random event ID and no transaction ID", async () => {
    const s = sandbox();
    s.register(config);
    await s.emit("checkout_completed", { ...checkout, order: null });
    const bought = s.events("purchase")[0];
    expect(bought.event_id).toMatch(/^purchase_[0-9a-f]{16}$/);
    expect(bought.ecommerce).not.toHaveProperty("transaction_id");
    expect(bought.user_data).not.toHaveProperty("new_customer");
  });

  test("with user data off the purchase carries none", async () => {
    const s = sandbox();
    s.register({ ...config, userData: false });
    await s.emit("checkout_completed");
    expect(s.events("purchase")[0]).not.toHaveProperty("user_data");
  });

  test("names follow Decorate and the typed names", async () => {
    const s = sandbox();
    s.register({ ...config, decorate: true, eventNames: { purchase: "Purchase" } });
    await s.emit("checkout_started");
    await s.emit("checkout_completed");
    expect(s.events().map((e) => e.event)).toEqual(["begin_checkout_trackr", "Purchase"]);
  });

  test("a checkout with almost nothing in it, and failing cookie reads, don't throw", async () => {
    const s = sandbox();
    s.api.browser.cookie.get = async () => {
      throw new Error("blocked");
    };
    s.register(config);
    await expect(s.emit("checkout_completed", {})).resolves.toBeUndefined();
    await expect(s.emit("checkout_started", null)).resolves.toBeUndefined();
    const bought = s.events("purchase")[0];
    expect(bought.ecommerce).toEqual({ affiliation: "", value: 0, tax: 0, shipping: 0, discount_amount: 0 });
    expect(bought).not.toHaveProperty("cookies");
  });
});

describe("the code the merchant pastes", () => {
  test("is one self-contained script with the shop's settings in it", async () => {
    const code = pixelCode(config);
    expect(code.startsWith("(function(){var __TRACKR_CONFIG__=")).toBe(true);
    expect(code).toContain('"gtmId":"GTM-ABC123"');
    expect(code).not.toContain("import ");

    const s = sandbox();
    new Function("analytics", "browser", "init", "window", "document", code)(
      s.api.analytics,
      s.api.browser,
      s.api.init,
      s.win,
      s.win.document,
    );
    await s.emit("checkout_started");
    expect(s.events("begin_checkout")).toHaveLength(1);
    expect(s.scripts()).toHaveLength(1);
  });

  // Seen on a real shop: Shopify puts the pasted code into the sandbox page as an inline script, so the page
  // already holds a script with "gtm.start" and the GTM ID in it: the pixel's own.
  test("loads GTM although its own code is an inline script of the sandbox page", () => {
    const code = pixelCode(config);
    const s = sandbox();
    const own = s.win.document.createElement("script");
    own.text = code;
    s.win.document.head.appendChild(own);

    new Function("analytics", "browser", "init", "window", "document", code)(
      s.api.analytics,
      s.api.browser,
      s.api.init,
      s.win,
      s.win.document,
    );
    expect(s.scripts().map((x) => x.src)).toEqual(["https://data.shop.com/gtm.js?id=GTM-ABC123"]);
  });

  // Seen on a real shop: Shopify's pixel editor warns "not subscribed to any events" unless the code calls
  // analytics.subscribe itself: on the sandbox's own global, with the event's name written out and the handler
  // written in place as a function. t.analytics.subscribe(...) and analytics.subscribe("x", o.handler) both warn.
  test("subscribes in the form Shopify's pixel editor recognises", () => {
    const code = pixelCode(config);
    const inline = (name: string) => new RegExp('(?<![.\\w$])analytics\\.subscribe\\("' + name + '",(?:function\\b|\\(?[\\w$]*\\)?=>)');
    expect(code).toMatch(inline("checkout_started"));
    expect(code).toMatch(inline("checkout_completed"));
  });

  test("a setting that could end the script early is escaped", () => {
    const code = pixelCode({ ...config, eventNames: { purchase: "</script><script>alert(1)" } as any });
    expect(code).not.toContain("</script>");
  });

  test("its hash is 16 hex characters and changes with the settings", () => {
    const a = pixelHash(pixelCode(config));
    expect(a).toMatch(/^[0-9a-f]{16}$/);
    expect(pixelHash(pixelCode(config))).toBe(a);
    expect(pixelHash(pixelCode({ ...config, gtmId: "GTM-OTHER1" }))).not.toBe(a);
  });
});
