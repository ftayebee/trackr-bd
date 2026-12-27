// The body of the custom pixel the merchant pastes into Shopify (Settings > Customer events). The admin puts the
// shop's settings in front of it as __TRACKR_CONFIG__. Built into app/generated/pixel-body.ts.
import type { PublicConfig } from "../shared/settings";
import { registerPixel, type PixelApi } from "./pixel-core";

// Globals of Shopify's custom pixel sandbox.
declare const analytics: PixelApi["analytics"];
declare const browser: PixelApi["browser"];
declare const init: unknown;
declare const __TRACKR_CONFIG__: PublicConfig;

try {
  registerPixel({ analytics, browser, init: typeof init === "undefined" ? undefined : init }, __TRACKR_CONFIG__, window);
} catch {
  // Tracking must never break the checkout.
}
