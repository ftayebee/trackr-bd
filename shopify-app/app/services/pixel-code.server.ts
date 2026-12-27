import { createHash } from "node:crypto";
import { PIXEL_BODY } from "../generated/pixel-body";
import type { PublicConfig } from "../../shared/settings";

/** The custom pixel code for a shop: its settings, then the pixel. Pasted by the merchant, so it is one script. */
export function pixelCode(config: PublicConfig): string {
  // Escaped so no setting can close a script element or end the line early, wherever the code ends up.
  const json = JSON.stringify(config)
    .replace(/</g, "\\u003c")
    .replace(/>/g, "\\u003e")
    .replace(/\u2028/g, "\\u2028")
    .replace(/\u2029/g, "\\u2029");
  return `(function(){var __TRACKR_CONFIG__=${json};${PIXEL_BODY}})();`;
}

/** A short fingerprint of the code, kept when the merchant says they pasted it, to tell when it has gone stale. */
export function pixelHash(code: string): string {
  return createHash("sha256").update(code).digest("hex").slice(0, 16);
}
