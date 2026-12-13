# QA Fixes and Trackr BD WordPress Plugin Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fix QA issues #2–#14 from the omnikrate.com report (everything except payments) and ship Trackr BD's
WordPress plugin, forked from Stape's GPL plugin.

**Architecture:**
- Each customer container gets a second sGTM process as its GTM Preview server, routed through the existing
  gateway.
- The Go gateway records a privacy-safe request log in capped Redis lists, and the API serves it filtered by plan
  retention.
- The public site gains bilingual `/docs`. The app gains setup, help and key-safety fixes.
- The plugin lives in `wordpress-plugin/trackr-bd/`, with its own sGTM client template, and talks to a small
  key-authenticated plugin API.

**Tech Stack:**
- `api/`: Laravel 13 with PHPUnit. Run with `C:/xampp/php/php.exe`.
- `web/`: Nuxt 4 with Vitest and Playwright.
- `gateway/`: Go with go-redis/v9 and miniredis tests.
- The plugin: WordPress and WooCommerce, PHP 7.4+, smoke-tested in local Docker.
- The sGTM template is sandboxed JS.

**Spec:** `docs/superpowers/specs/2026-12-13-qa-fixes-and-wordpress-plugin-design.md`

## Global Constraints

- **Branch:** work on a new branch `qa-fixes-and-wp-plugin` cut from `deploy-vps`. Merge `main` into it first,
  which brings the spec and this plan. Never commit to `main` or `deploy-vps` directly.
- **Out of scope:** payments (Paddle, bKash, Nagad, SSLCommerz checkout), a real Asia region, and the report's
  Phase 2/3 roadmap items beyond what a fix needs.
- **Prices:**
  - Free $0, Pro $20/mo ($200/yr), Business $100/mo ($1,000/yr), from `api/database/seeders/CatalogSeeder.php`.
  - BDT is shown beside USD. Use the plan's admin-set `price_bdt_month` / `price_bdt_year` when set, otherwise
    USD × the `billing.bdt_per_usd` setting (default 122), rounded to the nearest ৳10.
- **Region copy:** Global is labelled "Recommended for Bangladesh & Asia".
- **Log retention:** Free 0 days, Pro 3, Business 10 (plans.log_retention_days). Keep at most the newest 1,000
  entries per container.
- **Request log privacy:** never store the client IP, the user agent or the query string. The GA4 event name
  (`en`) is the only query value kept.
- **Bangla:** the public docs, the homepage and the plugin strings get Bangla. The app (`/app/**`) stays English.
- **Preview host:** `{public_id}-preview.{region ingress_host}`, as `DockerProvisioner::previewUrl()` already
  builds it. The preview container is named `trackr-{public_id}-preview`.
- **Plugin:**
  - slug, text domain and folder `trackr-bd`; class prefix `Trackr_BD_`; option prefix `trackr_bd_`
  - name "Trackr BD – Server-side Tracking"
  - GPL-2.0+, with the credit line "Based on Stape Conversion Tracking by Stape (GPL-2.0+)" in the readme and
    the main file header
  - no `stape.io` URL and no `x-stape-*` header anywhere
  - the webhook path is `/trackr/wp`
- **Plugin API:** `GET /api/v1/plugin/container` with `Authorization: Bearer ctk_…` (looked up by
  `sha256 = containers.api_key_hash`), and `GET /api/v1/plugin/update` (public).
- **Test commands:**
  - API: `cd api && C:/xampp/php/php.exe artisan test`
  - web: `cd web && npx vitest run`
  - gateway: `cd gateway && go test ./...`
  - plugin: `C:/xampp/php/php.exe api/vendor/bin/phpunit -c wordpress-plugin/phpunit.xml`
  - Docker smoke: `wordpress-plugin/tests/smoke.sh`
- **Production:** no deploy, and no change on the VPS, without the user's OK in chat. Task 16 stops for it.

## Review Focus

1. **A preview server that fails to start:** the tagging server still runs, the container stays `running`, and
   the failure reason sits in `runtime.preview_error`. It never reaches `error`. Test in Task 1.
2. **Free plan request log:** the API returns `retention_days: 0` and `entries: []`, even though the gateway
   recorded requests. Test in Task 3.
3. **Plugin API key authentication:**
   - A deleted container's key returns 401, as does a malformed or missing header.
   - The response never includes the config string or the key.
   - Comparing keys by hash lookup gives the same response for unknown and deleted keys.
   Test in Task 6.
4. **Plugin on WordPress without WooCommerce:** activates with no fatal error, prints the GTM snippet, and pushes
   no ecommerce events. Webhooks with no server URL set never call `wp_remote_post`. Test in Tasks 13 and 15.
5. **Docs language parity:** every docs key exists in en.json and bn.json with the same placeholders, and
   `/bn/docs/*` pages carry hreflang back to English. Test in Task 9.

---

### Task 0: Branch

- [ ] **Step 1:** In the worktree on `deploy-vps` run `git switch -c qa-fixes-and-wp-plugin && git merge --no-edit main`.
  Expected: a merge commit bringing in `docs/superpowers/specs/2026-12-13-qa-fixes-and-wordpress-plugin-design.md` and this plan.

---

### Task 1: Preview server per container (API runtime)

**Files:**
- Modify: `api/app/Services/Runtime/DockerProvisioner.php`, `api/app/Services/Gateway/GatewayRoutes.php`
- Create: `api/app/Console/Commands/EnsurePreviewServers.php`
- Test: `api/tests/Feature/DockerProvisionerTest.php`, `api/tests/Feature/GatewayRoutesTest.php`

**Interfaces:**
- Produces:
  - `DockerProvisioner::previewName(string $publicId): string`, which returns `"trackr-{$publicId}-preview"`.
  - `DockerProvisioner::ensurePreview(Container $c): void`, which starts only the preview server.
  - `runtime` gains `preview_port` (int) or `preview_error` (string).
  - Gateway route payloads gain `role` (`"tagging"` | `"preview"`).
  - The preview host route: host = `{public_id}-preview.{ingress_host}`, `role: preview`, `tls: allow`,
    `domain_state: active`, upstream = the preview address. It is routed only while the container route has a
    non-empty upstream and `preview_port` is set.

- [ ] **Step 1: Write failing tests in `DockerProvisionerTest`** (use `FakeDocker::install()` as the existing tests do):
  - `test_provision_starts_a_preview_server_beside_the_tagging_server`: two `run` calls. The second has
    `--name trackr-{id}-preview`, `-e RUN_AS_PREVIEW_SERVER=true`, the same `--env-file` config, the same
    `--memory`, and `--label trackr.role=preview`. `runtime.preview_port` is set and status is `running`.
  - `test_preview_failure_keeps_the_container_running`: FakeDocker fails the preview `run`. Status is `running`,
    `runtime.preview_error` is non-empty with the config scrubbed, and there's no `preview_port`.
  - `test_deprovision_removes_both_containers`: `removeIfExists` is called for `trackr-{id}` and `trackr-{id}-preview`.
  - `test_ensure_preview_starts_only_the_preview`: one `run` call, for the preview.
- [ ] **Step 2:** Run `C:/xampp/php/php.exe artisan test --filter=DockerProvisionerTest`. Expected: the 4 new tests FAIL.
- [ ] **Step 3: Implement in `DockerProvisioner`.**
  - After the tagging server is healthy, start the preview on a free port from the same `PortAllocator`. Run it
    with `--label trackr.role=preview` and the same network, env file, limits and restart policy, plus
    `-e RUN_AS_PREVIEW_SERVER=true`. Leave out `PREVIEW_SERVER_URL`.
  - Wait for health with the existing `waitUntilHealthy`.
  - Merge `preview_port` or `preview_error` into the runtime passed to `transition(... Running ...)`.
  - `deprovision()` removes both containers.
  - `ensurePreview()` removes the old preview, starts a new one, and saves the runtime, without touching the
    status.
  - Update the class doc comment: the preview server now exists.
- [ ] **Step 4: Write failing tests in `GatewayRoutesTest`:**
  - `test_running_container_with_preview_publishes_the_preview_host`: the route for `{id}-preview.{ingress}` has
    `role=preview` and an upstream that uses `DockerProvisioner::address(previewName or id, preview_port)`, with
    the same reach rules as tagging. In network mode the upstream is `trackr-{id}-preview:8080`.
  - `test_no_preview_route_without_preview_port`.
  - `test_tagging_routes_carry_role_tagging`.
- [ ] **Step 5:** Implement in `GatewayRoutes`. `hostsFor()` and `publishContainer()` include the preview host,
  `forget` removes it when the container stops, and `routeFor()` adds `role`.
- [ ] **Step 6: Create the `containers:ensure-preview` artisan command.** For every `running` container with no
  `runtime.preview_port`, it calls `ensurePreview()` and then `publishContainer()`. It prints one line per
  container.
  - Test `test_ensure_preview_command_covers_running_containers_only` in `DockerProvisionerTest`.
- [ ] **Step 7:** Run `C:/xampp/php/php.exe artisan test`. Expected: all pass.
- [ ] **Step 8:** Commit: `api: a GTM preview server beside each tagging server, routed at <id>-preview`.

---

### Task 2: Gateway request log and preview handling (Go)

**Files:**
- Create: `gateway/internal/reqlog/log.go`, `gateway/internal/reqlog/log_test.go`
- Modify: `gateway/internal/routes/table.go` (Route gets `Role string \`json:"role"\``), `gateway/internal/proxy/handler.go`, `gateway/internal/proxy/handler_test.go`, `gateway/cmd/gateway/main.go`

**Interfaces:**
- Produces:
  - `reqlog.Entry{T int64 /*unix ms*/; Method, Path, Host string; Status int; DurMs float64; Bytes int64; Event string}`.
    JSON keys: `t, m, p, h, s, d, b, e`.
  - `reqlog.New(rdb *redis.Client) *Log`, `(*Log).Record(publicID string, e Entry)` (non-blocking),
    `(*Log).Flush(ctx) error`, `(*Log).Run(ctx, every time.Duration, onError ...func(error))`.
  - Redis list `gw:log:{public_id}`: LPUSH newest first, `LTRIM 0 999`, `EXPIRE 11 days`.
  - Proxy: `proxy.Options{Counter Counter; Recorder Recorder}` and `NewWithOptions(t, log, opts)`, where
    `Recorder interface{ Record(string, reqlog.Entry) }`. `NewWithCounter` stays as a wrapper.

- [ ] **Step 1: Write failing tests in `reqlog/log_test.go`** (miniredis):
  - `TestFlushPushesNewestFirstAndTrims`: record 1,005 entries, flush. `LLEN` is 1000 and the head is the last one recorded.
  - `TestRecordNeverBlocks`: with the buffer full, Record returns, the entry is dropped, and the drop counter goes up.
  - `TestFlushErrorKeepsNothingAndDoesNotPanic`: miniredis closed, so Flush returns an error.
  - `TestEntryJSONHasNoIPOrQuery`: a marshalled entry has exactly the keys `t,m,p,h,s,d,b,e`.
- [ ] **Step 2:** Run `go test ./internal/reqlog/`. Expected: FAIL (package missing).
- [ ] **Step 3:** Implement `reqlog`. Use a buffered channel of 4,096 entries and a single drain on each Flush.
  Pipeline LPUSH, LTRIM and EXPIRE per container. Model it on `usage.Counter`.
- [ ] **Step 4: Write failing tests in `handler_test.go`:**
  - `TestProxiedRequestIsRecorded`: path, status and GA4 `en` are recorded, with no query.
  - `TestGatewayAnswersAreNotRecorded`: unknown host, blocked, and not running.
  - `TestPreviewRouteIsNeitherCountedNorRecorded`: a route with `Role: "preview"` is proxied, but the counter and
    recorder are not called.
- [ ] **Step 5:** Implement in `handler.go`. Record after the upstream responds, using `statusRecorder` values.
  Skip both the counter and the recorder when `route.Role == "preview"`.
- [ ] **Step 6:** Wire `reqlog.New(rdb)` in `main.go` beside the meter, `Run` every 2s with a final flush.
- [ ] **Step 7:** Run `go test ./...`. Expected: PASS.
- [ ] **Step 8:** Commit: `gateway: privacy-safe request log per container; preview traffic is not metered`.

---

### Task 3: Request log API and first-request signal

**Files:**
- Create:
  - `api/app/Services/Usage/RequestLogSource.php` (interface)
  - `RedisRequestLogSource.php`, `InMemoryRequestLogSource.php`
  - `api/app/Http/Controllers/Api/RequestLogController.php`
  - migration `2026_12_14_100000_add_first_request_at_to_containers.php`
  - Test: `api/tests/Feature/RequestLogTest.php`
- Modify:
  - `api/app/Providers/AppServiceProvider.php`: bind by the same config switch as `UsageSource`
  - `api/routes/api.php`
  - `api/app/Services/Usage/UsageRollup.php`: set `first_request_at` the first time a container has requests
  - `api/app/Http/Resources/ContainerResource.php`: add `first_request_at`

**Interfaces:**
- Consumes: Task 2's Redis list format.
- Produces:
  - `RequestLogSource::latest(string $publicId, int $limit = 1000): array` returns decoded entries, newest first.
  - `GET /api/v1/containers/{container}/requests` (auth:sanctum, `authorize('view', $container)`,
    throttle 60,1) returns
    `{retention_days:int, entries:[{at:ISO8601, method, path, host, status, duration_ms, bytes, event|null}]}`.

- [ ] **Step 1: Write failing tests in `RequestLogTest`:**
  - `test_pro_container_sees_entries_within_three_days`: entries at now-1d and now-4d. Only now-1d is returned,
    and `retention_days=3`.
  - `test_business_keeps_ten_days`.
  - `test_free_plan_gets_no_entries` (Review Focus 2).
  - `test_other_workspace_cannot_read_the_log`: 403.
  - `test_rollup_sets_first_request_at_once`: it's set on the first rollup with requests and unchanged on the next.
- [ ] **Step 2:** Run `--filter=RequestLogTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the source classes, the controller, the migration, the rollup hook and the resource
  field.
- [ ] **Step 4:** Run the full API suite. Expected: all pass.
- [ ] **Step 5:** Commit: `api: request log endpoint filtered by plan retention; first_request_at`.

---

### Task 4: Activity log gaps (#13) and domain count (#9)

**Files:**
- Modify:
  - `api/app/Observers/DomainObserver.php`
  - `api/app/Http/Controllers/Api/ContainerController.php`: the `store` config-set entry, and the `withCount`
    on the containers index
  - `web/app/pages/app/activity.vue`: labels
- Test: `api/tests/Feature/DomainVerificationTest.php`, `api/tests/Feature/ContainerTest.php`

**Interfaces:**
- Produces three new audit actions:
  - `domain.active`: a custom domain reaches Active, meaning it's verified and its certificate is issued. Props
    `['host']`.
  - `domain.certificate_failed`: status becomes AcmeFailed. Props `['host']`.
  - `container.config_set`: on create when `gtm_config` is given.
- `domains_count` counts `kind = custom` only.

- [ ] **Step 1: Write failing tests:**
  - `test_activation_records_domain_active`: the simulated issuer path, and builtin domains record nothing.
  - `test_acme_failure_records_certificate_failed`.
  - `test_create_with_config_records_config_set`.
  - `test_domains_count_excludes_builtin`: a container with 1 custom and 1 builtin domain gives `domains_count` 1.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. In `DomainObserver::updated`, when `status` changed and `kind === 'custom'`, call
  `AuditLog::record(...)` with the container's workspace. In `store`, add `container.config_set`. Use
  `withCount(['domains' => fn ($q) => $q->where('kind','custom')])`.
- [ ] **Step 4:** In `activity.vue` add the labels:
  - `domain.active`: "Domain verified, HTTPS ready"
  - `domain.certificate_failed`: "HTTPS certificate failed"
  - `container.config_set`: "Set the GTM config"
- [ ] **Step 5:** Run the API and web suites. Expected: all pass.
- [ ] **Step 6:** Commit: `api: log domain verified, certificate failed and config set; count custom domains only`.

---

### Task 5: Settings and platform info (WhatsApp, BDT rate)

**Files:**
- Modify:
  - `api/app/Support/SettingsRegistry.php`
  - `api/app/Http/Controllers/Api/PlatformController.php`
  - `api/app/Http/Resources/PlanResource.php`: expose `bdt: {month, year}` for display, computed
  - `web/app/pages/admin/settings.vue`
  - `web/app/composables/usePlatform.ts`
- Test: `api/tests/Feature/SettingsTest.php` (or the existing settings test file), `api/tests/Feature/CatalogTest.php` (or the existing plans test)

**Interfaces:**
- Produces:
  - Setting `company.whatsapp`: string, nullable, rule `regex:/^\+?[0-9 ]{8,20}$/`.
  - Setting `billing.bdt_per_usd`: numeric, default 122, between 1 and 1000.
  - `GET /api/v1/platform` adds `company.whatsapp` (null when empty) and `bdt_per_usd`.
  - `PlanResource.bdt.{month,year}`: the plan's admin BDT price if set, otherwise
    `round(usd × rate / 10) × 10`, in whole taka.
  - A shared `App\Support\BdtPrice::for(Plan $p, string $interval): ?int`, which `BillingController` also uses
    so the picker and the homepage agree.

- [ ] **Step 1: Write failing tests:**
  - `test_whatsapp_setting_validates_and_appears_on_platform`.
  - `test_plan_bdt_falls_back_to_rate`: Pro month, no admin BDT, rate 122 gives 2440.
  - `test_plan_bdt_prefers_admin_price`.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. Point `BillingController`'s existing `bdt` block at `BdtPrice`.
- [ ] **Step 4:** Add "WhatsApp support number" to the admin Company card and "BDT per USD (display)" to the
  admin page beside billing. Add the new fields to the platform composable's type.
- [ ] **Step 5:** Run both suites. Expected: all pass.
- [ ] **Step 6:** Commit: `api,web: WhatsApp support number and BDT display rate`.

---

### Task 6: Plugin API (container info and update feed)

**Files:**
- Create:
  - `api/app/Http/Middleware/ContainerApiKey.php`
  - `api/app/Http/Controllers/Api/PluginController.php`
  - `api/resources/wp-plugin.json`: `{version, download_url, requires, tested, changelog}`, written by Task 15's build
- Modify: `api/routes/api.php`, `api/bootstrap/app.php` (middleware alias `container_key`)
- Test: `api/tests/Feature/PluginApiTest.php`

**Interfaces:**
- Produces:
  - `GET /api/v1/plugin/container` (middleware `container_key`, `throttle:60,1`) returns
    `{public_id, name, status, region, plan, builtin_url, server_url, custom_domains:[host]}`. `server_url` is
    the first active custom domain, else the built-in URL, with `https://`.
  - `GET /api/v1/plugin/update` (`throttle:60,1`) returns the JSON file's contents.

- [ ] **Step 1: Write failing tests:**
  - `test_valid_key_returns_container_info_without_secrets`: no `gtm_config`, `api_key` or `api_key_hash` keys.
  - `test_server_url_prefers_active_custom_domain`.
  - `test_unknown_malformed_missing_or_deleted_key_is_401_with_same_body` (Review Focus 3).
  - `test_update_feed_returns_version`.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. The middleware reads the Bearer token, requires the `ctk_` prefix, looks up
  `hash('sha256', $token)` against `api_key_hash` (soft-deleted excluded), and binds the container on the
  request.
- [ ] **Step 4:** Run the API suite. Expected: all pass.
- [ ] **Step 5:** Commit: `api: plugin API, container info by API key and plugin update feed`.

---

### Task 7: Container page and new-container fixes (#5, #7, #8, #10, setup checklist, plugin link)

**Files:**
- Create:
  - `web/app/components/app/AppKeyReveal.vue`
  - `web/app/components/app/AppRequestsPanel.vue`
  - `web/app/components/app/AppGtmSnippet.vue`
  - `web/app/utils/setup-steps.ts`
  - `web/app/utils/gtm-snippet.ts`
  - `web/app/data/docs/steps.ts`: the docs slug map `DOC_STEPS: {key, slug}[]`, in the order listed under
    Interfaces. Task 9 consumes it.
  - `api/database/migrations/2026_12_14_110000_add_setup_progress_to_containers.php`
- Modify:
  - `web/app/pages/app/containers/[id].vue`, `web/app/pages/app/containers/new.vue`
  - `web/app/utils/types.ts`
  - `api/app/Http/Controllers/Api/ContainerController.php`: new `setup` action
  - `api/app/Http/Resources/ContainerResource.php`: add `setup_progress`
  - `api/routes/api.php`
- Test:
  - `web/tests/unit/setup-steps.test.ts`, `web/tests/unit/gtm-snippet.test.ts`
  - `api/tests/Feature/ContainerTest.php`

**Interfaces:**
- Consumes: `first_request_at` (Task 3), `GET …/requests` (Task 3).
- Note: the BDT rule in Global Constraints refines the spec's "rate, default 122". Plans already carry
  admin-set `price_bdt_*` values, so those take priority, and the rate is the fallback.
- Produces:
  - `PATCH /api/v1/containers/{container}/setup` with `{step: string in SETUP_MANUAL_STEPS, done: bool}`
    (authorize `update`), stored in `containers.setup_progress` JSON.
  - `setupSteps(c: Container): {key, title, done, auto: boolean, docs: string}[]` builds 7 items. The keys
    `gtm_server`, `container`, `domain`, `server_url`, `meta`, `install` and `test` match the docs slugs in
    Task 9. These tick themselves:
    - `container`: always done
    - `domain`: an active custom domain
    - `gtm_server`: `has_config`
    - `install`: `first_request_at` is set
    `server_url`, `meta` and `test` are manual, from `setup_progress`.
  - `gtmSnippet(serverUrl: string, gtmId: string): {head: string, body: string}` loads
    `${serverUrl}/gtm.js?id=${gtmId}` and `${serverUrl}/ns.html?id=${gtmId}`. It rejects IDs not matching
    `/^GTM-[A-Z0-9]{4,10}$/`.

- [ ] **Step 1: Write failing unit tests:**
  - `setup-steps.test.ts`: the ticking rules above, the order, and a docs link for each.
  - `gtm-snippet.test.ts`: the URLs use the server URL, there's no googletagmanager.com, and a bad ID throws.
- [ ] **Step 2:** Write the failing API test `test_setup_progress_toggles_manual_steps_only`: an unknown or auto
  step gives 422.
- [ ] **Step 3:** Run them. Expected: FAIL.
- [ ] **Step 4:** Implement the utils, the migration, the endpoint and the resource field.
- [ ] **Step 5: Update `[id].vue`:**
  - The checklist renders `setupSteps`, with checkboxes for manual steps and "How?" links to `/docs/{slug}`.
  - Server URL hint (#7): "In GTM: Admin → Container Settings → Server container URLs → Add URL, then paste:"
  - An `AppGtmSnippet` card (#5). It takes a GTM web container ID input, saved in `localStorage` per container,
    and shows copyable head and body snippets. It's shown when a server URL exists.
  - API key card (#10): text "For the Trackr BD WordPress plugin", a link "Download the WordPress plugin"
    (`/downloads/trackr-bd.zip`), and `rotateKey()` shows `AppKeyReveal`.
  - `AppRequestsPanel` (Task 3 endpoint) gets a table, auto-refresh every 10 s while visible, an empty state,
    and a Free-plan upgrade hint.
- [ ] **Step 6: Update `new.vue`:**
  - The key display uses `AppKeyReveal`. It has a download link (`.txt` via a Blob, with the file name
    `trackr-{public_id}-api-key.txt`) and an "I've saved this key" checkbox that's required before
    "Go to container" is enabled.
  - #8: after create, poll `GET /containers/{id}` every 3 s, for at most 2 min, until `status==='running'`.
    Until then the badge shows the live status and the heading says "{name} is starting…". "is ready" and
    "live now" appear only when running. On `error`, show the reason.
  - #11: the Global region card description is "Recommended for Bangladesh & Asia".
- [ ] **Step 7:** Run the web and API suites. Expected: all pass.
- [ ] **Step 8:** Commit: `web: self-checking setup steps, first-party GTM snippet, exact server URL path, key safety net, requests panel, status while starting`.

---

### Task 8: Help everywhere and the plan-picker support link

**Files:**
- Create: `web/app/components/app/AppHelpMenu.vue`, `web/app/utils/support.ts`
- Modify: `web/app/components/app/AppShell.vue` (Help icon button before the theme toggle), `web/app/components/app/AppPlanPanel.vue` (L227)
- Test: `web/tests/unit/support.test.ts`

**Interfaces:**
- Consumes: `usePlatform()` → `company.support_email`, `company.whatsapp` (Task 5).
- Produces: `supportLinks(p): {docs: '/docs', email?: string /*mailto:*/, whatsapp?: string /*https://wa.me/<digits>*/}`.

- [ ] **Step 1:** Write the failing test. The WhatsApp link strips spaces and `+`, and there's no WhatsApp link
  when the number is empty.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement the util and the menu (Docs, Email support, WhatsApp). In the plan picker, "Contact
  support to upgrade" links to the email and WhatsApp.
- [ ] **Step 4:** Run the web suite. Expected: PASS.
- [ ] **Step 5:** Commit: `web: Help menu and real support links`.

---

### Task 9: Public docs in English and Bangla (#3, #5)

**Files:**
- Create:
  - `web/app/pages/docs/index.vue`, `web/app/pages/docs/[slug].vue`
  - `web/app/components/docs/DocsLayout.vue`: side menu, prev/next
- Modify:
  - `web/i18n/locales/en.json` and `bn.json`: a `docs.*` tree
  - `web/nuxt.config.ts`: the `pages:extend` hook keeps i18n for `/docs*`; prerender `/docs/**` and `/bn/docs/**`
  - `web/app/components/landing/SiteHeader.vue` and `SiteFooter.vue`: "Docs" links
  - `web/tests/e2e/seo.spec.ts`
- Test: `web/tests/unit/docs.test.ts`, the existing `web/tests/unit/i18n.test.ts` (parity)

**Interfaces:**
- Consumes: `DOC_STEPS` from `web/app/data/docs/steps.ts`, created in Task 7. It maps the keys `gtm_server`,
  `container`, `domain`, `server_url`, `meta`, `install` and `test` to the URL slugs
  `create-gtm-server-container`, `create-trackr-container`, `connect-domain`, `point-gtm-to-domain`,
  `add-meta`, `install-on-your-site` and `test-and-go-live`.
- Content (EN, translated fully to BN): the spec's §3 steps 1–7, using the app's real labels. That includes:
  - the cPanel and Cloudflare notes
  - the "Google Tag Manager: Web Container" client and the first-party snippet
  - importing the Trackr Webhook Client (Task 12)
  - the CAPI tag trigger "Client Name equals GA4 or Trackr Webhook Client"
  - the Meta Pixel with the same event ID
  - the WordPress plugin path
  - Test events and Preview
  - Global recommended for Bangladesh

- [ ] **Step 1: Write the failing `docs.test.ts`:**
  - Every slug in `steps.ts` has `docs.steps.<key>.title` and `.body` in en and bn.
  - The 7 slugs are unique and in order.
  - `setupSteps` docs links resolve to known slugs.
- [ ] **Step 2:** Run `npx vitest run tests/unit/docs.test.ts`. Expected: FAIL.
- [ ] **Step 3:** Implement the pages and layout. The head (canonical, hreflang en/bn, `useSeoMeta`) follows
  `app/pages/index.vue`. Then write the EN content and the BN translation.
- [ ] **Step 4:** Update `seo.spec.ts`: the sitemap includes `/docs/*` and `/bn/docs/*`. Change the old "no /bn/
  paths" assertion to allow `/bn/docs` and `/bn` only.
- [ ] **Step 5:** Run `npx vitest run`. Then run `npx nuxi build`, and expect the prerender to list the 16 docs
  routes. Expected: PASS.
- [ ] **Step 6:** Commit: `web: setup guide at /docs in English and Bangla`.

---

### Task 10: Homepage pricing, region and copy fixes (#4, #11, #12, #14 copy)

**Files:**
- Modify:
  - `web/app/data/landing/plans.ts`: add `usdMonth` 0/20/100 and `usdYear` 0/200/1000
  - `web/app/components/landing/Plans.vue`
  - `web/app/data/landing/compare.ts`
  - `web/app/components/landing/{Limits,Personas,Security,HowItWorks,Tour}.vue`
  - `web/app/data/landing/regions.ts`
  - `web/i18n/locales/en.json`, `bn.json`
- Test: `web/tests/unit/plans-price.test.ts`, the existing `limits.test.ts`, `regions.test.ts`, `i18n.test.ts`

**Interfaces:**
- Consumes: `usePlatform().bdt_per_usd` (Task 5) on the client, falling back to 122 for the prerendered HTML.
- Produces: `bdtFor(usd: number, rate: number): number` (rounded to ৳10) in `plans.ts`.

- [ ] **Step 1: Write the failing `plans-price.test.ts`:**
  - `usdMonth`/`usdYear` equal the `amount_cents` in `api/database/seeders/CatalogSeeder.php`, read as text with a regex.
  - `bdtFor(20, 122) === 2440`.
  - No en/bn string contains "announced at launch", and the key `plans.pricingAtLaunch` is gone.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3: Implement the plans and copy changes:**
  - Plan cards show "$20/mo · ≈ ৳2,440" and the logs line (3/10 days, "Request log").
  - `plans.title` becomes "Limits first. Simple monthly pricing." (and a BN equivalent).
  - Remove `common.atLaunch` badges where the feature now exists: overage policy, regions, security items.
    Remove `compare.cells.proPriceAtLaunch` in favour of "$20/mo".
  - Update `LIMIT_POLICY.status` and its test to drop 'at launch'.
- [ ] **Step 4: Implement the region and mock-up changes:**
  - Global in `regions.ts` and the region i18n gets "Recommended for Bangladesh & Asia". The FAQ region answer
    drops "available at launch".
  - #12: in `HowItWorks.vue` L78 and `Tour.vue` L7-10, `app.trackr.bd/app…` becomes `trackr.bd/app…`.
  - Check the live sign-in page footer. If it still shows 2025, find the source (cached prerender or a
    different component) and fix it there.
- [ ] **Step 5:** Run `npx vitest run`. Expected: PASS.
- [ ] **Step 6:** Commit: `web: one price list with BDT, Global recommended for Bangladesh, homepage copy fixes`.

---

### Task 11: Plugin fork — copy, rename, remove Stape services

**Files:**
- Create: `wordpress-plugin/trackr-bd/**`, copied from the unpacked `gtm-server-side.2.3.12.zip`
- Remove, inside the fork:
  - `customer-loader-{cron,handler,options-watcher}`
  - `same-origin-proxy`
  - `api-data-manager-ingest`, `handler-data-manager-ingest`, `data-manager-ingest-cron`
  - `admin-settings-customer-match`
  - `assets/js/service-worker-patch.js`
- Create: `wordpress-plugin/tests/no-stape.sh`

**Interfaces:**
- Produces the fork with:
  - prefix `Trackr_BD_` (autoloader maps `Trackr_BD_X_Y` to `includes/class-trackr-bd-x-y.php`)
  - option prefix `trackr_bd_`, text domain `trackr-bd`
  - hooks `trackr_bd`, `trackr_bd_admin`, `trackr_bd_frontend`
  - event name suffix option kept but off by default, with suffix `_trackr`
  - cookie `_trackr_cart_state_token`

- [ ] **Step 1:** Write `no-stape.sh`. It fails if `grep -rniE 'stape\.io|x-stape|api\.app\.stape|_sbp|stape'`
  matches anything except the GPL credit lines in `trackr-bd.php` header and `readme.txt`, and it runs
  `php -l` on every PHP file.
- [ ] **Step 2:** Copy the plugin and run `no-stape.sh`. Expected: FAIL, with many matches.
- [ ] **Step 3: Rename and remove.**
  - Rename the files, classes, constants, options, hooks and text domain.
  - Remove the files listed above and their `add_action` registrations in the main file.
  - Apply the ADAPT edits from the plugin map:
    - in `helpers`: drop the Stape parse/endpoint/scrambling functions; the webhook header becomes
      `x-trackr-plugin-version`
    - in `tracking-code`: keep only the standard snippet and the consent loader, loading from the container URL
      or googletagmanager.com
    - in `admin-settings`, `admin-settings-general`, `admin-settings-webhooks`, `admin-ajax` and
      `admin-assets`: remove the Stape bits
    - drop the Customer Match tab from the template
    - make `plugin-upgrade` a no-op scaffold
    - in the deactivate class, keep only the cleanup that's still valid
  - Write `readme.txt` with the GPL credit and the main header ("Plugin Name: Trackr BD – Server-side Tracking",
    "Author: Trackr BD", the credit line, `License: GPL-2.0+`). Keep `LICENSE.txt`.
- [ ] **Step 4:** Run `no-stape.sh`. Expected: PASS, with no matches and all files passing lint.
- [ ] **Step 5:** Commit: `plugin: fork Stape Conversion Tracking 2.3.12 as Trackr BD (GPL-2.0+), Stape services removed`.

---

### Task 12: sGTM "Trackr Webhook Client" template

**Files:**
- Create: `wordpress-plugin/sgtm-templates/trackr-webhook-client.tpl`, `wordpress-plugin/sgtm-templates/test/harness.mjs`
- Test: `node wordpress-plugin/sgtm-templates/test/harness.mjs`

**Interfaces:**
- Consumes: the plugin webhook body `{event, event_id, ecommerce{transaction_id,value,currency,items[]}, user_data{email, phone, first_name, last_name, city, postcode, country}, cookies{_fbp,_fbc,...}, client_id, user_agent, ip}`.
  The plugin adds `event_id`, `user_agent` and `ip` (the shopper's IP from the order) in Task 13.
- Produces: a client that claims `POST` on `/trackr/wp` and runs the container with one event. The event has:
  - `event_name`: `purchase`, `refund`; `order_paid` and `order_completed` map to `purchase`
  - `event_id`, `transaction_id`, `value`, `currency`, `items`
  - `user_data.email_address`, `user_data.phone_number`, and `user_data.address.{first_name,last_name,city,postal_code,country}`
  - `x-fb-ck-fbp`, `x-fb-ck-fbc`, `ip_override`, `user_agent`, `client_id`
  It responds 200 `{"ok":true}`. It's a GTM template file with `___INFO___`, `___TEMPLATE_PARAMETERS___` (path,
  default `/trackr/wp`), `___SANDBOXED_JS_FOR_SERVER___`, `___SERVER_PERMISSIONS___` and `___TESTS___`.

- [ ] **Step 1:** Write `harness.mjs`, which loads the sandboxed JS with stubbed `require()` APIs (`claimRequest`,
  `getRequestPath`, `getRequestMethod`, `getRequestBody`, `JSON`, `runContainer`, `returnResponse`,
  `setResponseBody`, `setResponseStatus`). Cases:
  - a purchase body maps to the event above
  - GET or another path is not claimed
  - invalid JSON gives 400 and no runContainer
  - `order_completed` maps to `purchase`
- [ ] **Step 2:** Run `node …/harness.mjs`. Expected: FAIL (no template).
- [ ] **Step 3:** Write the template.
- [ ] **Step 4:** Run the harness. Expected: PASS.
- [ ] **Step 5:** Commit: `plugin: Trackr Webhook Client sGTM template`.

---

### Task 13: Plugin features — event_id, 880 phones, Purchase timing, webhook path, no-WooCommerce safety

**Files:**
- Modify (in `wordpress-plugin/trackr-bd/includes/`):
  - `class-trackr-bd-helpers.php`, `class-trackr-bd-wc-helpers.php`
  - the `class-trackr-bd-event-*.php` files
  - the `class-trackr-bd-webhook-*.php` files
  - `class-trackr-bd-admin-settings-webhooks.php`
  - `assets/js/javascript.js`
- Create: `wordpress-plugin/phpunit.xml`, `wordpress-plugin/tests/bootstrap.php` (WP function stubs), `wordpress-plugin/tests/HelpersTest.php`

**Interfaces:**
- Produces:
  - `Trackr_BD_Helpers::normalize_bd_phone(string $raw): string`:
    - `01712-345678`, `+8801712345678`, `8801712345678` and `1712345678` all become `8801712345678`
    - non-BD numbers stay digits only (`+44 20 7946 0958` becomes `442079460958`)
    - an empty string stays empty
  - `Trackr_BD_Helpers::event_id(string $event, string $seed = ''): string`. When seeded it's deterministic,
    for example `purchase` with order 123 gives `purchase_123`. Unseeded, it's random and safe to use as a JS
    string.
  - Every dataLayer ecommerce event has `event_id`. Purchase uses `purchase_{order_id}`, and the server webhook
    uses the same.
  - Option `trackr_bd_purchase_timing`, `checkout` (default) or `confirmed`:
    - `checkout`: the browser purchase is pushed and the `woocommerce_new_order` webhook is sent.
    - `confirmed`: no browser `purchase` event and no new-order webhook. The processing and completed webhooks
      send `purchase`, each order once, through order meta `_trackr_bd_purchase_sent`.
    - Refund is always sent.
  - The webhook URL is `rtrim(server_url,'/').'/trackr/wp'`. No request is sent when the server URL is empty.
  - Webhook body: add `event_id`, `user_agent` and `ip`. Phones are normalised in `user_data`.
  - Every WooCommerce-dependent class returns early when `class_exists('WooCommerce')` is false.

- [ ] **Step 1: Write failing `HelpersTest`:**
  - the phone cases above
  - the event_id format
  - `webhook_url('')` is null and `webhook_url('https://d.x.com/')` is `https://d.x.com/trackr/wp`
- [ ] **Step 2:** Run `C:/xampp/php/php.exe api/vendor/bin/phpunit -c wordpress-plugin/phpunit.xml`. Expected: FAIL.
- [ ] **Step 3:** Implement the helpers. Then wire event_id into the PHP-rendered events and `javascript.js`
  (`crypto.randomUUID()` fallback), add the timing option to the Webhooks tab ("When should Meta count a
  Purchase?"), and add the WooCommerce guards.
- [ ] **Step 4:** Run the plugin tests and `no-stape.sh`. Expected: PASS.
- [ ] **Step 5:** Commit: `plugin: event IDs for deduplication, 880 phone format, Purchase timing setting, /trackr/wp webhooks`.

---

### Task 14: Plugin — Connect with API key and self-hosted updates

**Files:**
- Create: `wordpress-plugin/trackr-bd/includes/class-trackr-bd-connect.php`, `class-trackr-bd-updater.php`
- Modify: the general settings tab, the main file registration
- Test: `wordpress-plugin/tests/ConnectTest.php`, `UpdaterTest.php`

**Interfaces:**
- Consumes: Task 6 endpoints. The API base is the constant `TRACKR_BD_API`, default `https://api.trackr.bd`,
  filterable through `trackr_bd_api_base`.
- Produces:
  - `Trackr_BD_Connect::fetch(string $key): array|WP_Error` calls `/api/v1/plugin/container`. On success it
    saves `trackr_bd_web_container_url = server_url` and shows the name, status and region. The key is stored in
    option `trackr_bd_api_key` (autoload no) and never printed back in full; the form shows `••••last4`.
  - `Trackr_BD_Updater` hooks `pre_set_site_transient_update_plugins` and `plugins_api`, reads
    `/api/v1/plugin/update` with a 12 h transient cache, and offers an update when
    `version_compare(remote, TRACKR_BD_VERSION, '>')`.

- [ ] **Step 1: Write failing tests** with stubbed `wp_remote_get`:
  - a 200 response saves the URL
  - a 401 returns a WP_Error with the message "That API key wasn't accepted"
  - a newer remote version adds a response entry
  - the same version adds nothing
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement the classes and the "Connect" button with an admin-ajax handler and nonce.
- [ ] **Step 4:** Run them. Expected: PASS.
- [ ] **Step 5:** Commit: `plugin: connect with the container API key; updates from trackr.bd`.

---

### Task 15: Plugin build, download and Docker smoke test

**Files:**
- Create: `scripts/build-wp-plugin.sh`, `wordpress-plugin/tests/smoke.sh`, `wordpress-plugin/tests/docker-compose.yml`
- Generated (committed): `web/public/downloads/trackr-bd.zip`, `web/public/downloads/trackr-webhook-client.tpl`, `api/resources/wp-plugin.json`

- [ ] **Step 1: Write `build-wp-plugin.sh`.** It reads the version from the main file header, zips `trackr-bd/`
  with the folder at the root, copies the `.tpl`, and writes `wp-plugin.json` with:
  - `version`
  - `download_url: "https://trackr.bd/downloads/trackr-bd.zip"`
  - `requires: "5.8"`, `tested: "6.7"`, `requires_php: "7.4"`
  - `changelog`
- [ ] **Step 2: Write `smoke.sh`.** Using docker-compose with WordPress and MariaDB plus wp-cli, it does:
  1. Install WordPress, activate `trackr-bd` without WooCommerce, and assert there are no PHP warnings in the
     debug log and the GTM snippet is in the home HTML.
  2. Install and activate WooCommerce, create a product, and assert `view_item` with `event_id` in the product
     page HTML.
  3. Point the webhooks at a local request-catcher container and create an order with `wc` CLI. Assert one
     POST to `/trackr/wp` with `event: purchase` and `event_id: purchase_<id>`.
  4. Set timing to `confirmed`, create another order (no POST), and set it to processing (one POST).
  5. Tear down.
- [ ] **Step 3:** Run the build, then `bash wordpress-plugin/tests/smoke.sh`. Expected: all assertions pass,
  exit 0.
- [ ] **Step 4:** The container page link (Task 7) and docs step 6 (Task 9) point at
  `/downloads/trackr-bd.zip` and the `.tpl`. Check both exist in `web/public/downloads`.
- [ ] **Step 5:** Commit: `plugin: build script, downloadable zip and template, Docker smoke test`.

---

### Task 16: Merge and deploy (stops for the user's OK)

- [ ] **Step 1:** Run all suites on the branch: API, web, gateway, plugin unit, `no-stape.sh`, and the template
  harness. Expected: all pass.
- [ ] **Step 2:** Stop. Ask the user to approve the production deploy. Name what restarts: the gateway, API,
  queue, scheduler and web. The tagging servers are not restarted, and preview servers are added beside them.
- [ ] **Step 3: Deploy on approval.**
  1. Merge into `deploy-vps` and push. Fast-forward `main` to it and push, only if the user agrees.
  2. Back up the DB.
  3. Pull on the VPS. Rebuild the api and gateway images there. Build the web image on the old server and
     transfer it. `up -d` the app services and gateway.
  4. Run `migrate`, `queue:restart` and `php artisan containers:ensure-preview`.
- [ ] **Step 4: Verify in production.**
  - `https://gjq57ggz.global.trk.trackr.bd/gtm/debug` and `https://data.omnikrate.com/gtm/debug` no longer
    return 500.
  - `/docs` and `/bn/docs` give 200.
  - `/downloads/trackr-bd.zip` gives 200.
  - `/api/v1/plugin/update` returns the version.
  - The omnikrate container's requests panel shows entries (Free plan: shows the upgrade hint instead).
  - There are no errors in the logs.
