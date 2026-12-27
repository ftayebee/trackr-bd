import { describe, expect, test } from "vitest";
import { formToObject } from "../app/services/form.server";

describe("a posted settings form", () => {
  test("becomes the object the sanitizers read", () => {
    const fd = new FormData();
    fd.append("ecommerce", "on");
    fd.append("leadForms", "contact");
    fd.append("leadForms", "newsletter");
    fd.append("eventNames[purchase]", "Purchase");
    fd.append("eventNames[view_item]", "");
    fd.append("gtmId", "first");
    fd.append("gtmId", "GTM-ABC123");
    expect(formToObject(fd)).toEqual({
      ecommerce: "on",
      leadForms: ["contact", "newsletter"],
      eventNames: { purchase: "Purchase", view_item: "" },
      gtmId: "GTM-ABC123",
    });
  });

  test("one ticked lead form is still a list, and none is no key", () => {
    const one = new FormData();
    one.append("leadForms", "newsletter");
    expect(formToObject(one)).toEqual({ leadForms: ["newsletter"] });
    expect(formToObject(new FormData())).toEqual({});
  });

  test("files and keys that could reach an object's prototype are left out", () => {
    const fd = new FormData();
    fd.append("upload", new Blob(["x"]), "x.txt");
    fd.append("__proto__", "x");
    fd.append("eventNames[__proto__]", "x");
    fd.append("eventNames[constructor]", "x");
    fd.append("eventNames[purchase]", "Bought");
    const out = formToObject(fd);
    expect(Object.keys(out)).toEqual(["eventNames"]);
    expect(Object.keys(out.eventNames as object)).toEqual(["purchase"]);
    expect(({} as any).x).toBeUndefined();
  });
});
