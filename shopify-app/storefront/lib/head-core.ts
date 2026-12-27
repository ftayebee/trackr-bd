import type { PublicConfig } from "../../shared/settings";
import type { PageData } from "../types";
import { loadGtm } from "./gtm";

interface ShopifyGlobal {
  loadFeatures?: (features: Array<{ name: string; version: string }>, done: (error?: unknown) => void) => void;
  customerPrivacy?: { analyticsProcessingAllowed?: () => boolean; marketingAllowed?: () => boolean };
}

function readJson<T>(doc: Document, id: string): T | null {
  const element = doc.getElementById(id);
  if (!element) return null;
  try {
    const value: unknown = JSON.parse(element.textContent || "");
    return value && typeof value === "object" ? (value as T) : null;
  } catch {
    return null;
  }
}

/**
 * Call `start` once the visitor has allowed analytics or advertising. Two signals are understood: Google consent
 * mode commands in the dataLayer (what cookie banners push), and Shopify's own cookie banner. When a banner
 * speaks consent mode it has the only say, so Shopify's "allowed where no consent is required" can't override it.
 */
function waitForConsent(win: Window, start: () => void): void {
  const doc = win.document;
  const dataLayer = win.dataLayer;
  const state: { ad_storage?: string; analytics_storage?: string; seen?: boolean } = {};
  let started = false;

  const go = () => {
    if (started) return;
    started = true;
    start();
  };

  const read = (entry: unknown) => {
    const e = entry as { [index: number]: unknown } | null;
    const consent = e && e[0] === "consent" && (e[1] === "default" || e[1] === "update") && e[2];
    if (consent && typeof consent === "object") {
      const c = consent as { ad_storage?: string; analytics_storage?: string };
      state.seen = true;
      if (c.ad_storage) state.ad_storage = c.ad_storage;
      if (c.analytics_storage) state.analytics_storage = c.analytics_storage;
    }
  };

  const check = () => {
    if (state.ad_storage === "granted" || state.analytics_storage === "granted") go();
  };

  for (let i = 0; i < dataLayer.length; i++) read(dataLayer[i]);

  const push = dataLayer.push;
  dataLayer.push = function (...entries: unknown[]) {
    const result = push.apply(dataLayer, entries);
    if (!started) {
      for (let i = 0; i < entries.length; i++) read(entries[i]);
      check();
    }
    return result;
  };
  check();

  const shopifyAllows = () => {
    if (state.seen) return;
    try {
      const privacy = (win as unknown as { Shopify?: ShopifyGlobal }).Shopify?.customerPrivacy;
      if (privacy && (privacy.analyticsProcessingAllowed?.() || privacy.marketingAllowed?.())) go();
    } catch {
      // No answer from Shopify's privacy API: keep waiting.
    }
  };

  /** Ask Shopify for its privacy API. False when Shopify's own script has not arrived yet. */
  const askShopify = (): boolean => {
    try {
      const shopify = (win as unknown as { Shopify?: ShopifyGlobal }).Shopify;
      if (!shopify || typeof shopify.loadFeatures !== "function") return false;
      shopify.loadFeatures([{ name: "consent-tracking-api", version: "1.0" }], (error) => {
        if (!error) shopifyAllows();
      });
      return true;
    } catch {
      return false;
    }
  };

  // This script runs in the head, possibly before Shopify's. Without a second look, a visitor who accepted on
  // an earlier visit would never be recognised: Shopify's banner does not appear again to announce it.
  let asked = askShopify();
  const askAgain = () => {
    if (!asked && !started) asked = askShopify();
  };
  doc.addEventListener("DOMContentLoaded", askAgain);
  win.addEventListener("load", askAgain);

  doc.addEventListener("visitorConsentCollected", shopifyAllows);
}

/**
 * Runs inline in the page head, before anything else of ours: reads the settings and page data the theme embed
 * printed, pushes the login state, and starts GTM (at once, or when the visitor consents).
 */
export function initHead(win: Window): void {
  if (win.__trackr) return;

  const doc = win.document;
  const config = readJson<PublicConfig>(doc, "trackr-config");
  const page = readJson<PageData>(doc, "trackr-page");
  if (!config || !page || !config.loader) return;

  win.__trackr = { config, page };

  const dataLayer = (win.dataLayer = win.dataLayer || []);
  dataLayer.push({ login_state: page.loggedIn ? "logged-in" : "logged-out" });

  if (config.placement === "disable" || !config.gtmId) return;

  const start = () => {
    loadGtm(win, config.loader, config.gtmId);
  };

  if (config.placement === "consent") {
    waitForConsent(win, start);
  } else {
    start();
  }
}
