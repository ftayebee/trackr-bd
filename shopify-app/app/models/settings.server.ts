import prisma from "../db.server";
import { parseSettings, type Settings } from "../../shared/settings";

/** The Trackr BD container a shop connected with its API key. */
export interface Container {
  public_id: string;
  name: string;
  status: string;
  region: string;
  server_url: string;
}

export interface ShopRecord {
  shop: string;
  settings: Settings;
  container: Container | null;
  /** The last four characters of the API key used to connect, to recognise it by. The key itself is not stored. */
  keyLast4: string;
  shopCountry: string;
  /** Hash of the checkout pixel code the merchant last copied. */
  pixelHash: string;
}

function parseContainer(json: string | null): Container | null {
  if (!json) return null;
  try {
    const c = JSON.parse(json) as Partial<Container> | null;
    if (!c || typeof c !== "object" || typeof c.server_url !== "string") return null;
    return {
      public_id: String(c.public_id ?? ""),
      name: String(c.name ?? ""),
      status: String(c.status ?? ""),
      region: String(c.region ?? ""),
      server_url: c.server_url,
    };
  } catch {
    return null;
  }
}

/** A shop's record. A shop never seen, or one whose stored settings can't be read, has the defaults. */
export async function getShop(shop: string): Promise<ShopRecord> {
  const row = await prisma.shopSettings.findUnique({ where: { shop } });
  return {
    shop,
    settings: parseSettings(row?.settings),
    container: parseContainer(row?.container ?? null),
    keyLast4: row?.keyLast4 ?? "",
    shopCountry: row?.shopCountry ?? "",
    pixelHash: row?.pixelHash ?? "",
  };
}

export async function saveSettings(shop: string, settings: Settings): Promise<void> {
  const json = JSON.stringify(settings);
  await prisma.shopSettings.upsert({
    where: { shop },
    create: { shop, settings: json },
    update: { settings: json },
  });
}

/** Remember the connected container and point the shop's server URL at it. */
export async function saveConnection(shop: string, container: Container, keyLast4: string): Promise<void> {
  const current = await getShop(shop);
  const settings = JSON.stringify({ ...current.settings, serverUrl: container.server_url });
  const data = { settings, container: JSON.stringify(container), keyLast4 };
  await prisma.shopSettings.upsert({ where: { shop }, create: { shop, ...data }, update: data });
}

export async function setShopCountry(shop: string, country: string): Promise<void> {
  await prisma.shopSettings.upsert({
    where: { shop },
    create: { shop, shopCountry: country },
    update: { shopCountry: country },
  });
}

export async function setPixelHash(shop: string, hash: string): Promise<void> {
  await prisma.shopSettings.upsert({
    where: { shop },
    create: { shop, pixelHash: hash },
    update: { pixelHash: hash },
  });
}

/** Remove everything stored for a shop: after an uninstall, and when Shopify asks for the shop's data to go. */
export async function deleteShop(shop: string): Promise<void> {
  await prisma.sentEvent.deleteMany({ where: { shop } });
  await prisma.shopSettings.deleteMany({ where: { shop } });
  await prisma.session.deleteMany({ where: { shop } });
}
