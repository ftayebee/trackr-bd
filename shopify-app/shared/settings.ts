import { sanitizeEventNames, type EventName } from "./events";
import { loader, sanitizeGtmId, sanitizeServerUrl, sanitizeServingPath, type Loader } from "./loader";
import { sanitizePhoneCountry } from "./phone";

export type Placement = "code" | "consent" | "disable";
export type PurchaseTiming = "checkout" | "confirmed";
export type ItemIdSource = "variant_id" | "product_id" | "sku" | "shopify_feed";
export type LeadForm = "contact" | "newsletter";

const PLACEMENTS: readonly Placement[] = ["code", "consent", "disable"];
const TIMINGS: readonly PurchaseTiming[] = ["checkout", "confirmed"];
const ITEM_ID_SOURCES: readonly ItemIdSource[] = ["variant_id", "product_id", "sku", "shopify_feed"];
const LEAD_FORMS: readonly LeadForm[] = ["contact", "newsletter"];
const ITEM_BRANDS = ["vendor", "none"] as const;

/** Everything a shop can set in the app's three tabs. */
export interface Settings {
  placement: Placement;
  gtmId: string;
  serverUrl: string;
  servingPath: string;
  ecommerce: boolean;
  userData: boolean;
  decorate: boolean;
  leads: boolean;
  leadForms: LeadForm[];
  phoneCountry: string;
  eventNames: Partial<Record<EventName, string>>;
  itemIdSource: ItemIdSource;
  itemIdPrefix: string;
  itemBrand: "vendor" | "none";
  webhooks: boolean;
  webhookUrl: string;
  webhookPurchase: boolean;
  purchaseTiming: PurchaseTiming;
  webhookPaid: boolean;
  webhookFulfilled: boolean;
  webhookRefund: boolean;
}

export const DEFAULT_SETTINGS: Settings = {
  placement: "code",
  gtmId: "",
  serverUrl: "",
  servingPath: "",
  ecommerce: true,
  userData: true,
  decorate: false,
  leads: true,
  leadForms: [],
  phoneCountry: "",
  eventNames: {},
  itemIdSource: "variant_id",
  itemIdPrefix: "",
  itemBrand: "vendor",
  webhooks: true,
  webhookUrl: "",
  webhookPurchase: true,
  purchaseTiming: "checkout",
  webhookPaid: false,
  webhookFulfilled: false,
  webhookRefund: true,
};

function oneOf<T extends string>(value: unknown, allowed: readonly T[], fallback: T): T {
  return typeof value === "string" && (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

function leadForms(value: unknown): LeadForm[] {
  const given = Array.isArray(value) ? value : typeof value === "string" ? [value] : [];
  return LEAD_FORMS.filter((form) => given.includes(form));
}

function prefix(value: unknown): string {
  return typeof value === "string" ? value.replace(/[^A-Za-z0-9_.-]/g, "").slice(0, 40) : "";
}

function ticked(value: unknown): boolean {
  return value === "on" || value === "1" || value === "true" || value === true;
}

/** Read stored settings. Anything missing, or of the wrong type, takes its default. */
export function parseSettings(json: string | null | undefined): Settings {
  let stored: Record<string, unknown> = {};
  try {
    const parsed: unknown = JSON.parse(json || "{}");
    if (parsed && typeof parsed === "object" && !Array.isArray(parsed)) stored = parsed as Record<string, unknown>;
  } catch {
    // Unreadable settings are the defaults.
  }

  const d = DEFAULT_SETTINGS;
  const bool = (key: keyof Settings) => (typeof stored[key] === "boolean" ? (stored[key] as boolean) : (d[key] as boolean));
  const path = sanitizeServingPath(stored.servingPath);

  return {
    placement: oneOf(stored.placement, PLACEMENTS, d.placement),
    gtmId: sanitizeGtmId(stored.gtmId),
    serverUrl: sanitizeServerUrl(stored.serverUrl),
    servingPath: path === null ? "" : path,
    ecommerce: bool("ecommerce"),
    userData: bool("userData"),
    decorate: bool("decorate"),
    leads: bool("leads"),
    leadForms: leadForms(stored.leadForms),
    phoneCountry: sanitizePhoneCountry(stored.phoneCountry),
    eventNames: sanitizeEventNames(stored.eventNames),
    itemIdSource: oneOf(stored.itemIdSource, ITEM_ID_SOURCES, d.itemIdSource),
    itemIdPrefix: prefix(stored.itemIdPrefix),
    itemBrand: oneOf(stored.itemBrand, ITEM_BRANDS, d.itemBrand),
    webhooks: bool("webhooks"),
    webhookUrl: sanitizeServerUrl(stored.webhookUrl),
    webhookPurchase: bool("webhookPurchase"),
    purchaseTiming: oneOf(stored.purchaseTiming, TIMINGS, d.purchaseTiming),
    webhookPaid: bool("webhookPaid"),
    webhookFulfilled: bool("webhookFulfilled"),
    webhookRefund: bool("webhookRefund"),
  };
}

/**
 * A server URL as typed into a field: "data.shop.com" gets https:// in front, an empty field is empty, and
 * anything that still isn't usable keeps the stored value and is reported.
 */
function typedServerUrl(value: unknown, label: string, stored: string, errors: string[]): string {
  let typed = typeof value === "string" ? value.trim() : "";
  if (typed === "") return "";
  if (!/^[a-z][a-z0-9+.-]*:/i.test(typed)) typed = "https://" + typed;
  const clean = sanitizeServerUrl(typed);
  if (clean !== "") return clean;
  errors.push(`${label}: enter an https:// address, such as https://data.yourshop.com.`);
  return stored;
}

/** The General tab. A value that can't be saved keeps what was stored and is reported in `errors`. */
export function sanitizeGeneral(
  form: Record<string, unknown>,
  current: Settings,
): { settings: Settings; errors: string[] } {
  const errors: string[] = [];
  const placement = oneOf(form.placement, PLACEMENTS, current.placement);

  let gtmId = sanitizeGtmId(form.gtmId);
  if (gtmId === "") {
    const typed = typeof form.gtmId === "string" ? form.gtmId.trim() : "";
    if (placement !== "disable" || typed !== "") {
      errors.push("Web Google Tag Manager ID: This field is required.");
      gtmId = current.gtmId;
    }
  }

  const serverUrl = typedServerUrl(form.serverUrl, "Server URL", current.serverUrl, errors);

  let servingPath = sanitizeServingPath(form.servingPath, serverUrl);
  if (servingPath === null) {
    errors.push("Tag serving path: use only the path shown in GTM, such as /abc123.");
    servingPath = current.servingPath;
  }

  return { settings: { ...current, placement, gtmId, serverUrl, servingPath }, errors };
}

/** The Data Layer tab. */
export function sanitizeDataLayer(form: Record<string, unknown>, current: Settings): Settings {
  return {
    ...current,
    ecommerce: ticked(form.ecommerce),
    userData: ticked(form.userData),
    decorate: ticked(form.decorate),
    leads: ticked(form.leads),
    leadForms: leadForms(form.leadForms),
    phoneCountry: sanitizePhoneCountry(form.phoneCountry),
    eventNames: sanitizeEventNames(form.eventNames),
    itemIdSource: oneOf(form.itemIdSource, ITEM_ID_SOURCES, DEFAULT_SETTINGS.itemIdSource),
    itemIdPrefix: prefix(form.itemIdPrefix),
    itemBrand: oneOf(form.itemBrand, ITEM_BRANDS, DEFAULT_SETTINGS.itemBrand),
  };
}

/** The Webhooks tab. A URL that can't be saved keeps what was stored and is reported in `errors`. */
export function sanitizeWebhooks(
  form: Record<string, unknown>,
  current: Settings,
): { settings: Settings; errors: string[] } {
  const errors: string[] = [];
  const settings: Settings = {
    ...current,
    webhooks: ticked(form.webhooks),
    webhookUrl: typedServerUrl(form.webhookUrl, "Server GTM container URL", current.webhookUrl, errors),
    webhookPurchase: ticked(form.webhookPurchase),
    purchaseTiming: oneOf(form.purchaseTiming, TIMINGS, "checkout"),
    webhookPaid: ticked(form.webhookPaid),
    webhookFulfilled: ticked(form.webhookFulfilled),
    webhookRefund: ticked(form.webhookRefund),
  };
  return { settings, errors };
}

/** Where order webhooks go: the webhook URL if one is set, else the server URL, plus the Webhook Client's path. */
export function webhookEndpoint(s: Settings): string | null {
  const base = s.webhookUrl || s.serverUrl;
  return base ? base + "/trackr/wp" : null;
}

/** The part of the settings the storefront and the checkout pixel need. Nothing here is secret. */
export interface PublicConfig {
  v: 1;
  placement: Placement;
  gtmId: string;
  loader: Loader;
  ecommerce: boolean;
  userData: boolean;
  decorate: boolean;
  leads: boolean;
  leadForms: LeadForm[];
  phoneCountry: string;
  shopCountry: string;
  eventNames: Partial<Record<EventName, string>>;
  itemIdSource: ItemIdSource;
  itemIdPrefix: string;
  itemBrand: "vendor" | "none";
  cookies: boolean;
  purchaseTiming: PurchaseTiming;
}

export function publicConfig(s: Settings, shopCountry: string): PublicConfig {
  const country = /^[A-Za-z]{2}$/.test(shopCountry || "") ? shopCountry.toUpperCase() : "";
  return {
    v: 1,
    placement: s.placement,
    gtmId: s.gtmId,
    loader: loader(s),
    ecommerce: s.ecommerce,
    userData: s.userData,
    decorate: s.decorate,
    leads: s.leads,
    leadForms: s.leadForms,
    phoneCountry: s.phoneCountry || country || "BD",
    shopCountry: country,
    eventNames: s.eventNames,
    itemIdSource: s.itemIdSource,
    itemIdPrefix: s.itemIdPrefix,
    itemBrand: s.itemBrand,
    cookies: s.webhooks && webhookEndpoint(s) !== null,
    purchaseTiming: s.purchaseTiming,
  };
}
