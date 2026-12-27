/** Where the GTM web container is loaded from. With `appendId` the container ID is added to `base`. */
export interface Loader {
  base: string;
  appendId: boolean;
}

export const GOOGLE_LOADER: Loader = {
  base: "https://www.googletagmanager.com/gtm.js?id=",
  appendId: true,
};

/** Endings of names that only mean something inside a network. */
const LOCAL_ENDINGS = ["local", "localhost", "internal", "intranet", "lan", "home", "corp", "test", "invalid", "example"];

/**
 * A server container URL: https only, on the default port, no query, no trailing slash. The host must be a public
 * name: our own server requests this address, so an IP address, a single word such as `localhost` or a
 * container name, and names ending in .local or .internal are refused. Anything refused is ''.
 */
export function sanitizeServerUrl(v: unknown): string {
  if (typeof v !== "string") return "";
  const value = v.trim().replace(/\/+$/, "");
  const match = /^https:\/\/([A-Za-z0-9.-]+)(\/[A-Za-z0-9._~/-]*)?$/.exec(value);
  if (!match) return "";

  const labels = match[1].toLowerCase().split(".");
  const ending = labels[labels.length - 1];
  if (labels.length < 2 || labels.some((label) => label === "" || label.startsWith("-") || label.endsWith("-"))) return "";
  if (!/^[a-z]{2,}$/.test(ending) || LOCAL_ENDINGS.includes(ending)) return "";
  return value;
}

/** A web container ID, upper-cased. Anything else is ''. */
export function sanitizeGtmId(v: unknown): string {
  if (typeof v !== "string") return "";
  const value = v.trim().toUpperCase();
  return /^GTM-[A-Z0-9]+$/.test(value) ? value : "";
}

/**
 * The "Tag serving path" a web container client can be given in the server container: '' for none, '/abc' for a
 * path, null when the value can't be a path. A pasted full URL is cut down to its path.
 */
export function sanitizeServingPath(v: unknown, serverUrl = ""): string | null {
  let value = typeof v === "string" ? v.trim() : "";
  const server = String(serverUrl).replace(/\/+$/, "");

  if (server !== "" && value.indexOf(server + "/") === 0) {
    value = value.slice(server.length);
  } else {
    const match = /^https?:\/\/[^/]+(.*)$/i.exec(value);
    if (match) value = match[1];
  }

  value = value.replace(/[?#].*$/, "").replace(/^\/+|\/+$/g, "");
  if (value === "" || value === "gtm.js") return "";

  if (!/^[A-Za-z0-9_~-][A-Za-z0-9._~-]*(\/[A-Za-z0-9_~-][A-Za-z0-9._~-]*)*$/.test(value)) return null;

  return "/" + value;
}

export function loader(s: { serverUrl: string; servingPath: string }): Loader {
  const server = String(s.serverUrl || "").replace(/\/+$/, "");
  if (server === "") return GOOGLE_LOADER;
  if (s.servingPath) return { base: server + s.servingPath + "/", appendId: false };
  return { base: server + "/gtm.js?id=", appendId: true };
}

export function loaderUrl(s: { serverUrl: string; servingPath: string }, gtmId: string): string {
  const l = loader(s);
  return l.base + (l.appendId ? gtmId : "");
}
