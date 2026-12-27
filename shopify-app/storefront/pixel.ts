// The body of the custom pixel the merchant pastes into Shopify (Settings > Customer events). The admin puts the
// shop's settings in front of it as __TRACKR_CONFIG__. Built into app/generated/pixel-body.ts.
import type { PublicConfig } from "../shared/settings";
import { pixelHandlers, type PixelApi } from "./pixel-core";

// Globals of Shopify's custom pixel sandbox.
declare const analytics: PixelApi["analytics"];
declare const browser: PixelApi["browser"];
declare const __TRACKR_CONFIG__: PublicConfig;

try {
  const on = pixelHandlers({ browser }, __TRACKR_CONFIG__, window);
  // Each subscription is a call on Shopify's own analytics, with the event's name written out and the handler
  // written in place as a function. Shopify's pixel editor reads the code for exactly that, and otherwise warns
  // the merchant that the pixel is "not subscribed to any events".
  const started = on.checkout_started;
  const completed = on.checkout_completed;
  if (started) analytics.subscribe("checkout_started", (event) => started(event));
  if (completed) analytics.subscribe("checkout_completed", (event) => completed(event));
} catch {
  // Tracking must never break the checkout.
}
