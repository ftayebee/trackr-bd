import { describe, expect, test } from "vitest";
import {
  COOKIE_ATTRIBUTE,
  COOKIE_NAMES,
  clientId,
  fbcFromLanding,
  parseCookieAttribute,
  pickCookies, cookieFingerprint } from "../shared/cookies";

describe("shopper cookies", () => {
  test("the attribute is private to the cart", () => {
    expect(COOKIE_ATTRIBUTE).toBe("__trackr_cookies");
  });

  test("the plugin's click and visitor cookies are on the list", () => {
    for (const name of ["_fbp", "_fbc", "_gcl_aw", "FPGCLAW", "ttclid", "_ttp", "_dcid", "FPID", "_ga", "li_fat_id"]) {
      expect(COOKIE_NAMES).toContain(name);
    }
  });

  test("only listed cookies with a value are picked", () => {
    expect(pickCookies({ _fbp: "fb.1.1.2", _fbc: "", session: "secret", _ga: "GA1.1.111.222", ttclid: null })).toEqual({
      _fbp: "fb.1.1.2",
      _ga: "GA1.1.111.222",
    });
  });

  test("GA4 session cookies are picked by their prefix", () => {
    expect(pickCookies({ _ga_ABC123: "GS1.1.1700000000.1", _gat: "1" })).toEqual({ _ga_ABC123: "GS1.1.1700000000.1" });
  });

  test("an oversized value is left out", () => {
    expect(pickCookies({ _fbp: "x".repeat(501), _fbc: "ok" })).toEqual({ _fbc: "ok" });
  });
});

describe("the cookie attribute on an order", () => {
  test("listed names with string values are read", () => {
    expect(parseCookieAttribute('{"_fbp":"fb.1.1.2","evil":"x","_ga":5}')).toEqual({ _fbp: "fb.1.1.2" });
  });

  test("anything unreadable gives nothing", () => {
    expect(parseCookieAttribute("{oops")).toEqual({});
    expect(parseCookieAttribute(undefined)).toEqual({});
    expect(parseCookieAttribute('["_fbp"]')).toEqual({});
    expect(parseCookieAttribute('{"_fbp":"' + "x".repeat(600) + '"}')).toEqual({});
  });
});

describe("client ID", () => {
  test("from _ga", () => {
    expect(clientId({ _ga: "GA1.1.111.222" })).toBe("111.222");
  });

  test("_dcid wins", () => {
    expect(clientId({ _dcid: "abc", _ga: "GA1.1.111.222" })).toBe("abc");
  });

  test("none without either, or with a _ga that isn't one", () => {
    expect(clientId({})).toBeUndefined();
    expect(clientId({ _ga: "junk" })).toBeUndefined();
  });
});

describe("_fbc from a landing address", () => {
  test("built from fbclid", () => {
    expect(fbcFromLanding("/products/x?fbclid=AbC_1&utm=1", 1700000000000)).toBe("fb.1.1700000000000.AbC_1");
    expect(fbcFromLanding("https://shop.com/?utm=1&fbclid=Zz-9", 5)).toBe("fb.1.5.Zz-9");
  });

  test("nothing without one", () => {
    expect(fbcFromLanding("/products/x", 1)).toBeUndefined();
    expect(fbcFromLanding(null, 1)).toBeUndefined();
    expect(fbcFromLanding("/?fbclid=", 1)).toBeUndefined();
    expect(fbcFromLanding('/?fbclid="><script>', 1)).toBeUndefined();
  });
});

describe("telling whether the cookies worth writing again have changed", () => {
  const base = { _fbp: "fb.1.1700000000000.123", _ga: "GA1.1.111.222" };

  test("a click ID or visitor ID changing is a change", () => {
    expect(cookieFingerprint({ ...base, _fbc: "fb.1.1.click" })).not.toBe(cookieFingerprint(base));
    expect(cookieFingerprint({ ...base, _ga: "GA1.1.999.222" })).not.toBe(cookieFingerprint(base));
  });

  test("Google Analytics counting another hit in the same session is not", () => {
    const hit1 = { ...base, _ga_ABC123: "GS1.1.1766900000.3.1.1766900010.60.0.0" };
    const hit2 = { ...base, _ga_ABC123: "GS1.1.1766900000.3.1.1766900999.12.0.0" };
    expect(cookieFingerprint(hit2)).toBe(cookieFingerprint(hit1));
    const new1 = { ...base, _ga_ABC123: "GS2.1.s1766900000$o3$g1$t1766900010$j60$l0$h0" };
    const new2 = { ...base, _ga_ABC123: "GS2.1.s1766900000$o3$g1$t1766900999$j12$l0$h0" };
    expect(cookieFingerprint(new2)).toBe(cookieFingerprint(new1));
  });

  test("a new Google Analytics session is a change", () => {
    const one = { ...base, _ga_ABC123: "GS1.1.1766900000.3.1.1766900010.60.0.0" };
    const two = { ...base, _ga_ABC123: "GS1.1.1766990000.4.1.1766990001.60.0.0" };
    expect(cookieFingerprint(two)).not.toBe(cookieFingerprint(one));
    expect(cookieFingerprint(one)).not.toBe(cookieFingerprint(base));
  });

  test("a consent tool stamping the time of each page is not a change, a different choice is", () => {
    const optanon = (stamp: string, groups: string) => `isGpcEnabled=0&datestamp=${stamp}&version=202401&landingPath=NotLandingPage&groups=${groups}&AwaitingReconsent=false`;
    const a = { ...base, OptanonConsent: optanon("Mon+Dec+28+2026+10:00:00", "C0001:1,C0002:1,C0004:0") };
    const b = { ...base, OptanonConsent: optanon("Mon+Dec+28+2026+10:05:00", "C0001:1,C0002:1,C0004:0") };
    const c = { ...base, OptanonConsent: optanon("Mon+Dec+28+2026+10:06:00", "C0001:1,C0002:1,C0004:1") };
    expect(cookieFingerprint(b)).toBe(cookieFingerprint(a));
    expect(cookieFingerprint(c)).not.toBe(cookieFingerprint(a));
    expect(cookieFingerprint({ ...base, CookieConsent: "{marketing:true}" })).not.toBe(cookieFingerprint({ ...base, CookieConsent: "{marketing:false}" }));
  });
});
