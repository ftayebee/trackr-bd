/**
 * The cart attribute the storefront writes the shopper's tracking cookies into, so the order webhook can carry
 * them. Two leading underscores keep it out of the checkout page and the order's notes.
 */
export const COOKIE_ATTRIBUTE = "__trackr_cookies";

/** The cookies the WordPress plugin sends with an order, ad-click and visitor IDs first. */
export const COOKIE_NAMES: readonly string[] = [
  "_fbp",
  "_fbc",
  "FPGCLAW",
  "_gcl_aw",
  "ttclid",
  "_dcid",
  "FPID",
  "FPLC",
  "_ttp",
  "FPGCLGB",
  "li_fat_id",
  "taboola_cid",
  "outbrain_cid",
  "impact_cid",
  "_epik",
  "_scid",
  "_scclid",
  "_uetmsclkid",
  "_ga",
  "euconsent-v2",
  "addtl_consent",
  "usprivacy",
  "OptanonConsent",
  "CookieConsent",
  "didomi_token",
  "didomi_dcs",
  "axeptio_cookies",
  "axeptio_authorized_vendors",
  "cookieyes-consent",
  "complianz_consent_status",
  "borlabs-cookie",
  "uc_settings",
];

/** A single value longer than this is not a tracking ID; left out so the cart attribute stays small. */
const MAX_VALUE = 500;
/** The whole attribute stays under this many characters. */
const MAX_TOTAL = 3000;

function listed(name: string): boolean {
  return COOKIE_NAMES.indexOf(name) !== -1 || /^_ga_.+/.test(name);
}

function collect(source: Record<string, unknown>): Record<string, string> {
  const out: Record<string, string> = {};
  let total = 2;
  const names = COOKIE_NAMES.concat(Object.keys(source).filter((n) => /^_ga_.+/.test(n)));
  for (const name of names) {
    if (!Object.prototype.hasOwnProperty.call(source, name) || !listed(name)) continue;
    const value = source[name];
    if (typeof value !== "string" || value === "" || value.length > MAX_VALUE) continue;
    const size = name.length + value.length + 6;
    if (total + size > MAX_TOTAL) continue;
    total += size;
    out[name] = value;
  }
  return out;
}

/** From all of a browser's cookies, the listed ones that have a value. */
export function pickCookies(all: Record<string, string | null | undefined>): Record<string, string> {
  return collect(all);
}

/**
 * A short form of a set of cookies that changes only when writing them to the cart again is worth a request.
 * Two kinds of cookie are rewritten on every page: Google Analytics' session cookies (`_ga_…`, which count hits)
 * and OneTrust's consent cookie (which stamps the time). Of the first only the session number counts here, of
 * the second only the choices made.
 */
export function cookieFingerprint(c: Record<string, string>): string {
  const parts: string[] = [];
  for (const name of Object.keys(c).sort()) {
    let value = c[name];
    if (/^_ga_.+/.test(name)) {
      const session = /^GS\d\.\d+\.s?(\d+)/.exec(value);
      value = session ? session[1] : "";
    } else if (name === "OptanonConsent") {
      const groups = /(?:^|&)groups=([^&]*)/.exec(value);
      value = groups ? groups[1] : "";
    }
    parts.push(name + "=" + value);
  }
  return parts.join("&");
}

/** Read the cookie attribute of an order. Anything unreadable gives {}. */
export function parseCookieAttribute(v: unknown): Record<string, string> {
  if (typeof v !== "string" || v === "") return {};
  try {
    const parsed: unknown = JSON.parse(v);
    if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)) return {};
    return collect(parsed as Record<string, unknown>);
  } catch {
    return {};
  }
}

/** The Google Analytics client ID: Trackr's own `_dcid`, else the two numbers at the end of `_ga`. */
export function clientId(c: Record<string, string>): string | undefined {
  if (c._dcid) return c._dcid;
  const match = /^GA\d+\.\d+\.(\d+\.\d+)$/.exec(c._ga || "");
  return match ? match[1] : undefined;
}

/**
 * Meta's click cookie rebuilt from the `fbclid` in the address the shopper landed on, for orders that reached us
 * without cookies.
 */
export function fbcFromLanding(landingSite: string | null | undefined, timeMs: number): string | undefined {
  if (typeof landingSite !== "string") return undefined;
  const match = /[?&]fbclid=([^&#]*)/.exec(landingSite);
  if (!match) return undefined;
  let fbclid = match[1];
  try {
    fbclid = decodeURIComponent(fbclid);
  } catch {
    return undefined;
  }
  if (!/^[A-Za-z0-9_-]{1,500}$/.test(fbclid)) return undefined;
  return "fb.1." + Math.trunc(timeMs) + "." + fbclid;
}
