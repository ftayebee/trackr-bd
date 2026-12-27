import { describe, expect, test } from "vitest";
import { forward } from "../app/services/forward.server";

interface Seen {
  url: string;
  method?: string;
  headers: Record<string, string>;
  body: string;
  signal?: AbortSignal | null;
}

function fakeFetch(status: number, seen: Seen[] = []): typeof fetch {
  return (async (url: any, init: any) => {
    seen.push({ url: String(url), method: init?.method, headers: init?.headers, body: init?.body, signal: init?.signal });
    return new Response(status === 204 ? null : "{}", { status });
  }) as typeof fetch;
}

const url = "https://data.shop.com/trackr/wp";

describe("sending a webhook to the server container", () => {
  test("a JSON POST with the plugin's headers", async () => {
    const seen: Seen[] = [];
    expect(await forward(url, { event: "purchase" }, { serverOnly: false }, fakeFetch(200, seen))).toBe(true);
    expect(seen).toHaveLength(1);
    expect(seen[0].url).toBe(url);
    expect(seen[0].method).toBe("POST");
    expect(seen[0].body).toBe('{"event":"purchase"}');
    expect(seen[0].headers["content-type"]).toBe("application/json");
    expect(seen[0].headers["cache-control"]).toBe("no-cache");
    expect(seen[0].headers["x-trackr-plugin-version"]).toBe("shopify-1.0.0");
    expect(seen[0].headers["x-trackr-server-purchase"]).toBeUndefined();
    expect(seen[0].signal).toBeInstanceOf(AbortSignal);
  });

  test("a server-only purchase is marked for the Purchases chart", async () => {
    const seen: Seen[] = [];
    await forward(url, {}, { serverOnly: true }, fakeFetch(200, seen));
    expect(seen[0].headers["x-trackr-server-purchase"]).toBe("1");
  });

  test("any 2xx is a delivery; anything else is not", async () => {
    expect(await forward(url, {}, { serverOnly: false }, fakeFetch(204))).toBe(true);
    expect(await forward(url, {}, { serverOnly: false }, fakeFetch(400))).toBe(false);
    expect(await forward(url, {}, { serverOnly: false }, fakeFetch(500))).toBe(false);
  });

  test("a network failure is not a delivery and does not throw", async () => {
    const failing = (async () => {
      throw new Error("connect ECONNREFUSED");
    }) as unknown as typeof fetch;
    expect(await forward(url, {}, { serverOnly: false }, failing)).toBe(false);
  });
});
