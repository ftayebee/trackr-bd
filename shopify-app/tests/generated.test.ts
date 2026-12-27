import { spawnSync } from "node:child_process";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { expect, test } from "vitest";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");

test("the committed storefront bundles match their sources", () => {
  const result = spawnSync(process.execPath, ["storefront/build.mjs", "--check"], { cwd: root, encoding: "utf8" });
  expect(result.stdout + result.stderr).not.toContain("out of date");
  expect(result.status).toBe(0);
});
