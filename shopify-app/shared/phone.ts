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
