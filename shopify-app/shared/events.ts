/** The dataLayer events the app can push, named as the WordPress plugin names them. */
export const EVENT_NAMES = [
  "view_item_list",
  "select_item",
  "view_item",
  "add_to_cart",
  "remove_from_cart",
  "view_cart",
  "begin_checkout",
  "purchase",
  "sign_up",
  "generate_lead",
] as const;

export type EventName = (typeof EVENT_NAMES)[number];

/** Added to event names when "Decorate" is on, so they can't collide with another app's events. */
export const DECORATION = "_trackr";

export interface Naming {
  decorate: boolean;
  eventNames: Partial<Record<EventName, string>>;
}

/** The name an event is pushed under: the merchant's own name, else the plugin's, decorated when asked. */
export function eventName(n: Naming, name: EventName | "login"): string {
  const typed = name === "login" ? undefined : n.eventNames[name];
  if (typed) return typed;
  return n.decorate ? name + DECORATION : name;
}

function randomHex(bytes: number): string {
  const out = new Uint8Array(bytes);
  const c = (globalThis as { crypto?: { getRandomValues?: (a: Uint8Array) => Uint8Array } }).crypto;
  if (c && typeof c.getRandomValues === "function") {
    c.getRandomValues(out);
  } else {
    for (let i = 0; i < bytes; i++) out[i] = Math.floor(Math.random() * 256);
  }
  let hex = "";
  for (let i = 0; i < bytes; i++) hex += (out[i] < 16 ? "0" : "") + out[i].toString(16);
  return hex;
}

/**
 * An event ID shared by the browser and server copies of an event, so Meta counts it once. The seed is something
 * both copies know (the order ID); without one the ID is random.
 */
export function eventId(name: string, seed?: string | number): string {
  const event = String(name).replace(/[^A-Za-z0-9_]/g, "");
  let s = seed === undefined || seed === null ? "" : String(seed).replace(/[^A-Za-z0-9_.-]/g, "");
  if (s === "") s = randomHex(8);
  return event + "_" + s;
}

/** Clean the merchant's own event names: known events only, safe characters only, and not the default name. */
export function sanitizeEventNames(input: unknown): Partial<Record<EventName, string>> {
  const out: Partial<Record<EventName, string>> = {};
  if (!input || typeof input !== "object" || Array.isArray(input)) return out;
  const given = input as Record<string, unknown>;
  for (const name of EVENT_NAMES) {
    const value = given[name];
    if (typeof value !== "string") continue;
    const clean = value.replace(/[^A-Za-z0-9_ .:-]/g, "").trim().slice(0, 60);
    if (clean !== "" && clean !== name) out[name] = clean;
  }
  return out;
}
