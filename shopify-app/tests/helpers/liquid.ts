// Renders the theme app embed with liquidjs, standing in for Shopify's Liquid where the two differ.
import { Liquid } from "liquidjs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const extension = join(dirname(fileURLToPath(import.meta.url)), "..", "..", "extensions", "trackr-theme");

/** Shopify's `json` filter writes <, > and & as unicode escapes, so JSON is safe inside a script element. */
function shopifyJson(value: unknown): string {
  return JSON.stringify(value === undefined ? null : value)
    .replace(/</g, "\\u003c")
    .replace(/>/g, "\\u003e")
    .replace(/&/g, "\\u0026");
}

export function renderEmbed(context: Record<string, unknown>): string {
  const engine = new Liquid({
    root: [join(extension, "blocks")],
    partials: [join(extension, "snippets")],
    extname: ".liquid",
  });
  engine.registerFilter("json", shopifyJson);
  engine.registerFilter("asset_url", (name: string) => `https://cdn.test/extensions/${name}`);
  engine.registerFilter("image_url", (image: unknown) => {
    const src = typeof image === "string" ? image : (image as { src?: string } | null)?.src;
    return src ? `//cdn.test/${src}` : "";
  });
  // {% schema %} is read by Shopify, not rendered.
  engine.registerTag("schema", {
    parse(_token: unknown, remainTokens: any[]) {
      let token;
      while ((token = remainTokens.shift())) {
        if (token.name === "endschema") return;
      }
    },
    render() {
      return "";
    },
  });
  return engine.renderFileSync("trackr", context);
}

/** The JSON inside one of the embed's script elements. */
export function jsonBlock<T = any>(html: string, id: string): T {
  const match = new RegExp(`<script id="${id}" type="application/json">([\\s\\S]*?)</script>`).exec(html);
  if (!match) throw new Error(`script #${id} not found`);
  return JSON.parse(match[1]) as T;
}
