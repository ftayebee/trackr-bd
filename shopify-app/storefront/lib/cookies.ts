import { COOKIE_ATTRIBUTE, cookieFingerprint, pickCookies } from "../../shared/cookies";
import type { Ctx } from "./push";
import { read, write } from "./storage";

const MARK = "trackr_ck";

function allCookies(doc: Document): Record<string, string> {
  const out: Record<string, string> = {};
  for (const part of (doc.cookie || "").split(";")) {
    const cut = part.indexOf("=");
    if (cut === -1) continue;
    const name = part.slice(0, cut).trim();
    let value = part.slice(cut + 1).trim();
    try {
      value = decodeURIComponent(value);
    } catch {
      // Keep the raw value.
    }
    if (name) out[name] = value;
  }
  return out;
}

export function rootPath(root: string): string {
  const r = root || "/";
  return r.charAt(r.length - 1) === "/" ? r : r + "/";
}

/**
 * Write the shopper's tracking cookies (click IDs, _fbp, _ga…) into a private attribute of the cart, so the
 * order webhook can carry them to the server container. Only when there is a cart to write to, and only when
 * they changed since the last write to this cart that the shop accepted. A write that fails, or that the shopper
 * leaves the page before the end of, is made again on the next page.
 */
export function syncCookies(ctx: Ctx, request: typeof fetch): void {
  if (!ctx.config.cookies || !ctx.cart.items.length) return;

  const picked = pickCookies(allCookies(ctx.win.document));
  if (!Object.keys(picked).length) return;

  const mark = String(ctx.cart.token || "").split("?")[0] + "|" + cookieFingerprint(picked);
  if (ctx.cookieWrite === mark || read(ctx.win, "localStorage", MARK) === mark) return;
  ctx.cookieWrite = mark;

  const done = (accepted: boolean) => {
    if (ctx.cookieWrite === mark) ctx.cookieWrite = undefined;
    if (accepted) write(ctx.win, "localStorage", MARK, mark);
  };
  try {
    request(rootPath(ctx.page.root) + "cart/update.js", {
      method: "POST",
      credentials: "same-origin",
      // The shopper may be on the way to the next page: the browser finishes the request anyway.
      keepalive: true,
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({ attributes: { [COOKIE_ATTRIBUTE]: JSON.stringify(picked) } }),
    }).then(
      (response) => done(!!response.ok),
      () => done(false),
    );
  } catch {
    done(false);
  }
}
