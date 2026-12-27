import { describe, expect, test } from "vitest";
import { loaderProblem } from "../app/services/loader-check.server";
import { DEFAULT_SETTINGS, type Settings } from "../shared/settings";

const s: Settings = { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" };

function fakeFetch(status: number, body: string, seen: string[] = []): typeof fetch {
  return (async (url: any) => {
    seen.push(String(url));
    return new Response(body, { status });
  }) as typeof fetch;
}

describe("checking that GTM loads from the server URL", () => {
  test("the loader a visitor's browser would ask for is fetched", async () => {
    const seen: string[] = [];
    expect(await loaderProblem(s, fakeFetch(200, "/* GTM-ABC123 */ var x;", seen))).toBe("");
    expect(seen).toEqual(["https://data.shop.com/gtm.js?id=GTM-ABC123"]);
  });

  test("with a serving path, that path is fetched", async () => {
    const seen: string[] = [];
    await loaderProblem({ ...s, servingPath: "/abc123" }, fakeFetch(200, "GTM-ABC123", seen));
    expect(seen).toEqual(["https://data.shop.com/abc123/"]);
  });

  test("nothing is checked without an ID or a server URL, or with GTM off", async () => {
    const seen: string[] = [];
    const f = fakeFetch(500, "", seen);
    expect(await loaderProblem({ ...s, gtmId: "" }, f)).toBe("");
    expect(await loaderProblem({ ...s, serverUrl: "" }, f)).toBe("");
    expect(await loaderProblem({ ...s, placement: "disable" }, f)).toBe("");
    expect(seen).toHaveLength(0);
  });

  test("an error status explains what to check", async () => {
    expect(await loaderProblem(s, fakeFetch(400, ""))).toBe(
      "GTM does not load: https://data.shop.com/gtm.js?id=GTM-ABC123 answered with HTTP 400. In your server container, open the web container client and check that it allows this GTM ID. If it shows a Tag serving path, enter that path here.",
    );
  });

  test("an answer that is not this container", async () => {
    expect(await loaderProblem(s, fakeFetch(200, "<html>hello</html>"))).toBe(
      "https://data.shop.com/gtm.js?id=GTM-ABC123 answered, but not with the container GTM-ABC123. Check the Tag serving path and the GTM ID.",
    );
  });

  test("a network failure is reported, not thrown", async () => {
    const failing = (async () => {
      throw new Error("timeout");
    }) as unknown as typeof fetch;
    expect(await loaderProblem(s, failing)).toBe(
      "Could not check whether GTM loads from https://data.shop.com/gtm.js?id=GTM-ABC123: timeout",
    );
  });
});
