import { beforeEach, describe, expect, test } from "vitest";
import { getShop } from "../app/models/settings.server";
import { dataLayerAction, generalAction, pixelFor, webhooksAction } from "../app/services/admin-actions.server";
import { fakeAdmin } from "./helpers/admin";
import { prisma, resetDb } from "./helpers/db";

const SHOP = "trackr-bd-test.myshopify.com";
const KEY = "trk_live_abcdefghijklmnop1234";

/** Trackr BD's API and the server container, as the settings pages call them. */
function web(opt: { api?: number; loader?: { status: number; body: string } } = {}) {
  const urls: string[] = [];
  const fetchImpl = (async (input: any, init: any = {}) => {
    const url = String(input);
    urls.push(url);
    if (url.includes("/api/v1/plugin/container")) {
      if (init.headers?.Authorization !== `Bearer ${KEY}` || opt.api === 401) return new Response("{}", { status: 401 });
      return Response.json(
        { public_id: "ztiy0qna", name: "My shop", status: "active", region: "Asia", server_url: "https://data.shop.com" },
        { status: opt.api ?? 200 },
      );
    }
    const loader = opt.loader ?? { status: 200, body: "/* GTM-ABC123 */" };
    return new Response(loader.body, { status: loader.status });
  }) as typeof fetch;
  return { urls, fetchImpl };
}

beforeEach(resetDb);

describe("General: connect", () => {
  test("a good key fills in the server URL and tells the storefront", async () => {
    const admin = fakeAdmin();
    const { fetchImpl } = web();
    const result = await generalAction(admin, SHOP, { intent: "connect", apiKey: ` ${KEY} ` }, fetchImpl);
    expect(result).toEqual({
      ok: true,
      message: "Connected to My shop (active, Asia). Server URL set to https://data.shop.com.",
      errors: [],
      warning: "",
    });
    const record = await getShop(SHOP);
    expect(record.settings.serverUrl).toBe("https://data.shop.com");
    expect(record.container?.name).toBe("My shop");
    expect(record.keyLast4).toBe("1234");
    expect(admin.config().loader.base).toBe("https://data.shop.com/gtm.js?id=");
  });

  test("the key itself is stored nowhere", async () => {
    await generalAction(fakeAdmin(), SHOP, { intent: "connect", apiKey: KEY }, web().fetchImpl);
    const rows = await prisma.shopSettings.findMany();
    expect(JSON.stringify(rows)).not.toContain(KEY);
    expect(JSON.stringify(rows)).not.toContain(KEY.slice(0, 12));
  });

  test("a refused key changes nothing", async () => {
    const admin = fakeAdmin();
    const result = await generalAction(admin, SHOP, { intent: "connect", apiKey: KEY }, web({ api: 401 }).fetchImpl);
    expect(result.ok).toBe(false);
    expect(result.errors).toEqual(["That API key wasn't accepted. Copy it again from your container page in Trackr BD."]);
    expect(await prisma.shopSettings.count()).toBe(0);
    expect(admin.calls).toHaveLength(0);
  });

  test("no key asks for one", async () => {
    const result = await generalAction(fakeAdmin(), SHOP, { intent: "connect" }, web().fetchImpl);
    expect(result.errors).toEqual(["Paste your container API key first."]);
  });
});

describe("General: save", () => {
  const form = { placement: "consent", gtmId: " gtm-abc123 ", serverUrl: "https://data.shop.com/", servingPath: "" };

  test("saves, checks that GTM loads, and reports nothing when it does", async () => {
    const admin = fakeAdmin();
    const { fetchImpl, urls } = web();
    const result = await generalAction(admin, SHOP, form, fetchImpl);
    expect(result).toEqual({ ok: true, message: "Settings saved.", errors: [], warning: "" });
    expect(urls).toEqual(["https://data.shop.com/gtm.js?id=GTM-ABC123"]);
    expect((await getShop(SHOP)).settings).toMatchObject({ placement: "consent", gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" });
    expect(admin.config()).toMatchObject({ placement: "consent", gtmId: "GTM-ABC123" });
  });

  test("warns when the server container does not serve the loader", async () => {
    const result = await generalAction(fakeAdmin(), SHOP, form, web({ loader: { status: 404, body: "" } }).fetchImpl);
    expect(result.ok).toBe(true);
    expect(result.warning).toContain("GTM does not load: https://data.shop.com/gtm.js?id=GTM-ABC123 answered with HTTP 404.");
  });

  test("a missing GTM ID is refused; the rest is saved and the loader is not checked", async () => {
    const { fetchImpl, urls } = web();
    const result = await generalAction(fakeAdmin(), SHOP, { ...form, gtmId: "" }, fetchImpl);
    expect(result.ok).toBe(false);
    expect(result.errors).toEqual(["Web Google Tag Manager ID: This field is required."]);
    expect(result.message).toBeUndefined();
    expect(urls).toEqual([]);
    expect((await getShop(SHOP)).settings.serverUrl).toBe("https://data.shop.com");
  });

  test("when the storefront can't be updated, the settings are kept and the merchant is told", async () => {
    const admin = fakeAdmin({ userErrors: [{ message: "Access denied" }] });
    const result = await generalAction(admin, SHOP, form, web().fetchImpl);
    expect(result.ok).toBe(true);
    expect(result.warning).toBe("Settings saved, but your storefront could not be updated: Access denied. Save again to retry.");
    expect((await getShop(SHOP)).settings.gtmId).toBe("GTM-ABC123");
  });
});

describe("Data Layer", () => {
  test("saves the toggles, event names and item settings", async () => {
    const admin = fakeAdmin();
    const result = await dataLayerAction(admin, SHOP, {
      ecommerce: "on",
      leads: "on",
      leadForms: ["newsletter"],
      eventNames: { purchase: "Purchase", view_item: "view_item" },
      itemIdSource: "sku",
      itemIdPrefix: "wc_",
      itemBrand: "none",
      phoneCountry: "IN",
    });
    expect(result).toEqual({ ok: true, message: "Settings saved.", errors: [], warning: "" });
    expect((await getShop(SHOP)).settings).toMatchObject({
      ecommerce: true,
      userData: false,
      decorate: false,
      leads: true,
      leadForms: ["newsletter"],
      eventNames: { purchase: "Purchase" },
      itemIdSource: "sku",
      itemIdPrefix: "wc_",
      itemBrand: "none",
      phoneCountry: "IN",
    });
    expect(admin.config()).toMatchObject({ userData: false, eventNames: { purchase: "Purchase" } });
  });

  test("the pixel code is not stale until it was copied and the settings changed after", async () => {
    const admin = fakeAdmin();
    await dataLayerAction(admin, SHOP, { ecommerce: "on" });
    const before = pixelFor(await getShop(SHOP));
    expect(before.code.startsWith("(function(){var __TRACKR_CONFIG__=")).toBe(true);
    expect(before.stale).toBe(false);

    const copied = await dataLayerAction(admin, SHOP, { intent: "pixel-copied" });
    expect(copied).toEqual({ ok: true, errors: [], warning: "" });
    const record = await getShop(SHOP);
    expect(record.pixelHash).toBe(before.hash);
    expect(record.settings.ecommerce).toBe(true);
    expect(pixelFor(record).stale).toBe(false);

    await dataLayerAction(admin, SHOP, { ecommerce: "on", decorate: "on" });
    expect(pixelFor(await getShop(SHOP)).stale).toBe(true);
  });
});

describe("Webhooks", () => {
  test("saves the seven fields", async () => {
    const admin = fakeAdmin();
    const result = await webhooksAction(admin, SHOP, {
      webhooks: "on",
      webhookUrl: "https://hooks.shop.com/",
      webhookPurchase: "on",
      purchaseTiming: "confirmed",
      webhookFulfilled: "on",
    });
    expect(result).toEqual({ ok: true, message: "Settings saved.", errors: [], warning: "" });
    expect((await getShop(SHOP)).settings).toMatchObject({
      webhooks: true,
      webhookUrl: "https://hooks.shop.com",
      webhookPurchase: true,
      purchaseTiming: "confirmed",
      webhookPaid: false,
      webhookFulfilled: true,
      webhookRefund: false,
    });
    expect(admin.config()).toMatchObject({ purchaseTiming: "confirmed", cookies: true });
  });
});

describe("a pasted checkout pixel that has gone out of date", () => {
  const STALE = "These settings are part of your checkout pixel. Copy the code again from the Data Layer tab and replace it in your custom pixel.";

  test("is pointed out when another tab changes a setting it contains", async () => {
    const admin = fakeAdmin();
    await dataLayerAction(admin, SHOP, { ecommerce: "on" });
    await dataLayerAction(admin, SHOP, { intent: "pixel-copied" });

    const unrelated = await webhooksAction(admin, SHOP, { webhooks: "on", webhookPurchase: "on", purchaseTiming: "checkout", webhookPaid: "on" });
    expect(unrelated.warning).toBe("");

    const timing = await webhooksAction(admin, SHOP, { webhooks: "on", webhookPurchase: "on", purchaseTiming: "confirmed" });
    expect(timing.warning).toBe(STALE);

    const general = await generalAction(admin, SHOP, { placement: "code", gtmId: "GTM-ABC123", serverUrl: "" }, web().fetchImpl);
    expect(general.warning).toBe(STALE);
  });

  test("is not mentioned on the Data Layer tab, which shows it beside the code", async () => {
    const admin = fakeAdmin();
    await dataLayerAction(admin, SHOP, { ecommerce: "on" });
    await dataLayerAction(admin, SHOP, { intent: "pixel-copied" });
    expect((await dataLayerAction(admin, SHOP, { ecommerce: "on", decorate: "on" })).warning).toBe("");
  });
});

describe("Webhooks: a URL that can not be used", () => {
  test("is refused with a message; the other fields are saved", async () => {
    const admin = fakeAdmin();
    await webhooksAction(admin, SHOP, { webhooks: "on", webhookUrl: "https://hooks.shop.com" });
    const result = await webhooksAction(admin, SHOP, { webhooks: "on", webhookUrl: "http://hooks.shop.com", webhookPaid: "on" });
    expect(result.ok).toBe(false);
    expect(result.message).toBeUndefined();
    expect(result.errors).toEqual(["Server GTM container URL: enter an https:// address, such as https://data.yourshop.com."]);
    expect((await getShop(SHOP)).settings).toMatchObject({ webhookUrl: "https://hooks.shop.com", webhookPaid: true });
  });
});
