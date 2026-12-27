import { describe, expect, test } from "vitest";
import { guardedFetch, isPublicAddress, readCapped } from "../app/services/guarded-fetch.server";
import { forward } from "../app/services/forward.server";
import { loaderProblem } from "../app/services/loader-check.server";
import { DEFAULT_SETTINGS } from "../shared/settings";

function setup(addresses: string[] | Error, status = 200) {
  const calls: Array<{ url: string; init: RequestInit }> = [];
  const looked: string[] = [];
  const fetchLike = guardedFetch({
    fetchImpl: (async (url: any, init: any) => {
      calls.push({ url: String(url), init });
      return new Response(status === 204 ? null : "ok", { status, headers: status === 302 ? { location: "http://10.0.0.1/" } : {} });
    }) as typeof fetch,
    lookup: async (host) => {
      looked.push(host);
      if (addresses instanceof Error) throw addresses;
      return addresses;
    },
  });
  return { fetchLike, calls, looked };
}

describe("which addresses are on the public internet", () => {
  test("private, loopback, link-local and other special ranges are not", () => {
    for (const ip of [
      "127.0.0.1", "10.0.0.5", "172.16.0.1", "172.31.250.1", "192.168.1.1", "169.254.169.254", "100.64.0.1", "0.0.0.0",
      "198.18.0.1", "224.0.0.1", "255.255.255.255", "::1", "::", "fd00::1", "fe80::1", "::ffff:10.0.0.1", "::ffff:7f00:1", "not-an-ip", "",
    ]) {
      expect(isPublicAddress(ip), ip).toBe(false);
    }
  });

  test("ordinary addresses are", () => {
    for (const ip of ["201.18.200.226", "8.8.8.8", "172.32.0.1", "2606:4700::1111", "::ffff:8.8.8.8"]) {
      expect(isPublicAddress(ip), ip).toBe(true);
    }
  });
});

describe("requests to a merchant's server URL", () => {
  test("go out to a public host, without following redirects", async () => {
    const { fetchLike, calls, looked } = setup(["201.18.200.226"]);
    const response = await fetchLike("https://data.shop.com/gtm.js?id=GTM-A1", { method: "GET" });
    expect(response.status).toBe(200);
    expect(looked).toEqual(["data.shop.com"]);
    expect(calls).toHaveLength(1);
    expect(calls[0].init.redirect).toBe("manual");
    expect(calls[0].init.method).toBe("GET");
  });

  test("are refused when the host resolves to an address inside a network", async () => {
    for (const addresses of [["10.0.0.5"], ["172.31.250.1"], ["201.18.200.226", "127.0.0.1"], ["::1"], []]) {
      const { fetchLike, calls } = setup(addresses);
      await expect(fetchLike("https://data.shop.com/trackr/wp")).rejects.toThrow("not a public address");
      expect(calls).toHaveLength(0);
    }
  });

  test("are refused for plain http, an IP address or a local name, without looking anything up", async () => {
    for (const url of ["http://data.shop.com/", "https://127.0.0.1/", "https://localhost/", "https://trackr-api/", "https://data.shop.com:8443/", "nonsense"]) {
      const { fetchLike, calls, looked } = setup(["201.18.200.226"]);
      await expect(fetchLike(url), url).rejects.toThrow();
      expect(calls).toHaveLength(0);
      expect(looked).toEqual([]);
    }
  });

  test("are refused when the host can't be looked up", async () => {
    const { fetchLike, calls } = setup(new Error("ENOTFOUND"));
    await expect(fetchLike("https://nowhere.shop.com/")).rejects.toThrow();
    expect(calls).toHaveLength(0);
  });

  test("a redirect is handed back as it is, for the caller to treat as a failure", async () => {
    const { fetchLike } = setup(["201.18.200.226"], 302);
    expect((await fetchLike("https://data.shop.com/")).status).toBe(302);
  });
});

describe("callers behind the guard", () => {
  const s = { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" };

  test("the loader check reports a redirect as not loading", async () => {
    const { fetchLike } = setup(["201.18.200.226"], 302);
    expect(await loaderProblem(s, fetchLike)).toContain("answered with HTTP 302");
  });

  test("the loader check reports a refused address as a failed check", async () => {
    const { fetchLike } = setup(["10.0.0.5"]);
    expect(await loaderProblem(s, fetchLike)).toContain("Could not check whether GTM loads from https://data.shop.com/gtm.js?id=GTM-ABC123");
  });

  test("a webhook to a redirecting or refused address is not delivered", async () => {
    expect(await forward("https://data.shop.com/trackr/wp", {}, { serverOnly: false }, setup(["201.18.200.226"], 302).fetchLike)).toBe(false);
    expect(await forward("https://data.shop.com/trackr/wp", {}, { serverOnly: false }, setup(["10.0.0.5"]).fetchLike)).toBe(false);
    expect(await forward("https://data.shop.com/trackr/wp", {}, { serverOnly: false }, setup(["201.18.200.226"], 204).fetchLike)).toBe(true);
  });
});

describe("reading an answer of unknown size", () => {
  function endless(chunk: string) {
    let pulled = 0;
    const stream = new ReadableStream<Uint8Array>({
      pull(controller) {
        pulled++;
        controller.enqueue(new TextEncoder().encode(chunk));
      },
    });
    return { response: new Response(stream), pulled: () => pulled };
  }

  test("stops at the limit", async () => {
    const { response, pulled } = endless("x".repeat(1000));
    const text = await readCapped(response, 5000);
    expect(text.length).toBe(5000);
    expect(pulled()).toBeLessThan(20);
  });

  test("a short answer is read whole, and one without a body is empty", async () => {
    expect(await readCapped(new Response("/* GTM-ABC123 */"), 5000)).toBe("/* GTM-ABC123 */");
    expect(await readCapped(new Response(null, { status: 204 }), 5000)).toBe("");
  });
});
