import { describe, expect, test } from "vitest";
import { GOOGLE_LOADER } from "../shared/loader";
import {
  DEFAULT_SETTINGS,
  parseSettings,
  publicConfig,
  sanitizeDataLayer,
  sanitizeGeneral,
  sanitizeWebhooks,
  webhookEndpoint,
} from "../shared/settings";

describe("stored settings", () => {
  test("defaults match the plugin's", () => {
    expect(DEFAULT_SETTINGS).toMatchObject({
      placement: "code",
      ecommerce: true,
      userData: true,
      decorate: false,
      leads: true,
      webhooks: true,
      webhookPurchase: true,
      purchaseTiming: "checkout",
      webhookPaid: false,
      webhookFulfilled: false,
      webhookRefund: true,
      itemIdSource: "variant_id",
      itemBrand: "vendor",
    });
  });

  test("junk gives the defaults", () => {
    expect(parseSettings("not json")).toEqual(DEFAULT_SETTINGS);
    expect(parseSettings(null)).toEqual(DEFAULT_SETTINGS);
    expect(parseSettings("[1,2]")).toEqual(DEFAULT_SETTINGS);
  });

  test("a value of the wrong type falls back for that key only", () => {
    expect(parseSettings('{"decorate":"yes","gtmId":"GTM-A1","placement":"nope"}')).toMatchObject({
      decorate: false,
      gtmId: "GTM-A1",
      placement: "code",
    });
  });

  test("stored values are read back", () => {
    const s = { ...DEFAULT_SETTINGS, decorate: true, leadForms: ["contact" as const], eventNames: { purchase: "Purchase" } };
    expect(parseSettings(JSON.stringify(s))).toEqual(s);
  });
});

describe("General tab", () => {
  test("a GTM ID is required unless GTM is off", () => {
    expect(sanitizeGeneral({ placement: "code", gtmId: "" }, DEFAULT_SETTINGS).errors).toEqual([
      "Web Google Tag Manager ID: This field is required.",
    ]);
    expect(sanitizeGeneral({ placement: "disable", gtmId: "" }, DEFAULT_SETTINGS).errors).toEqual([]);
  });

  test("an invalid ID keeps the stored one", () => {
    const current = { ...DEFAULT_SETTINGS, gtmId: "GTM-OLD1" };
    const r = sanitizeGeneral({ placement: "code", gtmId: "G-1" }, current);
    expect(r.errors).toHaveLength(1);
    expect(r.settings.gtmId).toBe("GTM-OLD1");
  });

  test("values are normalised", () => {
    const r = sanitizeGeneral(
      { placement: "consent", gtmId: " gtm-abc123 ", serverUrl: "https://data.shop.com/", servingPath: "https://data.shop.com/abc/" },
      DEFAULT_SETTINGS,
    );
    expect(r.errors).toEqual([]);
    expect(r.settings).toMatchObject({
      placement: "consent",
      gtmId: "GTM-ABC123",
      serverUrl: "https://data.shop.com",
      servingPath: "/abc",
    });
  });

  test("an invalid serving path is reported and the stored one kept", () => {
    const current = { ...DEFAULT_SETTINGS, gtmId: "GTM-A1", servingPath: "/old" };
    const r = sanitizeGeneral({ placement: "code", gtmId: "GTM-A1", servingPath: "/a b" }, current);
    expect(r.errors).toEqual(["Tag serving path: use only the path shown in GTM, such as /abc123."]);
    expect(r.settings.servingPath).toBe("/old");
  });

  test("other tabs' settings are untouched", () => {
    const current = { ...DEFAULT_SETTINGS, decorate: true, webhookPaid: true };
    const r = sanitizeGeneral({ placement: "code", gtmId: "GTM-A1" }, current);
    expect(r.settings).toMatchObject({ decorate: true, webhookPaid: true });
  });
});

describe("Data Layer tab", () => {
  test("unticked boxes are off, ticked boxes on", () => {
    const s = sanitizeDataLayer({ decorate: "on" }, DEFAULT_SETTINGS);
    expect(s).toMatchObject({ ecommerce: false, userData: false, leads: false, decorate: true });
  });

  test("lists, names and item ID settings are cleaned", () => {
    const s = sanitizeDataLayer(
      {
        ecommerce: "on",
        leadForms: ["contact", "bogus"],
        phoneCountry: "us",
        eventNames: { purchase: "Purchase", bogus: "x" },
        itemIdSource: "sku",
        itemIdPrefix: " wc_<b>! ",
        itemBrand: "none",
      },
      DEFAULT_SETTINGS,
    );
    expect(s).toMatchObject({
      leadForms: ["contact"],
      phoneCountry: "US",
      eventNames: { purchase: "Purchase" },
      itemIdSource: "sku",
      itemIdPrefix: "wc_b",
      itemBrand: "none",
    });
  });

  test("unknown choices fall back to the defaults", () => {
    const s = sanitizeDataLayer({ itemIdSource: "x", itemBrand: "x", phoneCountry: "ZZ" }, DEFAULT_SETTINGS);
    expect(s).toMatchObject({ itemIdSource: "variant_id", itemBrand: "vendor", phoneCountry: "" });
  });
});

describe("Webhooks tab", () => {
  test("toggles, timing and URL", () => {
    const { settings: s, errors } = sanitizeWebhooks(
      { webhooks: "on", webhookUrl: "https://hook.shop.com/", purchaseTiming: "confirmed", webhookPaid: "on" },
      DEFAULT_SETTINGS,
    );
    expect(errors).toEqual([]);
    expect(s).toMatchObject({
      webhooks: true,
      webhookUrl: "https://hook.shop.com",
      webhookPurchase: false,
      purchaseTiming: "confirmed",
      webhookPaid: true,
      webhookFulfilled: false,
      webhookRefund: false,
    });
  });

  test("an unknown timing is 'checkout'", () => {
    expect(sanitizeWebhooks({ purchaseTiming: "later" }, DEFAULT_SETTINGS).settings.purchaseTiming).toBe("checkout");
  });
});

describe("where webhooks go", () => {
  test("the server URL, unless a webhook URL is set", () => {
    expect(webhookEndpoint({ ...DEFAULT_SETTINGS, serverUrl: "https://data.shop.com" })).toBe(
      "https://data.shop.com/trackr/wp",
    );
    expect(
      webhookEndpoint({ ...DEFAULT_SETTINGS, serverUrl: "https://data.shop.com", webhookUrl: "https://hook.shop.com" }),
    ).toBe("https://hook.shop.com/trackr/wp");
  });

  test("nowhere when neither is set", () => {
    expect(webhookEndpoint(DEFAULT_SETTINGS)).toBeNull();
  });
});

describe("what the storefront is told", () => {
  test("the phone country falls back to the shop's, then Bangladesh", () => {
    expect(publicConfig(DEFAULT_SETTINGS, "US").phoneCountry).toBe("US");
    expect(publicConfig(DEFAULT_SETTINGS, "").phoneCountry).toBe("BD");
    expect(publicConfig({ ...DEFAULT_SETTINGS, phoneCountry: "IN" }, "US").phoneCountry).toBe("IN");
  });

  test("cookies are collected only when a webhook can be sent", () => {
    expect(publicConfig(DEFAULT_SETTINGS, "BD")).toMatchObject({ cookies: false, loader: GOOGLE_LOADER, v: 1 });
    expect(publicConfig({ ...DEFAULT_SETTINGS, serverUrl: "https://data.shop.com" }, "BD").cookies).toBe(true);
    expect(
      publicConfig({ ...DEFAULT_SETTINGS, serverUrl: "https://data.shop.com", webhooks: false }, "BD").cookies,
    ).toBe(false);
  });

  test("webhook settings stay on the server", () => {
    const json = JSON.stringify(publicConfig({ ...DEFAULT_SETTINGS, webhookUrl: "https://x.y" }, ""));
    expect(json).not.toContain("webhookUrl");
    expect(json).not.toContain("x.y");
  });
});

describe("a server URL typed carelessly", () => {
  const current = { ...DEFAULT_SETTINGS, gtmId: "GTM-A1", serverUrl: "https://data.shop.com", webhookUrl: "https://hook.shop.com" };
  const general = (serverUrl: string) => sanitizeGeneral({ placement: "code", gtmId: "GTM-A1", serverUrl }, current);
  const webhooks = (webhookUrl: string) => sanitizeWebhooks({ webhooks: "on", webhookUrl }, current);

  test("without https:// in front gets it", () => {
    expect(general("data2.shop.com/")).toMatchObject({ settings: { serverUrl: "https://data2.shop.com" }, errors: [] });
    expect(webhooks(" hook2.shop.com ")).toMatchObject({ settings: { webhookUrl: "https://hook2.shop.com" }, errors: [] });
  });

  test("that can not be used is refused with a message, and the stored one is kept", () => {
    for (const typed of ["http://data.shop.com", "https://localhost", "not a url", "https://data.shop.com/?x=1"]) {
      expect(general(typed), typed).toMatchObject({
        settings: { serverUrl: "https://data.shop.com" },
        errors: ["Server URL: enter an https:// address, such as https://data.yourshop.com."],
      });
      expect(webhooks(typed), typed).toMatchObject({
        settings: { webhookUrl: "https://hook.shop.com" },
        errors: ["Server GTM container URL: enter an https:// address, such as https://data.yourshop.com."],
      });
    }
  });

  test("left empty is empty, without a message", () => {
    expect(general("  ")).toMatchObject({ settings: { serverUrl: "" }, errors: [] });
    expect(webhooks("")).toMatchObject({ settings: { webhookUrl: "" }, errors: [] });
  });
});
