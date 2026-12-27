import { describe, expect, test } from "vitest";
import { connect } from "../app/services/connect.server";

const container = {
  public_id: "ztiy0qna",
  name: "Boighar",
  status: "running",
  region: "Asia",
  plan: "pro",
  builtin_url: "https://ztiy0qna.trackr.bd",
  server_url: "https://data.shop.com/",
  custom_domains: ["data.shop.com"],
};

function fakeFetch(status: number, body: unknown, seen: Array<{ url: string; init: any }> = []): typeof fetch {
  return (async (url: any, init: any) => {
    seen.push({ url: String(url), init });
    return new Response(typeof body === "string" ? body : JSON.stringify(body), { status });
  }) as typeof fetch;
}

describe("connecting with a container API key", () => {
  test("the key is sent as a Bearer token and the container comes back", async () => {
    const seen: Array<{ url: string; init: any }> = [];
    const result = await connect("  trk_live_abcdef9f3a  ", fakeFetch(200, container, seen));
    expect(seen[0].url).toBe("https://api.trackr.bd/api/v1/plugin/container");
    expect(seen[0].init.headers.Authorization).toBe("Bearer trk_live_abcdef9f3a");
    expect(seen[0].init.headers.Accept).toBe("application/json");
    expect(result).toEqual({
      ok: true,
      container: { public_id: "ztiy0qna", name: "Boighar", status: "running", region: "Asia", server_url: "https://data.shop.com" },
      keyLast4: "9f3a",
    });
  });

  test("the key itself is never in the result", async () => {
    const result = await connect("trk_live_abcdef9f3a", fakeFetch(200, container));
    expect(JSON.stringify(result)).not.toContain("trk_live_abcdef");
  });

  test("an empty key asks for one, without calling Trackr BD", async () => {
    const seen: any[] = [];
    expect(await connect("   ", fakeFetch(200, container, seen))).toEqual({ ok: false, message: "Paste your container API key first." });
    expect(seen).toHaveLength(0);
  });

  test("a key Trackr BD refuses", async () => {
    expect(await connect("bad", fakeFetch(401, { message: "Unauthenticated." }))).toEqual({
      ok: false,
      message: "That API key wasn't accepted. Copy it again from your container page in Trackr BD.",
    });
  });

  test("any other answer is reported with its code", async () => {
    expect(await connect("k", fakeFetch(500, "oops"))).toEqual({
      ok: false,
      message: "Trackr BD answered with an error (500). Try again in a minute.",
    });
    expect(await connect("k", fakeFetch(429, {}))).toMatchObject({ ok: false });
  });

  test("an answer without a usable server URL is an error", async () => {
    for (const body of [{ ...container, server_url: "http://data.shop.com" }, { name: "x" }, "not json", []]) {
      expect(await connect("k", fakeFetch(200, body))).toEqual({
        ok: false,
        message: "Trackr BD answered with an error (200). Try again in a minute.",
      });
    }
  });

  test("a network failure is reported, not thrown", async () => {
    const failing = (async () => {
      throw new Error("getaddrinfo ENOTFOUND api.trackr.bd");
    }) as unknown as typeof fetch;
    expect(await connect("k", failing)).toEqual({
      ok: false,
      message: "Couldn't reach Trackr BD: getaddrinfo ENOTFOUND api.trackr.bd",
    });
  });
});
