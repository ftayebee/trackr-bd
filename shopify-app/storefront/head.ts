// Inline head script of the theme app embed. Built into extensions/trackr-theme/snippets/trackr-head.liquid.
import { initHead } from "./lib/head-core";

try {
  initHead(window);
} catch {
  // Tracking must never break the shop's page.
}
