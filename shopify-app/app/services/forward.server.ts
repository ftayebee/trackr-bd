import pkg from "../../package.json";

const TIMEOUT_MS = 3000;

/**
 * POST a webhook body to the server container, with the headers the WordPress plugin sends. True when the
 * container accepted it (any 2xx). Never throws: a failure is `false`, and Shopify's retry is the second chance.
 */
export async function forward(
  url: string,
  body: unknown,
  opt: { serverOnly: boolean },
  fetchImpl: typeof fetch = fetch,
): Promise<boolean> {
  const headers: Record<string, string> = {
    "content-type": "application/json",
    "cache-control": "no-cache",
    "x-trackr-plugin-version": `shopify-${pkg.version}`,
  };
  // The gateway counts requests with this header for the Purchases chart: a purchase no browser reported.
  if (opt.serverOnly) headers["x-trackr-server-purchase"] = "1";

  try {
    const response = await fetchImpl(url, {
      method: "POST",
      headers,
      body: JSON.stringify(body),
      signal: AbortSignal.timeout(TIMEOUT_MS),
    });
    return response.status >= 200 && response.status < 300;
  } catch {
    return false;
  }
}
