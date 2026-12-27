import { beforeEach, describe, expect, test } from "vitest";
import { claim, release, wasSent } from "../app/models/sent-event.server";
import {
  deleteShop,
  getShop,
  saveConnection,
  saveSettings,
  setPixelHash,
  setShopCountry,
} from "../app/models/settings.server";
import { DEFAULT_SETTINGS } from "../shared/settings";
import { prisma, resetDb } from "./helpers/db";

const shop = "one.myshopify.com";
const other = "two.myshopify.com";
const container = { public_id: "ztiy0qna", name: "Boighar", status: "running", region: "Asia", server_url: "https://data.shop.com" };

beforeEach(resetDb);

describe("a shop's settings", () => {
  test("a shop never seen has the defaults and no container", async () => {
    expect(await getShop(shop)).toEqual({
      shop,
      settings: DEFAULT_SETTINGS,
      container: null,
      keyLast4: "",
      shopCountry: "",
      pixelHash: "",
    });
  });

  test("saved settings are read back", async () => {
    const settings = { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", decorate: true };
    await saveSettings(shop, settings);
    expect((await getShop(shop)).settings).toEqual(settings);
    await saveSettings(shop, { ...settings, decorate: false });
    expect((await getShop(shop)).settings.decorate).toBe(false);
  });

  test("unreadable stored settings give the defaults", async () => {
    await prisma.shopSettings.create({ data: { shop, settings: "{broken", container: "{broken" } });
    const record = await getShop(shop);
    expect(record.settings).toEqual(DEFAULT_SETTINGS);
    expect(record.container).toBeNull();
  });

  test("connecting stores the container and sets the server URL, keeping other settings", async () => {
    await saveSettings(shop, { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", decorate: true });
    await saveConnection(shop, container, "9f3a");
    const record = await getShop(shop);
    expect(record.container).toEqual(container);
    expect(record.keyLast4).toBe("9f3a");
    expect(record.settings).toMatchObject({ serverUrl: "https://data.shop.com", gtmId: "GTM-ABC123", decorate: true });
  });

  test("connecting a shop with no settings yet works", async () => {
    await saveConnection(shop, container, "9f3a");
    expect((await getShop(shop)).settings.serverUrl).toBe("https://data.shop.com");
  });

  test("the shop country and the pixel hash are kept", async () => {
    await setShopCountry(shop, "BD");
    await setPixelHash(shop, "0123456789abcdef");
    await saveSettings(shop, { ...DEFAULT_SETTINGS, decorate: true });
    expect(await getShop(shop)).toMatchObject({ shopCountry: "BD", pixelHash: "0123456789abcdef" });
  });
});

describe("sending each event once", () => {
  test("the first claim wins, the second loses", async () => {
    expect(await claim(shop, "purchase:5512")).toBe(true);
    expect(await claim(shop, "purchase:5512")).toBe(false);
  });

  test("another shop and another key are separate", async () => {
    await claim(shop, "purchase:5512");
    expect(await claim(other, "purchase:5512")).toBe(true);
    expect(await claim(shop, "refund:880")).toBe(true);
  });

  test("a released claim can be taken again", async () => {
    await claim(shop, "purchase:5512");
    await release(shop, "purchase:5512");
    expect(await claim(shop, "purchase:5512")).toBe(true);
  });

  test("releasing a claim that isn't there is harmless", async () => {
    await expect(release(shop, "purchase:1")).resolves.toBeUndefined();
  });

  test("two claims at the same moment: exactly one wins", async () => {
    const results = await Promise.all([claim(shop, "purchase:7"), claim(shop, "purchase:7"), claim(shop, "purchase:7")]);
    expect(results.filter(Boolean)).toHaveLength(1);
  });
});

describe("removing a shop", () => {
  test("its settings, claims and sessions go; another shop's stay", async () => {
    for (const s of [shop, other]) {
      await saveSettings(s, DEFAULT_SETTINGS);
      await claim(s, "purchase:1");
      await prisma.session.create({ data: { id: "offline_" + s, shop: s, state: "x", accessToken: "t" } });
    }
    await deleteShop(shop);
    expect(await prisma.shopSettings.count({ where: { shop } })).toBe(0);
    expect(await prisma.sentEvent.count({ where: { shop } })).toBe(0);
    expect(await prisma.session.count({ where: { shop } })).toBe(0);
    expect(await prisma.shopSettings.count({ where: { shop: other } })).toBe(1);
    expect(await prisma.sentEvent.count({ where: { shop: other } })).toBe(1);
    expect(await prisma.session.count({ where: { shop: other } })).toBe(1);
  });
});

describe("asking whether an event was sent", () => {
  test("is yes only for a claimed key of that shop", async () => {
    expect(await wasSent("one.myshopify.com", "purchase:1")).toBe(false);
    await claim("one.myshopify.com", "purchase:1");
    expect(await wasSent("one.myshopify.com", "purchase:1")).toBe(true);
    expect(await wasSent("two.myshopify.com", "purchase:1")).toBe(false);
    expect(await wasSent("one.myshopify.com", "purchase:2")).toBe(false);
  });
});
