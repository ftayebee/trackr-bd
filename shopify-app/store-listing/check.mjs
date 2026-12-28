// Counts the listing's fields against Shopify's limits. Run from shopify-app: node store-listing/check.mjs
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const here = path.dirname(fileURLToPath(import.meta.url));
const text = fs.readFileSync(path.join(here, "listing.md"), "utf8").replace(/\r\n/g, "\n");

const row = (name) => {
  const found = new RegExp("^\\| " + name + " \\| (\\d+) \\| (.*) \\|$", "m").exec(text);
  if (!found) throw new Error("no row: " + name);
  return [name, Number(found[1]), found[2]];
};
const section = (heading) => {
  const found = new RegExp("^## " + heading + ".*\\n\\n([\\s\\S]*?)\\n\\n## ", "m").exec(text);
  if (!found) throw new Error("no section: " + heading);
  return found[1];
};

const fields = [row("App name"), row("App card subtitle"), row("App introduction"), ["App details", 500, section("App details")]];
const features = section("Features").split("\n").map((line) => line.replace(/^\d+\. /, ""));
features.forEach((feature, i) => fields.push(["Feature " + (i + 1), 80, feature]));

let failed = false;
for (const [name, limit, value] of fields) {
  const over = value.length > limit;
  failed = failed || over;
  console.log(`${over ? "OVER" : "ok  "} ${String(value.length).padStart(3)}/${limit}  ${name}`);
}
process.exit(failed ? 1 : 0);
