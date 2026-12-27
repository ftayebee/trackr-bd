// What the three settings pages do when they are posted. The routes only authenticate and pass the form on.
import { getShop, saveConnection, setPixelHash, type ShopRecord } from "../models/settings.server";
import {
  publicConfig,
  sanitizeDataLayer,
  sanitizeGeneral,
  sanitizeWebhooks,
  type Settings,
} from "../../shared/settings";
import type { AdminLike } from "./admin-queries.server";
import { connect } from "./connect.server";
import { loaderProblem } from "./loader-check.server";
import { saveAndSync } from "./metafield.server";
import { pixelCode, pixelHash } from "./pixel-code.server";

export interface ActionResult {
  ok: boolean;
  /** Shown as a toast. */
  message?: string;
  /** Values that were refused. */
  errors: string[];
  /** Saved, but something needs the merchant's attention. */
  warning: string;
}

const SAVED = "Settings saved.";

/** Save and sync; a failed sync is a warning, since the settings themselves are stored. */
async function store(admin: AdminLike, shop: string, settings: Settings): Promise<string> {
  try {
    await saveAndSync(admin, shop, settings);
    return "";
  } catch (error) {
    const reason = error instanceof Error ? error.message : String(error);
    return `Settings saved, but your storefront could not be updated: ${reason}. Save again to retry.`;
  }
}

const PIXEL_STALE =
  "These settings are part of your checkout pixel. Copy the code again from the Data Layer tab and replace it in your custom pixel.";

/** A pasted checkout pixel keeps the settings it was copied with: say so when a save has left it behind. */
async function pixelNotice(shop: string, warning: string): Promise<string> {
  if (warning !== "") return warning;
  return pixelFor(await getShop(shop)).stale ? PIXEL_STALE : "";
}

/** The General tab: `intent=connect` connects with a container API key; anything else saves the form. */
export async function generalAction(
  admin: AdminLike,
  shop: string,
  form: Record<string, unknown>,
  /** For tests. Left out, the Trackr BD API is asked directly and the loader check goes through the guard. */
  fetchImpl?: typeof fetch,
): Promise<ActionResult> {
  if (form.intent === "connect") {
    const result = await connect(typeof form.apiKey === "string" ? form.apiKey : "", fetchImpl);
    if (!result.ok) return { ok: false, errors: [result.message], warning: "" };

    const c = result.container;
    await saveConnection(shop, c, result.keyLast4);
    const warning = await store(admin, shop, (await getShop(shop)).settings);
    return {
      ok: true,
      message: `Connected to ${c.name} (${c.status}, ${c.region}). Server URL set to ${c.server_url}.`,
      errors: [],
      warning,
    };
  }

  const current = (await getShop(shop)).settings;
  const { settings, errors } = sanitizeGeneral(form, current);
  let warning = await store(admin, shop, settings);
  if (errors.length) return { ok: false, errors, warning };

  if (warning === "") warning = await loaderProblem(settings, fetchImpl);
  return { ok: true, message: SAVED, errors: [], warning: await pixelNotice(shop, warning) };
}

/** The Data Layer tab: `intent=pixel-copied` remembers which pixel code the merchant took; anything else saves. */
export async function dataLayerAction(admin: AdminLike, shop: string, form: Record<string, unknown>): Promise<ActionResult> {
  const record = await getShop(shop);
  if (form.intent === "pixel-copied") {
    await setPixelHash(shop, pixelFor(record).hash);
    return { ok: true, errors: [], warning: "" };
  }
  const warning = await store(admin, shop, sanitizeDataLayer(form, record.settings));
  return { ok: true, message: SAVED, errors: [], warning };
}

/** The Webhooks tab. */
export async function webhooksAction(admin: AdminLike, shop: string, form: Record<string, unknown>): Promise<ActionResult> {
  const current = (await getShop(shop)).settings;
  const { settings, errors } = sanitizeWebhooks(form, current);
  const warning = await pixelNotice(shop, await store(admin, shop, settings));
  if (errors.length) return { ok: false, errors, warning };
  return { ok: true, message: SAVED, errors: [], warning };
}

/** The checkout pixel code for a shop as its settings stand, and whether the code the merchant copied is older. */
export function pixelFor(record: ShopRecord): { code: string; hash: string; stale: boolean } {
  const code = pixelCode(publicConfig(record.settings, record.shopCountry));
  const hash = pixelHash(code);
  return { code, hash, stale: record.pixelHash !== "" && record.pixelHash !== hash };
}
