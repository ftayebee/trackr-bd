import { describe, expect, test } from "vitest";
import { start } from "../storefront/lib/start";
import { shop } from "./helpers/storefront";

const contactForm =
  '<form id="contact" action="/contact#ContactForm"><input type="hidden" name="form_type" value="contact">' +
  '<input type="email" name="contact[email]" value=" Buyer@Example.com "><input type="tel" name="contact[phone]" value="01712-345678"></form>';
const newsletterForm =
  '<form id="news" action="/contact#footer"><input type="hidden" name="form_type" value="customer">' +
  '<input type="email" name="contact[email]" value="reader@example.com"></form>';

function submit(s: ReturnType<typeof shop>, id: string) {
  s.win.document.getElementById(id)!.dispatchEvent(new (s.win as any).Event("submit", { bubbles: true, cancelable: true }));
}

describe("leads from the theme's forms", () => {
  test("a sent contact form is a lead on the page Shopify returns to", () => {
    const page = shop({ url: "https://shop.test/pages/contact", body: contactForm });
    start(page.win);
    submit(page, "contact");
    expect(page.events()).toEqual([]);
    const stored = page.win.sessionStorage.getItem("trackr_lead")!;
    expect(JSON.parse(stored)).toEqual({ kind: "contact", email: "Buyer@Example.com", phone: "01712-345678" });

    const back = shop({ url: "https://shop.test/pages/contact?contact_posted=true#ContactForm", session: { trackr_lead: stored } });
    start(back.win);
    const leads = back.events("generate_lead");
    expect(leads).toHaveLength(1);
    expect(leads[0]).toMatchObject({ form_name: "Contact form", user_data: { email: "Buyer@Example.com", phone: "8801712345678" } });
    expect(leads[0].event_id).toMatch(/^generate_lead_[0-9a-f]{16}$/);
    expect(back.win.sessionStorage.getItem("trackr_lead")).toBeNull();
  });

  test("a newsletter signup is a lead", () => {
    const page = shop({ body: newsletterForm });
    start(page.win);
    submit(page, "news");
    const stored = page.win.sessionStorage.getItem("trackr_lead")!;
    const back = shop({ url: "https://shop.test/?customer_posted=true#footer", session: { trackr_lead: stored } });
    start(back.win);
    expect(back.events("generate_lead")[0]).toMatchObject({ form_name: "Newsletter signup", user_data: { email: "reader@example.com" } });
    expect(back.events("generate_lead")[0].user_data).not.toHaveProperty("phone");
  });

  test("a form that did not go through is not a lead", () => {
    const stored = JSON.stringify({ kind: "contact", email: "a@b.co", phone: "" });
    const failed = shop({ url: "https://shop.test/pages/contact", session: { trackr_lead: stored } });
    start(failed.win);
    const wrongKind = shop({ url: "https://shop.test/?customer_posted=true", session: { trackr_lead: stored } });
    start(wrongKind.win);
    const nothingStored = shop({ url: "https://shop.test/pages/contact?contact_posted=true" });
    start(nothingStored.win);
    expect([...failed.events(), ...wrongKind.events(), ...nothingStored.events()]).toEqual([]);
  });

  test("only the chosen kinds of form count", () => {
    const stored = JSON.stringify({ kind: "contact", email: "a@b.co", phone: "" });
    const s = shop({ url: "https://shop.test/pages/contact?contact_posted=true", config: { leadForms: ["newsletter"] }, session: { trackr_lead: stored } });
    start(s.win);
    expect(s.events()).toEqual([]);
    const page = shop({ body: contactForm + newsletterForm, config: { leadForms: ["newsletter"] } });
    start(page.win);
    submit(page, "contact");
    expect(page.win.sessionStorage.getItem("trackr_lead")).toBeNull();
    submit(page, "news");
    expect(JSON.parse(page.win.sessionStorage.getItem("trackr_lead")!).kind).toBe("newsletter");
  });

  test("other forms are left alone", () => {
    const s = shop({ body: '<form id="search" action="/search"><input name="q"></form><form id="login"><input type="hidden" name="form_type" value="customer_login"></form>' });
    start(s.win);
    submit(s, "search");
    submit(s, "login");
    expect(s.win.sessionStorage.getItem("trackr_lead")).toBeNull();
  });

  test("with lead events off, forms are not watched and nothing is pushed", () => {
    const stored = JSON.stringify({ kind: "contact", email: "a@b.co", phone: "" });
    const s = shop({ url: "https://shop.test/pages/contact?contact_posted=true", body: contactForm, config: { leads: false }, session: { trackr_lead: stored } });
    start(s.win);
    submit(s, "contact");
    expect(s.events()).toEqual([]);
  });

  test("leads work with e-commerce events off, under the typed name", () => {
    const stored = JSON.stringify({ kind: "contact", email: "a@b.co", phone: "" });
    const s = shop({
      url: "https://shop.test/pages/contact?contact_posted=true",
      config: { ecommerce: false, eventNames: { generate_lead: "Lead" } },
      session: { trackr_lead: stored },
    });
    start(s.win);
    expect(s.events("Lead")).toHaveLength(1);
  });

  test("a lead another script already pushed on this page is not pushed again", () => {
    const stored = JSON.stringify({ kind: "contact", email: "a@b.co", phone: "" });
    const s = shop({ url: "https://shop.test/pages/contact?contact_posted=true", session: { trackr_lead: stored } });
    (s.win.dataLayer as any[]).push({ event: "generate_lead" });
    start(s.win);
    expect(s.events("generate_lead")).toHaveLength(1);
  });
});

describe("leads with \"Add user data\" switched off", () => {
  test("the email and phone are neither kept in the browser nor pushed", () => {
    const page = shop({ url: "https://shop.test/pages/contact", body: contactForm, config: { userData: false } });
    start(page.win);
    submit(page, "contact");
    const stored = page.win.sessionStorage.getItem("trackr_lead")!;
    expect(JSON.parse(stored)).toEqual({ kind: "contact" });

    const back = shop({ url: "https://shop.test/pages/contact?contact_posted=true", config: { userData: false }, session: { trackr_lead: stored } });
    start(back.win);
    expect(back.events("generate_lead")).toHaveLength(1);
    expect(back.events("generate_lead")[0].form_name).toBe("Contact form");
    expect(back.events("generate_lead")[0]).not.toHaveProperty("user_data");
  });

  test("details kept before the switch was turned off are not pushed", () => {
    const stored = JSON.stringify({ kind: "contact", email: "a@b.co", phone: "01712345678" });
    const back = shop({ url: "https://shop.test/pages/contact?contact_posted=true", config: { userData: false }, session: { trackr_lead: stored } });
    start(back.win);
    expect(back.events("generate_lead")[0]).not.toHaveProperty("user_data");
  });
});
