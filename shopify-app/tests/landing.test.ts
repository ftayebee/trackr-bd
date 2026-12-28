import { createElement } from "react";
import { renderToString } from "react-dom/server";
import { createRoutesStub } from "react-router";
import { describe, expect, it } from "vitest";

import Landing, { loader } from "../app/routes/_index/route";

async function page(): Promise<string> {
  const data = await loader({ request: new Request("https://shopify.trackr.bd/"), params: {}, context: {} } as never);
  const Stub = createRoutesStub([{ path: "/", Component: Landing, HydrateFallback: () => null }]);
  return renderToString(createElement(Stub, { initialEntries: ["/"], hydrationData: { loaderData: { "0": data } } }));
}

describe("the public landing page", () => {
  it("says what the app is", async () => {
    expect(await page()).toContain("Trackr BD for Shopify");
  });

  // Shopify App Store requirement 2.3.1: an app must not ask for a shop's myshopify.com address by hand.
  it("does not ask for a shop domain", async () => {
    const html = await page();
    expect(html).not.toContain("<form");
    expect(html).not.toContain('name="shop"');
    expect(html.toLowerCase()).not.toContain("myshopify.com");
  });

  it("still sends a request that names a shop on to the app", async () => {
    const request = new Request("https://shopify.trackr.bd/?shop=example.myshopify.com&host=abc");
    const thrown = await loader({ request, params: {}, context: {} } as never).catch((error: unknown) => error);
    expect((thrown as Response).status).toBe(302);
    expect((thrown as Response).headers.get("location")).toBe("/app?shop=example.myshopify.com&host=abc");
  });
});
