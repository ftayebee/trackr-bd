import { beforeEach, describe, expect, test } from "vitest";
import { getShop } from "../app/models/settings.server";
import { saveAndSync, shopCountry, syncConfig } from "../app/services/metafield.server";
import { DEFAULT_SETTINGS, publicConfig } from "../shared/settings";
import { fakeAdmin } from "./helpers/admin";
import { resetDb } from "./helpers/db";

const SHOP = "trackr-bd-test.myshopify.com";
const settings = { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" };

beforeEach(resetDb);

describe("the settings the storefront reads", () => {
  test("are written to the app's own metafield as JSON", async () => {
    const admin = fakeAdmin();
    const config = publicConfig(settings, "BD");
    await syncConfig(admin, config);
    expect(admin.calls).toHaveLength(2);
    expect(admin.calls[0].query).toContain("currentAppInstallation");
    expect(admin.calls[1].query).toContain("metafieldsSet");
    expect(admin.calls[1].variables).toEqual({
      metafields: [
        { ownerId: "gid://shopify/AppInstallation/1", namespace: "trackr", key: "config", type: "json", value: JSON.stringify(config) },
      ],
    });
  });

  test("a refused write is an error, with Shopify's reason", async () => {
    const admin = fakeAdmin({ userErrors: [{ field: ["metafields"], message: "Value is too long" }] });
    await expect(syncConfig(admin, publicConfig(settings, "BD"))).rejects.toThrow("Value is too long");
  });

  test("an app installation that can't be read is an error", async () => {
    await expect(syncConfig(fakeAdmin({ installation: null }), publicConfig(settings, "BD"))).rejects.toThrow();
    const failing = { graphql: async () => Promise.reject(new Error("throttled")) };
    await expect(syncConfig(failing, publicConfig(settings, "BD"))).rejects.toThrow("throttled");
  });
});

describe("saving settings", () => {
  test("stores them and sends the storefront its part", async () => {
    const admin = fakeAdmin({ country: "IN" });
    await saveAndSync(admin, SHOP, settings);
    expect((await getShop(SHOP)).settings.gtmId).toBe("GTM-ABC123");
    expect(admin.config()).toMatchObject({ gtmId: "GTM-ABC123", shopCountry: "IN", phoneCountry: "IN" });
    expect(admin.config().loader).toEqual({ base: "https://data.shop.com/gtm.js?id=", appendId: true });
  });

  test("asks Shopify for the shop's country once", async () => {
    const admin = fakeAdmin({ country: "IN" });
    await saveAndSync(admin, SHOP, settings);
    await saveAndSync(admin, SHOP, { ...settings, decorate: true });
    expect(admin.calls.filter((c) => c.query.includes("billingAddress"))).toHaveLength(1);
    expect((await getShop(SHOP)).shopCountry).toBe("IN");
    expect(admin.config()).toMatchObject({ decorate: true, shopCountry: "IN" });
  });

  test("a country Shopify can't give is asked for again next time, and settings are kept either way", async () => {
    const admin = fakeAdmin({ country: "" });
    await saveAndSync(admin, SHOP, settings);
    expect(await shopCountry(admin, SHOP)).toBe("");
    expect(admin.calls.filter((c) => c.query.includes("billingAddress"))).toHaveLength(2);
    expect((await getShop(SHOP)).settings.serverUrl).toBe("https://data.shop.com");
  });

  test("settings are stored even when the storefront can't be updated", async () => {
    const admin = fakeAdmin({ userErrors: [{ message: "nope" }] });
    await expect(saveAndSync(admin, SHOP, settings)).rejects.toThrow("nope");
    expect((await getShop(SHOP)).settings.gtmId).toBe("GTM-ABC123");
  });
});
