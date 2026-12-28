import { createElement } from "react";
import { renderToString } from "react-dom/server";
import { createRoutesStub } from "react-router";
import { describe, expect, it } from "vitest";

import * as route from "../app/routes/_index/route";

const Landing = route.default;
const { loader } = route;

async function page(): Promise<string> {
  const data = await loader({ request: new Request("https://shopify.trackr.bd/"), params: {}, context: {} } as never);
  const Stub = createRoutesStub([{ path: "/", Component: Landing, HydrateFallback: () => null }]);
  return renderToString(createElement(Stub, { initialEntries: ["/"], hydrationData: { loaderData: { "0": data } } }));
}

/** Every address the page links to. */
function links(html: string): string[] {
  return [...html.matchAll(/<a\b[^>]*\bhref="([^"]*)"/g)].map((found) => found[1]);
}

describe("the public landing page", () => {
  it("says what the app is", async () => {
    expect(await page()).toContain("Trackr BD for Shopify");
  });

  // Shopify App Store requirement 2.3.1: an app must not ask for a shop's myshopify.com address by hand.
  it("does not ask for a shop domain", async () => {
    const html = await page();
    expect(html).not.toContain("<form");
    expect(html).not.toContain("<input");
    expect(html).not.toContain('name="shop"');
    expect(html.toLowerCase()).not.toContain("myshopify.com");
  });

  it("still sends a request that names a shop on to the app", async () => {
    const request = new Request("https://shopify.trackr.bd/?shop=example.myshopify.com&host=abc");
    const thrown = await loader({ request, params: {}, context: {} } as never).catch((error: unknown) => error);
    expect((thrown as Response).status).toBe(302);
    expect((thrown as Response).headers.get("location")).toBe("/app?shop=example.myshopify.com&host=abc");
  });

  it("shows the Trackr BD logo with a text alternative", async () => {
    expect(await page()).toMatch(/<img\b[^>]*\bsrc="\/trackr-bd-logo\.png"[^>]*\balt="Trackr BD"/);
  });

  it("links to the privacy policy, the terms and support", async () => {
    const found = links(await page());
    expect(found).toContain("https://trackr.bd/privacy");
    expect(found).toContain("https://trackr.bd/terms");
    expect(found).toContain("mailto:support@trackr.bd");
  });

  it("offers a way to get a Trackr BD account and to read the setup guide", async () => {
    const found = links(await page());
    expect(found).toContain("https://trackr.bd/register");
    expect(found).toContain("https://trackr.bd/docs");
  });

  it("links only to Trackr BD's own pages", async () => {
    for (const href of links(await page())) {
      expect(href).toMatch(/^(https:\/\/trackr\.bd(\/|$)|mailto:support@trackr\.bd$|#)/);
    }
  });

  it("tells a merchant who has the app where to open it", async () => {
    expect(await page()).toContain("Apps menu of your Shopify admin");
  });

  it("walks through the four setup steps in order", async () => {
    const html = await page();
    const steps = ["Install the app", "Connect your container", "Switch on the app embed", "Add the checkout pixel"];
    const at = steps.map((step) => html.indexOf(step));
    expect(at.every((index) => index >= 0)).toBe(true);
    expect([...at].sort((a, b) => a - b)).toEqual(at);
  });

  // The same rules as the store listing: no guarantees, no "best" or "only".
  it("makes no promise it cannot keep", async () => {
    const text = (await page()).replace(/<[^>]+>/g, " ").toLowerCase();
    for (const claim of ["never missed", "guarantee", "100%", "the best", "the only"]) {
      expect(text).not.toContain(claim);
    }
  });

  it("names the page for browser tabs and search results", () => {
    const tags = (route as unknown as { meta?: () => Array<Record<string, string>> }).meta?.() ?? [];
    expect(tags).toContainEqual({ title: "Trackr BD for Shopify: server-side tracking" });
    expect(tags.find((tag) => tag.name === "description")?.content).toMatch(/server-side/i);
  });
});
