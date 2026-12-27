import { describe, expect, test } from "vitest";
import {
  EVENT_NAMES,
  eventId,
  eventName,
  sanitizeEventNames,
} from "../shared/events";

describe("event names", () => {
  test("the ten plugin events, in the plugin's order", () => {
    expect(EVENT_NAMES).toEqual([
      "view_item_list",
      "select_item",
      "view_item",
      "add_to_cart",
      "remove_from_cart",
      "view_cart",
      "begin_checkout",
      "purchase",
      "sign_up",
      "generate_lead",
    ]);
  });

  test("a plain name when nothing is set", () => {
    expect(eventName({ decorate: false, eventNames: {} }, "view_item")).toBe("view_item");
  });

  test("decorating adds _trackr", () => {
    expect(eventName({ decorate: true, eventNames: {} }, "view_item")).toBe("view_item_trackr");
    expect(eventName({ decorate: true, eventNames: {} }, "login")).toBe("login_trackr");
  });

  test("a typed name is pushed as typed, never decorated", () => {
    expect(
      eventName({ decorate: true, eventNames: { generate_lead: "Lead" } }, "generate_lead"),
    ).toBe("Lead");
  });
});

describe("event IDs", () => {
  test("a seeded ID is name_seed", () => {
    expect(eventId("purchase", 5512)).toBe("purchase_5512");
    expect(eventId("refund", "5512-88")).toBe("refund_5512-88");
  });

  test("an unseeded ID ends in 16 random hex characters", () => {
    const a = eventId("view_item");
    expect(a).toMatch(/^view_item_[0-9a-f]{16}$/);
    expect(eventId("view_item")).not.toBe(a);
  });

  test("unsafe characters are dropped from the name and the seed", () => {
    expect(eventId("Pur chase<", "5/5 1")).toBe("Purchase_551");
  });
});

describe("typed event names", () => {
  test("only known events are kept, cleaned, and not when equal to the default", () => {
    expect(
      sanitizeEventNames({
        purchase: " Purchase<script> ",
        view_item: "view_item",
        add_to_cart: "   ",
        bogus: "x",
      }),
    ).toEqual({ purchase: "Purchasescript" });
  });

  test("the allowed punctuation survives", () => {
    expect(sanitizeEventNames({ purchase: "my shop.purchase:v2-a_b" })).toEqual({
      purchase: "my shop.purchase:v2-a_b",
    });
  });

  test("junk input gives no names", () => {
    expect(sanitizeEventNames(null)).toEqual({});
    expect(sanitizeEventNames("purchase")).toEqual({});
    expect(sanitizeEventNames({ purchase: 5 })).toEqual({});
  });
});
