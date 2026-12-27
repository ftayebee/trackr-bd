import { loaderUrl } from "../../shared/loader";
import type { Settings } from "../../shared/settings";
import { publicFetch, readCapped } from "./guarded-fetch.server";

const TIMEOUT_MS = 8000;
/** A web container is a few hundred kilobytes. Nothing past this is read. */
const MAX_BODY = 5_000_000;

/**
 * Ask the server container for the GTM loader, as a visitor's browser would. Returns what is wrong, or '' when
 * the right container is served (or there is nothing to check).
 */
export async function loaderProblem(s: Settings, fetchImpl: typeof fetch = publicFetch): Promise<string> {
  if (s.gtmId === "" || s.serverUrl === "" || s.placement === "disable") return "";

  const url = loaderUrl(s, s.gtmId);

  let response: Response;
  let body = "";
  try {
    response = await fetchImpl(url, { signal: AbortSignal.timeout(TIMEOUT_MS) });
    if (response.status === 200) body = await readCapped(response, MAX_BODY);
  } catch (error) {
    return `Could not check whether GTM loads from ${url}: ${error instanceof Error ? error.message : String(error)}`;
  }

  if (response.status !== 200) {
    return `GTM does not load: ${url} answered with HTTP ${response.status}. In your server container, open the web container client and check that it allows this GTM ID. If it shows a Tag serving path, enter that path here.`;
  }

  if (body.indexOf(s.gtmId) === -1) {
    return `${url} answered, but not with the container ${s.gtmId}. Check the Tag serving path and the GTM ID.`;
  }

  return "";
}
