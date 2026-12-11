# Phase 2 (local): Go gateway + Docker runtime Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the simulated runtime with real `gtm-cloud-image` containers in Docker Desktop, reached through a new Go gateway that routes by `Host` using a map Laravel publishes to Redis.

**Architecture:**
- Laravel is the only writer of the Redis bus (`gw:routes` hash + `cfg:updates` channel). It starts and stops containers by shelling out to the `docker` CLI from the `provision` queue.
- The Go gateway (`gateway/`) loads the map at boot, follows updates, and reverse-proxies to `127.0.0.1:{published port}`.
- The database is the source of truth; `gateway:sync` rebuilds Redis from it.

**Tech Stack:**
- Laravel 13 on PHP 8.5, with `predis/predis` and the `Process` facade.
- Go 1.27 with `github.com/redis/go-redis/v9` and `github.com/alicebob/miniredis/v2` (tests only).
- Docker Desktop 29, `redis:7-alpine`.
- `gcr.io/cloud-tagging-10302018/gtm-cloud-image@sha256:59ef3fa649e2aebf831e354d42454cf80700a445bd9199acc3fcdd0a30fa3749`.

**Spec:** `docs/superpowers/specs/2026-12-11-phase2-local-runtime-design.md`

## Global Constraints

- Ports: API 8710, web 3710, **gateway 8780**, **Redis 6379 bound to 127.0.0.1**. 8000, 8001 and 3000 belong to other projects.
- `TRACKING_BASE_DOMAIN=trk.localhost`. `GATEWAY_PUBLIC_SCHEME=http`, `GATEWAY_PUBLIC_PORT=8780`.
- Redis: gateway bus on DB index **2**, with **no key prefix** (Laravel's default prefix must not apply to this connection).
- Bus schema: `gw:schema` = `1`. Route JSON fields are `container`, `state`, `limit_state`, `upstream`, `v`.
  - `state` is one of `awaiting_config | provisioning | running | error | paused | disabled`.
- The GTM config string never appears in process arguments, logs or `status_reason`. It is passed only through a temporary `--env-file`, deleted in `finally`.
- The gateway never logs the client IP or the query string, and never calls Laravel.
- The Docker name is `trackr-{public_id}`. The network is `trackr`. Labels are `trackr.container={public_id}` and `trackr.role=tagging`. No preview container in this phase (spike results). `PREVIEW_SERVER_URL=https://{public_id}-preview.{region_code}.{base}`.
- Plan limits (memory/CPU): free 256m/0.25, pro 512m/1, business 1g/2. `platform.docker.resource_overrides` can relax them locally.
- Readiness: `GET http://127.0.0.1:{port}/healthz` returns 200 within `ready_timeout` = 120 s. A failed readiness check is not retried.
- Existing PHP tests keep `PLATFORM_PROVISIONER=simulated`. The PHP test suite never needs Docker or Redis.
- Commits happen when the user asks, not per task.

## Review Focus

1. A `Host` header with a port or upper case (`QQMC59SW.eu.trk.localhost:8780`) must route like the bare lower-case host. Owned by Task 3.
2. Laravel's global Redis prefix (`trackr-database-`) leaking onto the bus keys would make the gateway see an empty map. Owned by Task 4: assert that the connection prefix is `''`.
3. Docker Desktop not running: provisioning must end in `error` with "Docker is not reachable", not a stack trace or an endless `provisioning`. Owned by Task 5.
4. A container deleted while its provision job runs must not come back to life: no Docker containers left and no route published. Owned by Task 5.
5. A Redis outage while the gateway runs: it keeps serving the last map and recovers without a restart. Owned by Task 2.

---

### Task 1: Spike: boot the sGTM pair and measure

**Files:**
- Modify: `docs/superpowers/specs/2026-12-11-phase2-local-runtime-design.md` (append a "Spike results" section)

**Interfaces:**
- Produces: the measured boot time, idle memory, `/healthz` behaviour with an invalid config, and whether 256m/0.25 boots. Task 5 uses these to set `resource_overrides` defaults.

- [ ] **Step 1:** Run `docker network create trackr` (ignore "already exists").
- [ ] **Step 2:** Start a preview and a tagging container with the fake test config `aWQ9R1RNLVRFU1QxMjM0JmVudj0xJmF1dGg9ZmFrZUF1dGhWYWx1ZQ==`, using the exact flags Task 5 will use (`--memory 256m --cpus 0.25`, published `127.0.0.1::8080`, env file).
- [ ] **Step 3:** Poll `/healthz` once a second. Record the seconds to 200, or the failure, plus `docker stats --no-stream` memory and the last 20 log lines.
- [ ] **Step 4:** Repeat without limits if step 3 failed for time or memory.
- [ ] **Step 5:** Write the results into the spec. Remove both containers.

### Task 2: Gateway: routing table from Redis

**Files:**
- Create: `gateway/go.mod` (module `trackr/gateway`, go 1.27)
- Create: `gateway/internal/routes/route.go`, `gateway/internal/routes/table.go`, `gateway/internal/routes/redis.go`
- Test: `gateway/internal/routes/table_test.go`, `gateway/internal/routes/redis_test.go`

**Interfaces:**
- Produces:
  - `type Route struct { Container, State, LimitState, Upstream string; V int64 }` (JSON tags `container,state,limit_state,upstream,v`).
  - `type Table struct` with:
    - `Lookup(host string) (Route, bool)`, which normalizes: lower-cases and strips `:port`.
    - `Loaded() bool`.
  - `func NewSyncer(rdb *redis.Client, t *Table, log *slog.Logger, resync time.Duration) *Syncer`, with:
    - `(*Syncer) LoadAll(ctx) error`
    - `(*Syncer) Run(ctx)`, which subscribes to `cfg:updates`, applies messages, resyncs on a ticker and reconnects with backoff.
  - Constants `KeyRoutes = "gw:routes"`, `KeySchema = "gw:schema"`, `Channel = "cfg:updates"`, `SchemaVersion = "1"`.
  - `ErrSchemaMismatch`.

- [ ] **Step 1: Write the failing tests:**
  - `TestLookupNormalizesHost`: a route stored under `abc.eu.trk.localhost` is found via `ABC.eu.trk.localhost:8780`.
  - `TestLoadAllReadsHash`: miniredis with `gw:schema=1` and two hash fields gives `Loaded()==true` and both lookups succeed.
  - `TestLoadAllRejectsUnknownSchema`: `gw:schema=2` returns `errors.Is(err, ErrSchemaMismatch)`.
  - `TestUpdateMessageAppliesOneHost`: after `HSET` plus `PUBLISH cfg:updates host`, `Lookup` returns the new upstream within 1 s.
  - `TestDeleteMessageRemovesHost`: after `HDEL` plus a publish, `Lookup` gives `ok == false`.
  - `TestStarMessageReloadsAll`.
  - `TestRedisOutageKeepsLastMap`: close miniredis; `Lookup` still succeeds. Restart it on the same address with a changed upstream and a publish; the change is applied within 3 s.
- [ ] **Step 2:** Run `cd gateway && go test ./internal/routes/...`. Expected: FAIL, the package doesn't exist.
- [ ] **Step 3: Implement.** The table is a `map[string]Route` behind `atomic.Pointer`, replaced copy-on-write. A malformed JSON value is logged and skipped, not fatal.
- [ ] **Step 4:** Run `go test ./internal/routes/... -race`. Expected: PASS.

### Task 3: Gateway: request handler, logs, main

**Files:**
- Create: `gateway/internal/proxy/handler.go`, `gateway/internal/logx/logx.go`, `gateway/cmd/gateway/main.go`
- Test: `gateway/internal/proxy/handler_test.go`

**Interfaces:**
- Consumes: `routes.Table.Lookup`, `routes.Table.Loaded`.
- Produces:
  - `func New(t Lookuper, log *slog.Logger) http.Handler`, where `type Lookuper interface { Lookup(string) (routes.Route, bool); Loaded() bool }`.
  - Env: `GW_LISTEN` (`:8780`), `GW_REDIS_ADDR` (`127.0.0.1:6379`), `GW_REDIS_DB` (`2`), `GW_RESYNC_INTERVAL` (`60s`).

- [ ] **Step 1: Write the failing tests** (table-driven, with an `httptest` upstream that echoes the headers it received):
  - `/_gw/health` returns 503 `not ready` before load, then 200 `ok`, for any host.
  - An unknown host gets 421.
  - `/healthy` on a known host gets 200 `ok` in every state, including `awaiting_config`.
  - `limit_state=blocked` gets 403. State `disabled` gets 403.
  - State `provisioning|error|paused|awaiting_config` gets 503, `Retry-After: 30`, and a JSON body `{"error":"container_not_running","state":"<state>"}`.
  - `running`: proxied. The upstream sees `X-Forwarded-Host`, `X-Forwarded-Proto: http`, `X-Forwarded-For` and `X-Gw-Request-Id` (32 hex characters), and the client gets the same `X-Gw-Request-Id`.
  - `running` with a dead upstream gets 502 and a JSON body `{"error":"upstream_unavailable"}`.
  - The host `QQMC59SW.eu.trk.localhost:8780` routes like the lower-case host.
  - `TestLogLineHasNoIPOrQuery`: a request to `/g/collect?en=page_view&uip=1.2.3.4` from `RemoteAddr 203.0.113.9:5555` produces a log line with `"ga4_event":"page_view"` and `"path":"/g/collect"`, and without `203.0.113.9`, `1.2.3.4` or `uip`.
- [ ] **Step 2:** Run `go test ./internal/proxy/...`. Expected: FAIL.
- [ ] **Step 3: Implement.**
  - One `httputil.ReverseProxy` with `Rewrite`, using `SetXForwarded` and a per-request target.
  - Set `FlushInterval: -1`.
  - `ErrorHandler` writes the 502 JSON.
  - The status recorder wraps `ResponseWriter` for the log line.
- [ ] **Step 4: Implement `main`.**
  - Build the redis client, then `LoadAll` with retry every 2 s until it succeeds.
  - Then `Run` in a goroutine, then `http.Server{ReadHeaderTimeout: 10s}`.
  - SIGINT/SIGTERM triggers `Shutdown` with a 10 s timeout.
- [ ] **Step 5:** Run `go test ./... -race` and `go vet ./...`. Expected: PASS, no vet output.

### Task 4: Laravel: bus, config, schema rebase, domain hooks

**Files:**
- Modify: `api/config/platform.php`, `api/config/database.php` (add the `gateway` redis connection), `api/.env`, `api/.env.example`
- Create: `api/database/migrations/2026_12_11_200000_add_runtime_to_containers.php`
  - Adds `containers.runtime` json nullable.
  - Rewrites `regions.ingress_host` and builtin `domains.host` to the current base, via the `DomainRebaser` service.
- Create: `api/app/Services/Gateway/RouteBus.php` (interface), `RedisRouteBus.php`, `InMemoryRouteBus.php`, `GatewayRoutes.php`, `api/app/Services/DomainRebaser.php`
- Create: `api/app/Console/Commands/GatewaySync.php` (`gateway:sync`), `api/app/Console/Commands/RebaseDomains.php` (`platform:rebase-domains`)
- Create: `api/app/Observers/DomainObserver.php`
- Modify: `api/app/Models/Container.php` (cast `runtime` to array), `api/database/seeders/CatalogSeeder.php` (ingress from config), `api/app/Http/Resources/ContainerResource.php` (`builtin_url` from scheme/port), `api/app/Providers/AppServiceProvider.php` (bind `RouteBus`: `redis` when the provisioner is `docker`, otherwise `InMemoryRouteBus`)
- Test: `api/tests/Feature/GatewayRoutesTest.php`

**Interfaces:**
- Produces:
  - `interface RouteBus`, with:
    - `put(string $host, array $route): void`
    - `forget(string $host): void`
    - `replaceAll(array $routesByHost): void` (writes the schema, replaces the hash, publishes `*`)
  - `InMemoryRouteBus::$routes` (public array) and `InMemoryRouteBus::$published` (list of messages).
  - `GatewayRoutes`, with:
    - `publishContainer(Container $c): void`
    - `forgetHost(string $host): void`
    - `routeFor(Container $c): array`
    - `syncAll(): int` (number of hosts)
  - `Container::$runtime`: `['port' => int|null, 'image' => string]`.
  - Config keys `platform.gateway.public_scheme`, `platform.gateway.public_port` and `platform.gateway.connection` (`gateway`).
  - `platform.docker.{image,network,bind_host,ready_timeout,limits,resource_overrides}`.

- [ ] **Step 1: Write the failing tests in `GatewayRoutesTest`:**
  - `test_gateway_redis_connection_has_no_prefix`: `config('database.redis.gateway.options.prefix') === ''` and `database == 2`.
  - `test_route_for_running_container_has_upstream`: with `runtime.port = 49153` and status running, the route is `['container' => public_id, 'state' => 'running', 'limit_state' => 'ok', 'upstream' => '127.0.0.1:49153']` (plus `v`).
  - `test_route_for_non_running_container_has_empty_upstream`.
  - `test_publish_container_writes_builtin_and_active_custom_hosts_only`: a `pending_dns` domain is not published; an `active` one is.
  - `test_domain_becoming_active_publishes_and_deleting_forgets`.
  - `test_sync_all_replaces_everything` returns the host count, and `$published` ends with `*`.
  - `test_builtin_url_uses_public_scheme_and_port` gives `http://{id}.eu.trk.localhost:8780` when the scheme is http and the port 8780, and `https://{id}.eu.trk.example.io` when the port is null.
  - `test_rebase_rewrites_region_and_builtin_hosts`.
- [ ] **Step 2:** Run `php artisan test --filter=GatewayRoutesTest`. Expected: FAIL.
- [ ] **Step 3: Implement.** `RedisRouteBus` uses `Redis::connection('gateway')`:
  - `put`: `INCR gw:v`, then `HSET` with `v` set, then `PUBLISH`.
  - `forget`: `HDEL`, then `PUBLISH`.
  - `replaceAll`: `MULTI` with `SET gw:schema 1`, `DEL gw:routes` and `HSET` for each host, then `PUBLISH *`.
- [ ] **Step 4:** Run the filter again, then the full `php artisan test`. Expected: all PASS, with the existing 37 unchanged.
- [ ] **Step 5:** Run `php artisan migrate`, then `php artisan gateway:sync` against Redis in Docker. Then `docker exec trackr-redis redis-cli -n 2 HGETALL gw:routes` shows the existing container's `trk.localhost` host.

### Task 5: Laravel: Docker provisioner and job

**Files:**
- Create: `api/app/Services/Runtime/Docker/DockerCli.php`, `api/app/Services/Runtime/Docker/DockerUnavailable.php` (exception), `api/app/Services/Runtime/DockerProvisioner.php`
- Modify: `api/app/Jobs/ProvisionContainerJob.php`, `api/app/Providers/AppServiceProvider.php` (`'docker' => DockerProvisioner`), `api/config/queue.php` (database `retry_after` 300)
- Test: `api/tests/Feature/DockerProvisionerTest.php`

**Interfaces:**
- Consumes: `GatewayRoutes::publishContainer`, `GatewayRoutes::forgetHost`, `Container::$runtime`.
- Produces:
  - `DockerCli`, with:
    - `run(array $args): string` (throws `DockerUnavailable` when the daemon can't be reached, `RuntimeException` on other non-zero exits)
    - `removeIfExists(string $name): void`
    - `ensureNetwork(string $name): void`
    - `publishedPort(string $name): ?int`
    - `logs(string $name, int $tail = 20): string`
    - `list(): array`, giving `name => ['running' => bool, 'container' => string, 'role' => string]`
  - `DockerProvisioner::provision`, `::deprovision`, and `::isSimulated(): false`.
  - `DockerProvisioner::scrub(string $text, string $config): string` (public static, for reuse by the reconciler).

- [ ] **Step 1: Write the failing tests** with `Process::fake()` keyed on command patterns, plus `Http::fake` for `127.0.0.1:*/healthz`:
  - `test_provision_runs_tagging_with_env_file_and_limits`:
    - The `docker run` contains `--name trackr-{id}`, `--network trackr`, `--env-file`, `--memory 256m --cpus 0.25`, `--restart unless-stopped`, `-p 127.0.0.1::8080`, `-e PORT=8080`, `-e PREVIEW_SERVER_URL=https://{id}-preview.eu.trk.localhost` and the digest image.
    - No command line contains the config string.
  - `test_env_file_contains_config_and_is_deleted`: capture the env-file path from the fake. Afterwards `file_exists()` is false, and the contents captured at run time were `CONTAINER_CONFIG={config}\n`.
  - `test_healthy_container_becomes_running_with_port_and_route`: the status is running, `runtime.port == 49153`, and the bus route is `running` / `127.0.0.1:49153`.
  - `test_unready_container_becomes_error_with_scrubbed_logs_and_is_removed`: with `ready_timeout` 1 and logs containing the decoded `gtm_auth`, the status is `error`, `status_reason` contains neither the config nor the auth value, and `docker rm -f trackr-{id}` ran.
  - `test_google_404_is_explained`: logs with `Fetching container from https://www.googletagmanager.com/server.js?... failed: Received HTTP status code 404` give the reason `Google could not find this container config (HTTP 404). Copy it again from the server container's settings in GTM.`
  - `test_docker_unavailable_sets_clear_error`: the fake returns exit 1 with stderr `failed to connect to the docker API`, and the status reason is exactly `Docker is not reachable on this machine.`
  - `test_deleted_while_provisioning_cleans_up_and_publishes_nothing`: the job is constructed, the container soft-deleted, then the job handled. `rm -f trackr-{id}` ran and no `put` reached the bus.
  - `test_config_changed_during_provision_redispatches`: `Queue::fake()`. The config is changed inside the fake `docker run`, and the job is pushed again.
  - `test_failed_does_not_overwrite_existing_reason`.
- [ ] **Step 2:** Run `php artisan test --filter=DockerProvisionerTest`. Expected: FAIL.
- [ ] **Step 3: Implement.**
  - The job becomes `ShouldBeUniqueUntilProcessing`, with `timeout = 180`.
  - `handle` hashes `gtm_config` first, then loads `withTrashed()`. If the container is trashed, it calls `deprovision` and returns.
  - After provisioning, it re-dispatches if the hash changed.
  - The readiness poll uses `Http::timeout(2)->get(...)` once a second until `ready_timeout`.
  - Resource limits are `limits[plan.code]` merged with `resource_overrides`.
- [ ] **Step 4:** Run the full `php artisan test`. Expected: all PASS.

### Task 6: Laravel: reconcile, pause/disable, redeploy-all

**Files:**
- Create: `api/app/Console/Commands/ReconcileContainers.php` (`containers:reconcile`), `api/app/Console/Commands/RedeployAll.php` (`containers:redeploy-all`), `api/app/Observers/ContainerObserver.php`, `api/app/Jobs/DeprovisionContainerJob.php`
- Modify: `api/routes/console.php` (`containers:reconcile` every minute when the provisioner is `docker`), `api/app/Http/Controllers/Api/ContainerController.php` (`destroy` dispatches `DeprovisionContainerJob` instead of calling the provisioner inline)
- Test: `api/tests/Feature/ReconcileTest.php`

**Interfaces:**
- Consumes: `DockerCli::list`, `DockerCli::publishedPort`, `GatewayRoutes::publishContainer`, `ProvisionContainerJob`.
- Produces: `DeprovisionContainerJob(string $publicId, array $hosts)`, on the `provision` queue. It takes plain values because the model may be gone.

- [ ] **Step 1: Write the failing tests:**
  - `test_running_container_missing_in_docker_becomes_error`: the reason is `Runtime stopped unexpectedly.` and the route state is `error`.
  - `test_error_container_running_again_and_healthy_becomes_running`.
  - `test_changed_port_updates_runtime_and_route`.
  - `test_provisioning_containers_are_left_alone`.
  - `test_pausing_deprovisions_and_publishes_paused`, and `test_disabling_publishes_disabled`.
  - `test_resuming_from_paused_dispatches_provision`.
  - `test_destroy_dispatches_deprovision_with_hosts`.
  - `test_redeploy_all_dispatches_for_containers_with_config_only`.
- [ ] **Step 2:** Run `php artisan test --filter=ReconcileTest`. Expected: FAIL.
- [ ] **Step 3: Implement.** The observer acts only when `status` changes into or out of `paused` / `disabled`. Changes the provisioner makes itself (`provisioning`, `running`, `error`) are ignored. A `plan_id` or `limit_state` change calls `publishContainer`.
- [ ] **Step 4:** Run the full `php artisan test`. Expected: all PASS.

### Task 7: Dashboard banner, run config, README

**Files:**
- Modify: `web/app/pages/app/containers/[id].vue` (banner), `web/app/utils/types.ts` (`certificates_simulated: boolean`), `api/app/Http/Resources/ContainerResource.php` (add `certificates_simulated`), `.claude/launch.json` (add `gateway`: `go run ./cmd/gateway`, cwd `gateway`, port 8780), `README.md`, `api/.env.example`

- [ ] **Step 1:** The banner says `Real runtime: Docker on this machine. Certificates are simulated.` when `runtime_simulated` is false and `certificates_simulated` is true. The current text stays when the runtime is simulated.
- [ ] **Step 2:** The README gains:
  - A Phase 2 section listing the processes to run: Redis container, gateway, queue worker, scheduler.
  - The one-time `docker network create trackr`, `docker run -d --name trackr-redis -p 127.0.0.1:6379:6379 redis:7-alpine`, and `php artisan gateway:sync`.
  - The `curl -H Host:` checks.
- [ ] **Step 3:** Run vue-tsc (`npx -p typescript@5 -p vue-tsc@3 vue-tsc --noEmit -p .nuxt/tsconfig.app.json`). Expected: no errors.

### Task 8: End-to-end run (with the user)

- [ ] **Step 1:** Switch `.env` to `PLATFORM_PROVISIONER=docker`. Start Redis, the gateway, the queue worker and the scheduler. Run `gateway:sync`.
- [ ] **Step 2:** Check that `curl -H "Host: {id}.eu.trk.localhost" localhost:8780/healthy` returns `ok`, an unknown host returns 421, and the fake-config container is `error` with a clear reason.
- [ ] **Step 3:** The **user** pastes their real config in the dashboard. Expected: `running` in under 2 minutes.
- [ ] **Step 4:** A GA4 `/g/collect` hit through the gateway returns 2xx and appears in `docker logs trackr-{id}`.
- [ ] **Step 5:** `docker stop trackr-{id}` gives `error` within about 1 min. `docker start` gives `running` again (reconcile). Deleting the container removes both Docker containers, and the host returns 421.
- [ ] **Step 7:** A fresh reviewer checks the whole change.
