import type { Loader } from "../../shared/loader";

/**
 * Start Google Tag Manager: the standard snippet, loading the container from the shop's own tracking subdomain.
 * Does nothing when the container is already running or another script on the page already loads it.
 * Returns whether it added the script.
 */
export function loadGtm(win: Window, loader: Loader, id: string, opt: { ownFrame?: boolean } = {}): boolean {
  const doc = win.document;
  const url = loader.base + (loader.appendId ? id : "");

  const running = (win as unknown as { google_tag_manager?: Record<string, unknown> }).google_tag_manager;
  if (running && running[id]) return false;

  const scripts = doc.scripts;
  for (let n = 0; n < scripts.length; n++) {
    const script = scripts[n];
    if (script.type && !/javascript/.test(script.type)) continue;
    if (script.src) {
      if (script.src.indexOf("id=" + id) > -1 || script.src === url) return false;
    } else if (!opt.ownFrame && script.text.indexOf("gtm.start") > -1 && script.text.indexOf(id) > -1) {
      // Not in the checkout pixel's frame: there the only inline script is the pixel's own code, ID and all.
      return false;
    }
  }

  const dataLayer = (win.dataLayer = win.dataLayer || []);
  dataLayer.push({ "gtm.start": new Date().getTime(), event: "gtm.js" });

  const tag = doc.createElement("script");
  tag.async = true;
  tag.src = url;
  const first = doc.getElementsByTagName("script")[0];
  if (first && first.parentNode) {
    first.parentNode.insertBefore(tag, first);
  } else {
    (doc.head || doc.documentElement).appendChild(tag);
  }
  return true;
}
