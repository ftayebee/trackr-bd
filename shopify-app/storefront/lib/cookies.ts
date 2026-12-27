import { COOKIE_ATTRIBUTE, pickCookies } from "../../shared/cookies";
import type { Ctx } from "./push";
import { read, remove, write } from "./storage";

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
 * they changed since the last write to this cart.
 */
export function syncCookies(ctx: Ctx, request: typeof fetch): void {
  if (!ctx.config.cookies || !ctx.cart.items.length) return;

  const picked = pickCookies(allCookies(ctx.win.document));
  if (!Object.keys(picked).length) return;

  const json = JSON.stringify(picked);
  const mark = (ctx.cart.token || "") + "|" + json;
  if (read(ctx.win, "localStorage", MARK) === mark) return;
  write(ctx.win, "localStorage", MARK, mark);

  const forget = () => remove(ctx.win, "localStorage", MARK);
  try {
    request(rootPath(ctx.page.root) + "cart/update.js", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({ attributes: { [COOKIE_ATTRIBUTE]: json } }),
    }).then((response) => {
      if (!response.ok) forget();
    }, forget);
  } catch {
    forget();
  }
}
