// A storefront page in jsdom, as the theme embed and head script leave it, with a fake network.
import { JSDOM } from "jsdom";
import { DEFAULT_SETTINGS, publicConfig, type PublicConfig } from "../../shared/settings";
import type { CartData, CartLine, PageData } from "../../storefront/types";

export const baseConfig: PublicConfig = publicConfig(
  { ...DEFAULT_SETTINGS, gtmId: "GTM-ABC123", serverUrl: "https://data.shop.com" },
  "BD",
);

export function line(variantId: number, quantity = 1, price = 119000, extra: Partial<CartLine> = {}): CartLine {
  return {
    variant_id: variantId,
    product_id: Math.floor(variantId / 10),
    sku: `SKU-${variantId}`,
    product_title: `Product ${Math.floor(variantId / 10)}`,
    variant_title: "M",
    vendor: "Trackr Test",
    product_type: "Clothing",
    quantity,
    final_price: price,
    ...extra,
  };
}

export function cart(token: string | null, items: CartLine[] = []): CartData {
  return {
    token,
    currency: "BDT",
    total_price: items.reduce((sum, l) => sum + l.final_price * l.quantity, 0),
    item_count: items.reduce((sum, l) => sum + l.quantity, 0),
    items,
  };
}

export interface Shop {
  win: Window;
  /** What /cart.js answers with. Change it, then make a cart request. */
  server: { cart: CartData };
  requests: Array<{ url: string; method: string; body?: string }>;
  /** The options of each request, in order. */
  inits: any[];
  events: (name?: string) => any[];
}

export function shop(opts: {
  url?: string;
  config?: Partial<PublicConfig>;
  page?: Partial<PageData>;
  body?: string;
  cookie?: string[];
  local?: Record<string, string>;
  session?: Record<string, string>;
} = {}): Shop {
  const page: PageData = {
    template: "index",
    root: "/",
    currency: "BDT",
    loggedIn: false,
    cart: cart("tok1"),
    ...opts.page,
  };
  const dom = new JSDOM(`<!doctype html><html><head></head><body>${opts.body ?? ""}</body></html>`, {
    url: opts.url ?? "https://shop.test/",
  });
  const win = dom.window as unknown as Window;
  for (const [key, value] of Object.entries(opts.local ?? {})) win.localStorage.setItem(key, value);
  for (const [key, value] of Object.entries(opts.session ?? {})) win.sessionStorage.setItem(key, value);
  for (const c of opts.cookie ?? []) win.document.cookie = c;

  const server = { cart: page.cart };
  const requests: Shop["requests"] = [];
  const inits: any[] = [];
  (win as any).fetch = async (input: any, init: any = {}) => {
    const url = typeof input === "string" ? input : (input.url ?? String(input));
    requests.push({ url, method: (init.method ?? "GET").toUpperCase(), body: init.body });
    inits.push(init);
    return { ok: true, status: 200, json: async () => (/cart\.js/.test(url) ? server.cart : {}) };
  };

  win.dataLayer = [];
  win.__trackr = { config: { ...baseConfig, ...opts.config }, page };

  return {
    win,
    server,
    requests,
    inits,
    events: (name) => (win.dataLayer as any[]).filter((e) => e && e.event !== undefined && (!name || e.event === name)),
  };
}

export const wait = (ms = 260) => new Promise((resolve) => setTimeout(resolve, ms));

/** The stored cart snapshot the events script keeps between pages. */
export function snapshot(c: CartData): string {
  return JSON.stringify({ token: c.token, items: c.items });
}
