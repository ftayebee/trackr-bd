import { defineConfig } from "vitest/config";

export default defineConfig({
  test: {
    environment: "node",
    include: ["tests/**/*.test.ts"],
    env: { DATABASE_URL: "file:./test.sqlite" },
    globalSetup: ["tests/helpers/global-setup.ts"],
    fileParallelism: false,
  },
});
