/**
 * Country => calling code, trunk prefix dropped from local numbers, and the shortest and longest number without
 * either. Only countries whose local numbers can be told apart by length are listed.
 */
export const PHONE_COUNTRIES: Record<string, readonly [code: string, trunk: string, min: number, max: number]> = {
  BD: ["880", "0", 10, 10],
  US: ["1", "1", 10, 10],
  CA: ["1", "1", 10, 10],
  AE: ["971", "0", 8, 9],
  AU: ["61", "0", 9, 9],
  ES: ["34", "", 9, 9],
  FR: ["33", "0", 9, 9],
  GB: ["44", "0", 10, 10],
  IN: ["91", "0", 10, 10],
  NL: ["31", "0", 9, 9],
  PK: ["92", "0", 10, 10],
  SA: ["966", "0", 9, 9],
  SG: ["65", "", 8, 8],
  ZA: ["27", "0", 9, 9],
};

/** The setting: a listed country, or '' for automatic. */
export function sanitizePhoneCountry(v: unknown): string {
  if (typeof v !== "string") return "";
  const value = v.trim().toUpperCase();
  return Object.prototype.hasOwnProperty.call(PHONE_COUNTRIES, value) ? value : "";
}

function fits(digits: string, min: number, max: number): boolean {
  return digits.length >= min && digits.length <= max;
}

/** Drop the local 0 people keep after a country code, as in +44 (0)20 7946 0958. */
function dropTrunkAfterCode(digits: string): string {
  for (const key of Object.keys(PHONE_COUNTRIES)) {
    const [code, trunk, min, max] = PHONE_COUNTRIES[key];
    if (trunk !== "0" || digits.indexOf(code + "0") !== 0) continue;
    const rest = digits.slice(code.length + 1);
    if (fits(rest, min, max)) return code + rest;
  }
  return digits;
}

/** A Bangladeshi number with 880, however it was typed. Other numbers keep their digits. */
function normalizeBdPhone(raw: string): string {
  let digits = raw.replace(/\D+/g, "");
  if (digits === "") return "";
  if (digits.indexOf("00") === 0) digits = digits.slice(2);
  if (digits.length === 14 && digits.indexOf("8800") === 0) return "880" + digits.slice(4);
  if (digits.length === 11 && digits.indexOf("01") === 0) return "88" + digits;
  if (digits.length === 10 && digits.indexOf("1") === 0) return "880" + digits;
  return digits;
}

function withCountryCode(rawInput: string, countryInput: string, defaultCountry: string): string {
  let raw = String(rawInput ?? "").trim();
  let country = String(countryInput ?? "").trim().toUpperCase();
  if (country === "") country = String(defaultCountry || "BD").trim().toUpperCase() || "BD";

  // "555-123-4567 ext. 89": the extension is not part of the number.
  raw = raw.replace(/\s*(?:extension|ext\.?|x|#)\s*\d+\s*$/i, "");
  const digits = raw.replace(/\D+/g, "");
  if (digits === "") return "";

  if (country === "BD") return normalizeBdPhone(raw);

  // Typed with a country code: +44…, 0044…, or 01144… as dialled from the US and Canada.
  const dialOut = country === "US" || country === "CA" ? /^(?:00|011)/ : /^00/;
  const plus = /^\(?\+/.test(raw);
  if (plus || dialOut.test(digits)) {
    return dropTrunkAfterCode(plus ? digits : digits.replace(dialOut, ""));
  }

  const rule = Object.prototype.hasOwnProperty.call(PHONE_COUNTRIES, country) ? PHONE_COUNTRIES[country] : null;
  if (!rule) return digits;

  const [code, trunk, min, max] = rule;
  if (trunk !== "" && digits.indexOf(trunk) === 0 && fits(digits.slice(trunk.length), min, max)) {
    return code + digits.slice(trunk.length);
  }

  // A local number written without its trunk prefix. One that starts with it is not a whole number.
  if (fits(digits, min, max) && (trunk === "" || digits.indexOf(trunk) !== 0)) {
    return code + digits;
  }

  const withCode = dropTrunkAfterCode(digits);
  if (withCode.indexOf(code) === 0 && fits(withCode.slice(code.length), min, max)) {
    return withCode;
  }

  // A Bangladeshi shop set to another country still gets its customers' mobiles matched.
  if (/^01[3-9]\d{8}$/.test(digits)) return "88" + digits;

  return digits;
}

/**
 * A phone number as digits only, with its country calling code, the way Meta and Google match them. A number that
 * doesn't fit its country's rule keeps the digits it was typed with: a wrong country code would be worse than none.
 * '' when it can't be a phone number.
 */
export function normalizePhone(raw: string, country: string, defaultCountry = "BD"): string {
  const digits = withCountryCode(raw, country, defaultCountry);
  // No number with its country code is shorter than 8 or longer than 15 digits, and 0000000000 is a filler.
  return /^\d{8,15}$/.test(digits) && !/^(\d)\1*$/.test(digits) ? digits : "";
}

/**
 * Normalise every phone in a user data object (keys ending in "phone"), each for the country of its own address,
 * and drop empty values. Call it once, on numbers as typed: the + that marks a foreign number is gone afterwards.
 */
export function normalizeUserDataPhones<T extends Record<string, unknown>>(data: T, defaultCountry: string): Partial<T> {
  const out: Record<string, unknown> = {};
  for (const key of Object.keys(data)) {
    let value = data[key];
    if (typeof value === "string" && /phone$/.test(key)) {
      let country = "";
      for (const countryKey of [key.replace("phone", "country"), "billing_country"]) {
        const candidate = data[countryKey];
        if (country === "" && typeof candidate === "string" && candidate !== "") country = candidate;
      }
      value = normalizePhone(value, country, defaultCountry);
    }
    if (value !== "" && value !== undefined && value !== null) out[key] = value;
  }
  return out as Partial<T>;
}
