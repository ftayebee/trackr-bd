import { eventName } from "../../shared/events";
import { normalizePhone } from "../../shared/phone";
import type { LeadForm } from "../../shared/settings";
import { formType } from "./account";
import { push, type Ctx } from "./push";
import { read, remove, write } from "./storage";

const LEAD = "trackr_lead";

/** Shopify's form types, the kind of lead each is, and how Shopify marks the page it returns to on success. */
const FORMS: Record<string, { kind: LeadForm; posted: string; name: string }> = {
  contact: { kind: "contact", posted: "contact_posted", name: "Contact form" },
  customer: { kind: "newsletter", posted: "customer_posted", name: "Newsletter signup" },
};

function wanted(ctx: Ctx, kind: LeadForm): boolean {
  const chosen = ctx.config.leadForms || [];
  return chosen.length === 0 || chosen.indexOf(kind) !== -1;
}

function field(form: Element, selector: string): string {
  const input = form.querySelector<HTMLInputElement>(selector);
  return input && typeof input.value === "string" ? input.value.trim().slice(0, 200) : "";
}

/**
 * generate_lead for the theme's contact and newsletter forms. The form is remembered when it is sent and the
 * lead is pushed on the page Shopify returns to with its "posted" mark, so a form that failed is not a lead.
 * What the visitor typed is kept and pushed only when "Add user data" is on.
 */
export function watchLeads(ctx: Ctx): void {
  const win = ctx.win;

  let stored: { kind?: string; email?: string; phone?: string } | null = null;
  try {
    stored = JSON.parse(read(win, "sessionStorage", LEAD) || "null");
  } catch {
    stored = null;
  }

  if (stored && typeof stored === "object") {
    for (const type of Object.keys(FORMS)) {
      const form = FORMS[type];
      if (stored.kind !== form.kind) continue;
      if (!new RegExp("[?&]" + form.posted + "=true(&|#|$)").test(win.location.search)) continue;
      remove(win, "sessionStorage", LEAD);
      if (!wanted(ctx, form.kind)) continue;

      const name = eventName(ctx.config, "generate_lead");
      const already = (win.dataLayer || []).some((e) => !!e && (e as { event?: unknown }).event === name);
      if (already) continue;

      const user: Record<string, string> = {};
      if (ctx.config.userData) {
        if (stored.email) user.email = String(stored.email);
        const phone = stored.phone ? normalizePhone(String(stored.phone), "", ctx.config.phoneCountry) : "";
        if (phone) user.phone = phone;
      }
      const data: Record<string, unknown> = { form_name: form.name };
      if (Object.keys(user).length) data.user_data = user;
      push(ctx, "generate_lead", data);
    }
  }

  win.document.addEventListener(
    "submit",
    (event) => {
      const target = event.target as Element | null;
      const form = FORMS[formType(target)];
      if (!target || !form || !wanted(ctx, form.kind)) return;
      const lead: { kind: string; email?: string; phone?: string } = { kind: form.kind };
      if (ctx.config.userData) {
        lead.email = field(target, 'input[type="email"], input[name="contact[email]"]');
        lead.phone = field(target, 'input[type="tel"], input[name="contact[phone]"]');
      }
      write(win, "sessionStorage", LEAD, JSON.stringify(lead));
    },
    true,
  );
}
