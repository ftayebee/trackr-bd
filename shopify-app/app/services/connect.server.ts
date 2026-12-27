import { sanitizeServerUrl } from "../../shared/loader";
import type { Container } from "../models/settings.server";

const TIMEOUT_MS = 15000;

export type ConnectResult =
  | { ok: true; container: Container; keyLast4: string }
  | { ok: false; message: string };

/**
 * Ask Trackr BD which container an API key belongs to. The key is used for this one request and is neither
 * returned nor stored: only its last four characters are, so the merchant can recognise which key they used.
 */
export async function connect(key: string, fetchImpl: typeof fetch = fetch): Promise<ConnectResult> {
  const apiKey = String(key ?? "").trim();
  if (apiKey === "") return { ok: false, message: "Paste your container API key first." };

  const api = (process.env.TRACKR_API || "https://api.trackr.bd").replace(/\/+$/, "");

  let response: Response;
  try {
    response = await fetchImpl(`${api}/api/v1/plugin/container`, {
      headers: { Authorization: `Bearer ${apiKey}`, Accept: "application/json" },
      signal: AbortSignal.timeout(TIMEOUT_MS),
    });
  } catch (error) {
    return { ok: false, message: `Couldn't reach Trackr BD: ${error instanceof Error ? error.message : String(error)}` };
  }

  if (response.status === 401) {
    return { ok: false, message: "That API key wasn't accepted. Copy it again from your container page in Trackr BD." };
  }

  const failed: ConnectResult = {
    ok: false,
    message: `Trackr BD answered with an error (${response.status}). Try again in a minute.`,
  };
  if (response.status !== 200) return failed;

  let body: any;
  try {
    body = await response.json();
  } catch {
    return failed;
  }

  const serverUrl = sanitizeServerUrl(body && typeof body === "object" ? body.server_url : "");
  if (serverUrl === "") return failed;

  return {
    ok: true,
    container: {
      public_id: String(body.public_id ?? ""),
      name: String(body.name ?? ""),
      status: String(body.status ?? ""),
      region: String(body.region ?? ""),
      server_url: serverUrl,
    },
    keyLast4: apiKey.slice(-4),
  };
}
