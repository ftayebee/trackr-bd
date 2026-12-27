// Creates an empty test database from the migrations before the test run.
import { execSync } from "node:child_process";
import { rmSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..", "..");

export default function setup() {
  for (const file of ["test.sqlite", "test.sqlite-journal"]) {
    rmSync(join(root, "prisma", file), { force: true });
  }
  execSync("npx prisma migrate deploy", {
    cwd: root,
    stdio: "pipe",
    env: { ...process.env, DATABASE_URL: "file:./test.sqlite" },
  });
}
