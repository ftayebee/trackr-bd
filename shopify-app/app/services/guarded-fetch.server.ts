// Requests our server makes to an address a merchant typed (the loader check and the order webhooks) go through
// here, so the app can't be pointed at something inside our own network.
import { lookup as dnsLookup } from "node:dns/promises";
import { isIP } from "node:net";
import { sanitizeServerUrl } from "../../shared/loader";

const LOOKUP_MS = 2000;

function publicV4(ip: string): boolean {
  const p = ip.split(".").map(Number);
  if (p.length !== 4 || p.some((n) => !Number.isInteger(n) || n < 0 || n > 255)) return false;
  const [a, b, c] = p;
  if (a === 0 || a === 10 || a === 127) return false; // this network, private, loopback
  if (a === 100 && b >= 64 && b <= 127) return false; // carrier-grade NAT
  if (a === 169 && b === 254) return false; // link-local, cloud metadata
  if (a === 172 && b >= 16 && b <= 31) return false; // private (Docker's networks live here)
  if (a === 192 && b === 168) return false; // private
  if (a === 192 && b === 0 && (c === 0 || c === 2)) return false; // protocol assignments, documentation
  if (a === 198 && (b === 18 || b === 19)) return false; // benchmarking
  if (a === 198 && b === 51 && c === 100) return false; // documentation
  if (a === 203 && b === 0 && c === 113) return false; // documentation
  if (a >= 224) return false; // multicast, reserved, broadcast
  return true;
}

/** An IPv6 address as its eight 16-bit groups. Null when it can't be read. */
function groupsV6(ip: string): number[] | null {
  let text = ip.split("%")[0];
  const dotted = /^(.*:)(\d+\.\d+\.\d+\.\d+)$/.exec(text);
  if (dotted) {
    const p = dotted[2].split(".").map(Number);
    if (p.some((n) => n > 255)) return null;
    text = dotted[1] + ((p[0] << 8) | p[1]).toString(16) + ":" + ((p[2] << 8) | p[3]).toString(16);
  }
  const halves = text.split("::");
  if (halves.length > 2) return null;
  const head = halves[0] ? halves[0].split(":") : [];
  const tail = halves.length === 2 && halves[1] ? halves[1].split(":") : [];
  const missing = 8 - head.length - tail.length;
  if (halves.length === 1 ? missing !== 0 : missing < 0) return null;
  const all = [...head, ...Array(halves.length === 2 ? missing : 0).fill("0"), ...tail].map((g) => parseInt(g, 16));
  return all.length === 8 && all.every((n) => Number.isInteger(n) && n >= 0 && n <= 0xffff) ? all : null;
}

/** Whether an IP address is an ordinary one on the internet: not loopback, private, link-local or otherwise special. */
export function isPublicAddress(ip: string): boolean {
  const kind = isIP(ip);
  if (kind === 4) return publicV4(ip);
  if (kind !== 6) return false;

  const g = groupsV6(ip);
  if (!g) return false;
  const embedded = () => publicV4([g[6] >> 8, g[6] & 255, g[7] >> 8, g[7] & 255].join("."));

  if (g.slice(0, 5).every((n) => n === 0)) {
    if (g[5] === 0xffff) return embedded(); // IPv4-mapped
    return false; // unspecified, loopback, IPv4-compatible
  }
  if (g[0] === 0x64 && g[1] === 0xff9b) return embedded(); // NAT64
  if ((g[0] & 0xfe00) === 0xfc00) return false; // unique local
  if ((g[0] & 0xffc0) === 0xfe80) return false; // link-local
  if ((g[0] & 0xff00) === 0xff00) return false; // multicast
  if (g[0] === 0x2001 && g[1] === 0xdb8) return false; // documentation
  return true;
}

export interface GuardDeps {
  fetchImpl?: typeof fetch;
  /** Every address a host name resolves to. */
  lookup?: (host: string) => Promise<string[]>;
}

async function resolveAll(host: string): Promise<string[]> {
  return (await dnsLookup(host, { all: true })).map((found) => found.address);
}

/**
 * A `fetch` for merchant-supplied addresses: https on the default port only, a host name (never an IP or a local
 * name) whose every address is public, and redirects not followed, so the answer can't lead somewhere else.
 * It throws when the address is refused. A 3xx answer is returned as it is: callers treat it as a failure.
 */
export function guardedFetch(deps: GuardDeps = {}): typeof fetch {
  const lookup = deps.lookup ?? resolveAll;

  return (async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(typeof input === "string" || input instanceof URL ? String(input) : input.url);
    if (url.protocol !== "https:" || sanitizeServerUrl(`https://${url.host}`) === "") {
      throw new Error(`${url.host || "this address"} is not allowed`);
    }

    let timer: ReturnType<typeof setTimeout> | undefined;
    const addresses = await Promise.race([
      lookup(url.hostname),
      new Promise<never>((_, reject) => {
        timer = setTimeout(() => reject(new Error(`${url.hostname} could not be looked up in time`)), LOOKUP_MS);
      }),
    ]).finally(() => clearTimeout(timer));

    if (addresses.length === 0 || !addresses.every(isPublicAddress)) {
      throw new Error(`${url.hostname} is not a public address`);
    }

    return (deps.fetchImpl ?? fetch)(input, { ...init, redirect: "manual" });
  }) as typeof fetch;
}

/** The guard with real DNS and the real network. */
export const publicFetch: typeof fetch = guardedFetch();

/** Read at most `max` characters of an answer, then stop listening: the other side decides how much it sends. */
export async function readCapped(response: Response, max: number): Promise<string> {
  if (!response.body) return "";
  const reader = response.body.getReader();
  const decoder = new TextDecoder();
  let text = "";
  try {
    while (text.length < max) {
      const { done, value } = await reader.read();
      if (done) break;
      text += decoder.decode(value, { stream: true });
    }
  } finally {
    reader.cancel().catch(() => undefined);
  }
  return text.slice(0, max);
}
