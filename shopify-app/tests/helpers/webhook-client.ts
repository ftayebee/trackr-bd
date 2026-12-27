// Runs the Trackr Webhook Client (the server container template the WordPress plugin ships) against a request
// body, with the server GTM APIs stubbed the way wordpress-plugin/sgtm-templates/test/harness.mjs stubs them.
import { readFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const here = dirname(fileURLToPath(import.meta.url));
const tpl = readFileSync(
  join(here, "..", "..", "..", "wordpress-plugin", "sgtm-templates", "trackr-webhook-client.tpl"),
  "utf-8",
);

function section(name: string): string {
  const m = tpl.match(new RegExp(`___${name}___\\r?\\n([\\s\\S]*?)(?=\\r?\\n___[A-Z_]+___|$)`));
  if (!m) throw new Error(`section ${name} missing`);
  return m[1].trim();
}

export interface ClientRun {
  claimed: boolean;
  events: Array<Record<string, any>>;
  status: number | null;
  body: string | null;
}

export function runWebhookClient(body: unknown, path = "/trackr/wp"): ClientRun {
  const seen: ClientRun = { claimed: false, events: [], status: null, body: null };
  const text = JSON.stringify(body);
  const apis: Record<string, unknown> = {
    claimRequest: () => {
      seen.claimed = true;
    },
    getRequestPath: () => path,
    getRequestMethod: () => "POST",
    getRequestBody: () => text,
    getRequestHeader: () => undefined,
    getType: (v: unknown) => (v === null ? "null" : Array.isArray(v) ? "array" : typeof v),
    JSON: {
      parse: (s: string) => {
        try {
          return JSON.parse(s);
        } catch {
          return undefined;
        }
      },
      stringify: JSON.stringify,
    },
    runContainer: (event: Record<string, any>, onComplete: () => void) => {
      seen.events.push(event);
      onComplete();
    },
    returnResponse: () => {},
    setResponseBody: (b: string) => {
      seen.body = b;
    },
    setResponseStatus: (s: number) => {
      seen.status = s;
    },
    setResponseHeader: () => {},
  };
  const req = (name: string) => {
    if (!(name in apis)) throw new Error(`require('${name}') is not stubbed`);
    return apis[name];
  };
  new Function("require", "data", section("SANDBOXED_JS_FOR_SERVER"))(req, { path: "/trackr/wp" });
  return seen;
}
