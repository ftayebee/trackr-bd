import { loaderUrl } from "../../shared/loader";
import type { Settings } from "../../shared/settings";

const TIMEOUT_MS = 8000;

/**
 * Ask the server container for the GTM loader, as a visitor's browser would. Returns what is wrong, or '' when
 * the right container is served (or there is nothing to check).
 */
export async function loaderProblem(s: Settings, fetchImpl: typeof fetch = fetch): Promise<string> {
  if (s.gtmId === "" || s.serverUrl === "" || s.placement === "disable") return "";

  const url = loaderUrl(s, s.gtmId);

  let response: Response;
  let body = "";
  try {
    response = await fetchImpl(url, { signal: AbortSignal.timeout(TIMEOUT_MS) });
    body = await response.text();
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
