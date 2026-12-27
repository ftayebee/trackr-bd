import { JSDOM } from "jsdom";
import { describe, expect, test } from "vitest";
import { initHead } from "../storefront/lib/head-core";
import { DEFAULT_SETTINGS, publicConfig, type PublicConfig } from "../shared/settings";

const base: PublicConfig = publicConfig(
  { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" },
  "BD",
);

function dom(config: Partial<PublicConfig> | string = {}, page: object | string = { loggedIn: false }, extraHead = "") {
  const c = typeof config === "string" ? config : JSON.stringify({ ...base, ...config });
  const p = typeof page === "string" ? page : JSON.stringify(page);
  const d = new JSDOM(
    `<!doctype html><html><head>${extraHead}<script id="trackr-config" type="application/json">${c}</script>` +
      `<script id="trackr-page" type="application/json">${p}</script></head><body></body></html>`,
    { url: "https://shop.test/" },
  );
  return d.window as unknown as Window & { Shopify?: any };
}

function gtmScripts(win: Window): HTMLScriptElement[] {
  return Array.from(win.document.scripts).filter((s) => s.src !== "");
}

describe("the head script", () => {
  test("says whether the visitor is logged in, first thing", () => {
    const out = dom();
    initHead(out);
    expect(out.dataLayer[0]).toEqual({ login_state: "logged-out" });
    const loggedIn = dom({}, { loggedIn: true });
    initHead(loggedIn);
    expect(loggedIn.dataLayer[0]).toEqual({ login_state: "logged-in" });
  });

  test("keeps the settings and page data for the events script", () => {
    const win = dom({}, { loggedIn: false, template: "product" });
    initHead(win);
    expect(win.__trackr!.config.gtmId).toBe("GTM-ABC123");
    expect(win.__trackr!.page.template).toBe("product");
  });

  test("loads GTM from the server URL, async", () => {
    const win = dom();
    initHead(win);
    const scripts = gtmScripts(win);
    expect(scripts).toHaveLength(1);
    expect(scripts[0].src).toBe("https://data.shop.com/gtm.js?id=GTM-ABC123");
    expect(scripts[0].async).toBe(true);
    expect(win.dataLayer[1]).toMatchObject({ event: "gtm.js" });
    expect(typeof (win.dataLayer[1] as any)["gtm.start"]).toBe("number");
  });

  test("with a tag serving path the container ID is not in the address", () => {
    const win = dom({ loader: { base: "https://data.shop.com/abc123/", appendId: false } });
    initHead(win);
    expect(gtmScripts(win)[0].src).toBe("https://data.shop.com/abc123/");
  });

  test("with GTM switched off only the login state is pushed", () => {
    const win = dom({ placement: "disable" });
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);
    expect(win.dataLayer).toEqual([{ login_state: "logged-out" }]);
  });

  test("without a container ID nothing is loaded", () => {
    const win = dom({ gtmId: "" });
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);
  });

  test("a container the theme already loads is not loaded twice", () => {
    const viaSrc = dom({}, { loggedIn: false }, '<script src="https://www.googletagmanager.com/gtm.js?id=GTM-ABC123"></script>');
    initHead(viaSrc);
    expect(gtmScripts(viaSrc)).toHaveLength(1);
    expect(viaSrc.dataLayer).toHaveLength(1);

    const viaSnippet = dom({}, { loggedIn: false }, "<script>w.push({'gtm.start':1});load('GTM-ABC123')</script>");
    initHead(viaSnippet);
    expect(gtmScripts(viaSnippet)).toHaveLength(0);

    const running = dom();
    (running as any).google_tag_manager = { "GTM-ABC123": {} };
    initHead(running);
    expect(gtmScripts(running)).toHaveLength(0);
  });

  test("another container on the page does not stop ours", () => {
    const win = dom({}, { loggedIn: false }, '<script src="https://www.googletagmanager.com/gtm.js?id=GTM-OTHER1"></script>');
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(2);
  });

  test("running twice does nothing the second time", () => {
    const win = dom();
    initHead(win);
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(1);
    expect(win.dataLayer.filter((e: any) => e.login_state)).toHaveLength(1);
  });

  test("broken settings or page data: no error, nothing loaded", () => {
    for (const win of [dom("{oops"), dom({}, "{oops"), dom("null")]) {
      expect(() => initHead(win)).not.toThrow();
      expect(gtmScripts(win)).toHaveLength(0);
    }
    const empty = new JSDOM("<!doctype html><html><head></head></html>").window as unknown as Window;
    expect(() => initHead(empty)).not.toThrow();
  });
});

describe("loading GTM with consent", () => {
  const consent = { placement: "consent" as const };

  test("nothing loads until consent is granted through consent mode", () => {
    const win = dom(consent);
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);
    (win.dataLayer as any[]).push(["consent", "default", { ad_storage: "denied", analytics_storage: "denied" }]);
    expect(gtmScripts(win)).toHaveLength(0);
    (win.dataLayer as any[]).push(["consent", "update", { analytics_storage: "granted" }]);
    expect(gtmScripts(win)).toHaveLength(1);
    (win.dataLayer as any[]).push(["consent", "update", { ad_storage: "granted" }]);
    expect(gtmScripts(win)).toHaveLength(1);
  });

  test("consent already granted before the script runs loads GTM at once", () => {
    const win = dom(consent);
    win.dataLayer = [["consent", "default", { ad_storage: "granted" }]];
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(1);
  });

  test("consent denied before the script runs keeps GTM out", () => {
    const win = dom(consent);
    win.dataLayer = [["consent", "default", { ad_storage: "denied", analytics_storage: "denied" }]];
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);
  });

  test("a later denial after a grant is the latest word", () => {
    const win = dom(consent);
    win.dataLayer = [
      ["consent", "default", { analytics_storage: "granted" }],
      ["consent", "update", { analytics_storage: "denied" }],
    ];
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);
  });

  test("Shopify's cookie banner allowing analytics or marketing loads GTM", () => {
    const win = dom(consent);
    win.Shopify = {
      loadFeatures: (_features: unknown, done: (error?: unknown) => void) => done(),
      customerPrivacy: { analyticsProcessingAllowed: () => false, marketingAllowed: () => true },
    };
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(1);
  });

  test("Shopify's banner not allowing either keeps GTM out until the visitor accepts", () => {
    const win = dom(consent);
    let allowed = false;
    win.Shopify = {
      loadFeatures: (_features: unknown, done: (error?: unknown) => void) => done(),
      customerPrivacy: { analyticsProcessingAllowed: () => allowed, marketingAllowed: () => false },
    };
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);
    allowed = true;
    win.document.dispatchEvent(new (win as any).CustomEvent("visitorConsentCollected", { detail: { analyticsAllowed: true } }));
    expect(gtmScripts(win)).toHaveLength(1);
  });

  test("when a consent tool speaks consent mode, Shopify's 'allowed by default' does not override its denial", () => {
    const win = dom(consent);
    win.dataLayer = [["consent", "default", { ad_storage: "denied", analytics_storage: "denied" }]];
    win.Shopify = {
      loadFeatures: (_features: unknown, done: (error?: unknown) => void) => done(),
      customerPrivacy: { analyticsProcessingAllowed: () => true, marketingAllowed: () => true },
    };
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);
  });

  test("Shopify's privacy API arriving after the head script is asked once the page has been read", () => {
    const win = dom(consent);
    initHead(win);
    expect(gtmScripts(win)).toHaveLength(0);

    let asked = 0;
    win.Shopify = {
      loadFeatures: (_features: unknown, done: (error?: unknown) => void) => {
        asked++;
        done();
      },
      customerPrivacy: { analyticsProcessingAllowed: () => true, marketingAllowed: () => false },
    };
    win.document.dispatchEvent(new (win as any).Event("DOMContentLoaded"));
    expect(gtmScripts(win)).toHaveLength(1);
    win.dispatchEvent(new (win as any).Event("load"));
    expect(asked).toBe(1);
  });

  test("Shopify's privacy API arriving only with the last scripts is still asked", () => {
    const win = dom(consent);
    initHead(win);
    win.document.dispatchEvent(new (win as any).Event("DOMContentLoaded"));
    win.Shopify = {
      loadFeatures: (_features: unknown, done: (error?: unknown) => void) => done(),
      customerPrivacy: { analyticsProcessingAllowed: () => false, marketingAllowed: () => true },
    };
    win.dispatchEvent(new (win as any).Event("load"));
    expect(gtmScripts(win)).toHaveLength(1);
  });

  test("a failing Shopify privacy API is not an error", () => {
    const win = dom(consent);
    win.Shopify = {
      loadFeatures: () => {
        throw new Error("nope");
      },
    };
    expect(() => initHead(win)).not.toThrow();
    expect(gtmScripts(win)).toHaveLength(0);
  });
});
