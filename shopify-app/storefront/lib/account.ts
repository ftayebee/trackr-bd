import { push, type Ctx } from "./push";
import { read, remove, write } from "./storage";

const LOGGED_IN = "trackr_in";
const SIGNING_UP = "trackr_signup";

/** The value of a form's hidden `form_type` input, which Shopify adds to every form a theme renders. */
export function formType(form: Element | null): string {
  const input = form && typeof form.querySelector === "function" ? form.querySelector<HTMLInputElement>('input[name="form_type"]') : null;
  return input ? input.value : "";
}

/**
 * login: the visitor was logged out on the last page and is logged in now. That works for Shopify's hosted
 * login page too, which the theme never sees.
 * sign_up: the theme's create-account form was sent and the next page is a logged-in one. Shops on Shopify's
 * new customer accounts have no such form, so they get login only.
 */
export function watchAccount(ctx: Ctx, opt: { events: boolean }): void {
  const win = ctx.win;
  const was = read(win, "localStorage", LOGGED_IN);
  const signingUp = read(win, "sessionStorage", SIGNING_UP) === "1";
  remove(win, "sessionStorage", SIGNING_UP);
  write(win, "localStorage", LOGGED_IN, ctx.page.loggedIn ? "1" : "0");

  if (opt.events && ctx.page.loggedIn) {
    if (signingUp) {
      push(ctx, "sign_up", {});
    } else if (was === "0") {
      push(ctx, "login", {});
    }
  }

  win.document.addEventListener(
    "submit",
    (event) => {
      if (formType(event.target as Element) === "create_customer") write(win, "sessionStorage", SIGNING_UP, "1");
    },
    true,
  );
}
