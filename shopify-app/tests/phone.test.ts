import { describe, expect, test } from "vitest";
import { normalizePhone, normalizeUserDataPhones, sanitizePhoneCountry } from "../shared/phone";

// The same cases as wordpress-plugin/tests/PhoneTest.php: both must write a number the same way.
const PHONES: Array<[name: string, raw: string, country: string, expected: string]> = [
  ["US local", "(212) 555-0123", "US", "12125550123"],
  ["US with 1", "1-212-555-0123", "US", "12125550123"],
  ["US with +1", "+1 212.555.0123", "US", "12125550123"],
  ["US with extension", "212-555-0123 ext. 45", "US", "12125550123"],
  ["US with x extension", "212-555-0123 x45", "US", "12125550123"],
  ["US, too short", "555-0123", "US", ""],
  ["US, ten digits from 1", "1712345678", "US", "1712345678"],
  ["US shop, foreign number", "+44 20 7946 0958", "US", "442079460958"],
  ["US shop, foreign of ten digits", "+65 8123 4567", "US", "6581234567"],
  ["US shop, dialled 011", "011 44 20 7946 0958", "US", "442079460958"],
  ["US shop, Bangladeshi mobile", "01712-345678", "US", "8801712345678"],
  ["US shop, +880 with a local zero", "+880 01712 345678", "US", "8801712345678"],
  ["Canada", "416 555 0123", "CA", "14165550123"],
  ["UK local", "020 7946 0958", "GB", "442079460958"],
  ["UK landline from 01", "01632 960123", "GB", "441632960123"],
  ["UK +44 (0)", "+44 (0)20 7946 0958", "GB", "442079460958"],
  ["India", "98765 43210", "IN", "919876543210"],
  ["India with 91", "919876543210", "IN", "919876543210"],
  ["Singapore", "8123 4567", "SG", "6581234567"],
  ["Bangladesh", "01712-345678", "BD", "8801712345678"],
  ["lower-case country", "2125550123", "us", "12125550123"],
  ["unlisted country keeps digits", "01511 234567", "DE", "01511234567"],
  ["no country is Bangladesh", "01712-345678", "", "8801712345678"],
  ["BD shop, US number", "+1 (212) 555-0123", "BD", "12125550123"],
  ["BD shop, UK number dialled 00", "0044 20 7946 0958", "BD", "442079460958"],
  ["BD with 880", "+880 1712-345678", "BD", "8801712345678"],
  ["BD, too short", "01712", "BD", ""],
  ["too long for any country", "12345678901234567890", "US", ""],
  ["filler", "000-000-0000", "US", ""],
  ["an email in the phone field", "ann@example.com", "US", ""],
  ["nothing in it", "n/a", "US", ""],
];

describe("a phone number with its country code", () => {
  test.each(PHONES)("%s", (_name, raw, country, expected) => {
    expect(normalizePhone(raw, country)).toBe(expected);
  });

  test("the default country is used for a number without one", () => {
    expect(normalizePhone("212-555-0123", "", "US")).toBe("12125550123");
  });
});

describe("phones in user data", () => {
  test("the setting is the country of a number without an address", () => {
    expect(normalizeUserDataPhones({ phone: "212-555-0123" }, "US")).toEqual({ phone: "12125550123" });
  });

  test("each phone uses its own address", () => {
    const data = normalizeUserDataPhones(
      { billing_country: "US", billing_phone: "212-555-0123", shipping_country: "GB", shipping_phone: "020 7946 0958" },
      "BD",
    );
    expect(data.billing_phone).toBe("12125550123");
    expect(data.shipping_phone).toBe("442079460958");
  });

  test("shipping without a country uses billing", () => {
    const data = normalizeUserDataPhones({ billing_country: "US", shipping_phone: "212-555-0123" }, "BD");
    expect(data.shipping_phone).toBe("12125550123");
  });

  test("a phone that can't be one is left out, and so are empty values", () => {
    expect(normalizeUserDataPhones({ email: "a@b.co", phone: "n/a", first_name: "" }, "BD")).toEqual({
      email: "a@b.co",
    });
  });
});

describe("the phone country setting", () => {
  test("a listed country or nothing", () => {
    expect(sanitizePhoneCountry("US")).toBe("US");
    expect(sanitizePhoneCountry("XX")).toBe("");
    expect(sanitizePhoneCountry(["US"])).toBe("");
  });
});
