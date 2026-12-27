import { getShop, saveSettings, setShopCountry } from "../models/settings.server";
import { publicConfig, type PublicConfig, type Settings } from "../../shared/settings";
import { fetchShopCountry, type AdminLike } from "./admin-queries.server";

/** Where the theme app embed reads the settings: {{ app.metafields.trackr.config.value }}. */
const NAMESPACE = "trackr";
const KEY = "config";

async function data(admin: AdminLike, query: string, variables?: Record<string, unknown>): Promise<any> {
  const response = await admin.graphql(query, variables ? { variables } : undefined);
  const json = await response.json();
  if (Array.isArray(json?.errors) && json.errors.length) {
    throw new Error(String(json.errors[0]?.message || "Shopify refused the request"));
  }
  return json?.data ?? {};
}

/** Write the storefront's part of the settings to the app's own metafield on this shop. Throws when Shopify refuses. */
export async function syncConfig(admin: AdminLike, config: PublicConfig): Promise<void> {
  const installation = await data(
    admin,
    `#graphql
      query TrackrAppInstallation {
        currentAppInstallation {
          id
        }
      }`,
  );
  const ownerId = installation?.currentAppInstallation?.id;
  if (typeof ownerId !== "string" || ownerId === "") throw new Error("Shopify did not return the app installation");

  const result = await data(
    admin,
    `#graphql
      mutation TrackrSetConfig($metafields: [MetafieldsSetInput!]!) {
        metafieldsSet(metafields: $metafields) {
          userErrors {
            field
            message
          }
        }
      }`,
    { metafields: [{ ownerId, namespace: NAMESPACE, key: KEY, type: "json", value: JSON.stringify(config) }] },
  );
  const errors = result?.metafieldsSet?.userErrors;
  if (Array.isArray(errors) && errors.length) {
    throw new Error(errors.map((e: { message?: unknown }) => String(e?.message ?? "")).join("; ") || "Shopify refused the settings");
  }
}

/** The shop's country, asked from Shopify the first time and remembered. '' when Shopify can't say. */
export async function shopCountry(admin: AdminLike, shop: string): Promise<string> {
  const stored = (await getShop(shop)).shopCountry;
  if (stored) return stored;
  const country = await fetchShopCountry(admin);
  if (country) await setShopCountry(shop, country);
  return country;
}

/** Store a shop's settings, then send the storefront its part. The settings are stored even if that throws. */
export async function saveAndSync(admin: AdminLike, shop: string, settings: Settings): Promise<void> {
  await saveSettings(shop, settings);
  await syncConfig(admin, publicConfig(settings, await shopCountry(admin, shop)));
}
