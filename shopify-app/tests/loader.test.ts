import { describe, expect, test } from "vitest";
import {
  GOOGLE_LOADER,
  loader,
  loaderUrl,
  sanitizeGtmId,
  sanitizeServerUrl,
  sanitizeServingPath,
} from "../shared/loader";

describe("server URL", () => {
  test("trimmed, without a trailing slash", () => {
    expect(sanitizeServerUrl(" https://data.shop.com/ ")).toBe("https://data.shop.com");
    expect(sanitizeServerUrl("https://data.shop.com///")).toBe("https://data.shop.com");
  });

  test("only https is accepted", () => {
    expect(sanitizeServerUrl("http://data.shop.com")).toBe("");
    expect(sanitizeServerUrl("data.shop.com")).toBe("");
    expect(sanitizeServerUrl("javascript:alert(1)")).toBe("");
    expect(sanitizeServerUrl(undefined)).toBe("");
  });

  test("a same-site path is kept", () => {
    expect(sanitizeServerUrl("https://shop.com/metrics/")).toBe("https://shop.com/metrics");
  });

  test("a query, a space or a quote in the URL is refused", () => {
    expect(sanitizeServerUrl("https://data.shop.com/?x=1")).toBe("");
    expect(sanitizeServerUrl("https://data.shop.com/a b")).toBe("");
    expect(sanitizeServerUrl('https://data.shop.com"><script>')).toBe("");
    expect(sanitizeServerUrl("https://user:pw@data.shop.com")).toBe("");
  });
});

describe("GTM ID", () => {
  test("upper-cased and trimmed", () => {
    expect(sanitizeGtmId(" gtm-abc123 ")).toBe("GTM-ABC123");
  });

  test("anything that is not a web container ID is refused", () => {
    expect(sanitizeGtmId("G-123")).toBe("");
    expect(sanitizeGtmId("GTM-")).toBe("");
    expect(sanitizeGtmId("GTM-AB C")).toBe("");
    expect(sanitizeGtmId(null)).toBe("");
  });
});

describe("tag serving path", () => {
  test("a path keeps one leading slash", () => {
    expect(sanitizeServingPath("abc123")).toBe("/abc123");
    expect(sanitizeServingPath("/abc123/")).toBe("/abc123");
    expect(sanitizeServingPath("/a/b.c")).toBe("/a/b.c");
  });

  test("a pasted full URL is cut down to its path", () => {
    expect(sanitizeServingPath("https://data.shop.com/abc123/", "https://data.shop.com")).toBe("/abc123");
    expect(sanitizeServingPath("https://other.host/abc123?x=1")).toBe("/abc123");
  });

  test("nothing, a bare slash or gtm.js mean no path", () => {
    expect(sanitizeServingPath("")).toBe("");
    expect(sanitizeServingPath("/")).toBe("");
    expect(sanitizeServingPath("gtm.js")).toBe("");
    expect(sanitizeServingPath(undefined)).toBe("");
  });

  test("an invalid path is null", () => {
    expect(sanitizeServingPath("/a b")).toBeNull();
    expect(sanitizeServingPath("/../x")).toBeNull();
    expect(sanitizeServingPath("/a//b")).toBeNull();
  });
});

describe("loader URL", () => {
  test("from the server URL", () => {
    expect(loaderUrl({ serverUrl: "https://data.shop.com", servingPath: "" }, "GTM-ABC123")).toBe(
      "https://data.shop.com/gtm.js?id=GTM-ABC123",
    );
  });

  test("with a serving path the ID is not in the URL", () => {
    expect(loader({ serverUrl: "https://data.shop.com", servingPath: "/abc123" })).toEqual({
      base: "https://data.shop.com/abc123/",
      appendId: false,
    });
    expect(loaderUrl({ serverUrl: "https://data.shop.com", servingPath: "/abc123" }, "GTM-ABC123")).toBe(
      "https://data.shop.com/abc123/",
    );
  });

  test("without a server URL GTM comes from Google, path or not", () => {
    expect(loader({ serverUrl: "", servingPath: "/abc123" })).toEqual(GOOGLE_LOADER);
    expect(loaderUrl({ serverUrl: "", servingPath: "/abc123" }, "GTM-ABC123")).toBe(
      "https://www.googletagmanager.com/gtm.js?id=GTM-ABC123",
    );
  });

  test("a stored URL with a trailing slash never gives //gtm.js", () => {
    expect(loaderUrl({ serverUrl: "https://data.shop.com/", servingPath: "" }, "GTM-A1")).toBe(
      "https://data.shop.com/gtm.js?id=GTM-A1",
    );
  });
});

describe("server URLs our server must never be sent to", () => {
  test("hosts inside a network are refused", () => {
    for (const url of [
      "https://localhost",
      "https://localhost:8443",
      "https://trackr-api",
      "https://127.0.0.1",
      "https://10.0.0.5/path",
      "https://169.254.169.254/latest",
      "https://[::1]",
      "https://db.internal",
      "https://printer.local",
      "https://app.localhost",
    ]) {
      expect(sanitizeServerUrl(url), url).toBe("");
    }
  });

  test("a port is refused: server containers answer on 443", () => {
    expect(sanitizeServerUrl("https://data.shop.com:8443")).toBe("");
    expect(sanitizeServerUrl("https://data.shop.com:443")).toBe("");
  });

  test("ordinary hosts are kept", () => {
    expect(sanitizeServerUrl("https://ztiy0qna.trk.trackr.bd")).toBe("https://ztiy0qna.trk.trackr.bd");
    expect(sanitizeServerUrl("https://DATA.Shop.com")).toBe("https://DATA.Shop.com");
    expect(sanitizeServerUrl("https://1shop.com.bd/sgtm")).toBe("https://1shop.com.bd/sgtm");
  });
});
