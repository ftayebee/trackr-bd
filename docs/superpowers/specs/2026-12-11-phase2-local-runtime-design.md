# Phase 2, local first: Go gateway and real sGTM containers on one machine

Status: draft for approval · 2026-12-11 · reviewed by a fresh builder; their six questions are answered inline and marked *(my call)*

## Intent and why

Phase 1 ends with a fake runtime: saving a GTM config marks the container "running", but nothing runs.
Phase 2 ([roadmap](../../06-development-roadmap.md#phase-2-sgtm-runtime-mvp)) makes it real: Google's tagging-server image runs per container, and a Go gateway routes tracking traffic to it by hostname.

The user chose **local first**: prove the whole flow on this Windows PC with Docker Desktop, at no infrastructure cost, before renting servers. The code is shaped so moving to Nomad on real servers later means adding a provisioner, not rewriting the gateway.

## Goals

1. Pasting a **real** GTM server config string in the dashboard brings the container to `running` in under 2 minutes, with a real `gtm-cloud-image` container behind it.
2. A new Go gateway (`gateway/`) routes requests by `Host` to the right sGTM container, using a host map that Laravel publishes to Redis.
3. `http://{public_id}.eu.trk.localhost:8780/healthy` returns `ok` through the gateway.
4. A GA4 hit (`/g/collect?...`) sent to the built-in URL reaches sGTM and gets its 2xx response.
5. Containers that crash, or are deleted, show the right status in the dashboard.

## Non-goals (deferred, with the phase that owns them)

- Nomad, multi-node placement and "survives a node dying" (Phase 2 on real servers).
- TLS of any kind: no wildcard certificate, no certmagic, no on-demand issuance (Phase 3). The local gateway is plain HTTP. `CertificateIssuer` stays simulated.
- Metering, limit counters, Stripe (Phase 4). The gateway only *reads* `limit_state`.
- Prometheus metrics, Loki, alerts (Phase 5).
- GEO/UA headers, Power-Ups, bot scoring (Phase 6).
- k6 density numbers: a Windows desktop says nothing about VPS density. Measured on real servers.
- Starting the preview server on demand and stopping it after 30 minutes idle (needs the Nomad version).

## Anti-goals

- **Laravel in the hot path.** The gateway never calls Laravel per request. It only reads Redis.
- **Exposing the Docker daemon on TCP** (Docker Desktop's "expose on tcp://localhost:2375 without TLS"). We use the `docker` CLI instead.
- **GTM config strings in process arguments or logs.** They go through a temporary env file that is deleted right after `docker run`.
- **A gateway that only works locally.** Nothing in `gateway/` may assume Windows, Docker or localhost. Those live in Laravel's provisioner and in config.

## Constraints

- Windows 11, XAMPP PHP 8.5 **without** the phpredis extension. Laravel talks to Redis through `predis/predis`. Queues and cache stay on the database driver: Redis is only the gateway bus.
- Docker Desktop (installed, currently stopped) runs the Linux containers. Go is not installed yet.
- Ports in use by other projects: 8000, 8001, 3000. This project uses 8710 (API), 3710 (web), **8780 (gateway)** and **6379 (Redis in Docker)**. Both new ports are free today.
- Browsers resolve `*.localhost` to 127.0.0.1, so per-container hostnames work without editing the hosts file. For `curl` and Go tests, send the `Host` header explicitly.
- The fake test config (`GTM-TEST1234`) cannot boot a real sGTM container. The end-to-end check needs the user to paste their **own** real config in the dashboard. Claude never types it.

## Approaches considered

| Approach | Trade-off | Verdict |
|---|---|---|
| **Local: Docker via the CLI from a Laravel provisioner, Go gateway, Redis bus** | Free and fast to iterate. Proves the gateway, the bus and the provisioning lifecycle. No failover, no TLS. | **Chosen by the user** |
| Real servers now: Nomad cluster, edge VPS, Cloudflare wildcard | The only way to pass every roadmap acceptance test, including GTM Preview over HTTPS. Needs accounts and €60–100/month first. | Later |

Within the local approach, how Laravel starts containers:

| Option | Why not / why |
|---|---|
| Docker Engine API over TCP | Needs the insecure TCP daemon setting. Rejected (anti-goal). |
| Docker Engine API over the Windows named pipe | PHP has no practical HTTP-over-named-pipe client. |
| A Go "node agent" that wraps Docker | Extra service that Nomad replaces later. Not worth it for one machine. |
| **`docker` CLI through Laravel's `Process` facade** | Least code. It is thrown away when Nomad arrives, and that is fine. **Chosen.** |

## Design

### Request flow

```
browser / curl ──HTTP──▶ gateway :8780 ──▶ sGTM tagging container (127.0.0.1:{random port})
                            ▲                     │ PREVIEW_SERVER_URL, over the
                    Redis gw:routes               ▼ `trackr` Docker network
                    + cfg:updates          sGTM preview container (no host route)
                            ▲
Laravel (queue: provision) ─┘  writes routes after docker run / rm
```

### Laravel (control plane)

**Config** (`config/platform.php`, `.env`):
- `PLATFORM_PROVISIONER=docker` (keep `simulated` for tests and as the default when Docker is absent).
- `TRACKING_BASE_DOMAIN=trk.localhost`.
- `GATEWAY_PUBLIC_SCHEME=http` and `GATEWAY_PUBLIC_PORT=8780`. Used only to build the URLs shown to users.
  - `ContainerResource.builtin_url` is built from these instead of hard-coded `https://`.
  - In production they become `https` with no port.
- `platform.docker`:
  - `image`: `gcr.io/cloud-tagging-10302018/gtm-cloud-image@sha256:…`, **pinned by digest**. The digest is recorded at the first pull.
  - `bind_host` (`127.0.0.1`), and `network` (`trackr`, a user-defined Docker network that lets the tagging container reach its preview container by name).
  - Memory and CPU per plan: free 256 MB / 0.25 CPU, pro 512 MB / 1, business 1 GB / 2, from docs/05 §3.3.
  - `ready_timeout` (120 s).
- Region ingress hosts (`eu.trk.example.io` in `CatalogSeeder`) come from `TRACKING_BASE_DOMAIN` rather than a literal.
- *(My call.)* A migration rewrites both the `regions.ingress_host` rows and the stored built-in `domains.host` rows (kind `builtin`) to the current base domain. The bus is published from the stored domain rows, so they must match. A `platform:rebase-domains` command does the same rewrite whenever the base domain changes between environments.

**`DockerProvisioner implements ContainerProvisioner`.** `provision()` does the following:
1. Status becomes `provisioning`. The route is published with state `provisioning`.
2. Remove any old containers named `trackr-{public_id}` and `trackr-{public_id}-preview` (idempotent redeploy).
3. Start the **preview** container: `RUN_AS_PREVIEW_SERVER=true`, `CONTAINER_CONFIG`, port 8080 published on a random port of `bind_host`.
4. Start the **tagging** container: `CONTAINER_CONFIG`, `PORT=8080`, `PREVIEW_SERVER_URL=http://trackr-{public_id}-preview:8080` over the `trackr` Docker network (see the open item below), with the plan's memory/CPU limits and `--restart unless-stopped`. Both get labels `trackr.container={public_id}` and `trackr.role=tagging|preview`.
5. Read the published ports (`docker port`).
6. Poll `http://127.0.0.1:{port}/healthz` until it answers 200, or until `ready_timeout`.
7. On success: publish the route with state `running` and both upstreams, then set the container to `running` with `provisioned_at`.
8. On failure: capture the last 20 lines of `docker logs`, scrub anything that looks like the config string, set the container to `error` with a short `status_reason`, and publish state `error`. Then stop the failed containers.

**Other provisioner and Laravel pieces:**
- **Retries and overlap** *(my call)*:
  - A failed readiness check is not retried. A bad config fails the same way every time, and three tries would take about 6 minutes to show `error`, which breaks the 2-minute goal. The provisioner catches it, sets `error` itself and returns normally.
  - `ProvisionContainerJob` keeps `tries = 3` only for infrastructure exceptions (Docker not reachable). Its `failed()` writes a reason only if the provisioner did not already set one.
  - The job `timeout` is 420 s (a 240 s `docker run` including an image pull, plus the 120 s readiness wait), and the database queue's `retry_after` is raised to 480 s, so a slow boot is never handed to a second worker. (Revised after review: the first values, 180 s and 300 s, were shorter than the work.)
  - The job becomes `ShouldBeUniqueUntilProcessing`. It records a hash of the config it deployed. If the stored config changed while it ran, it dispatches itself again, so a config saved mid-provision is never lost.
- **Resource limits** *(my call)*:
  - The plan numbers from docs/05 are used by default.
  - The first task measures whether the image boots within 120 s at 256 MB / 0.25 CPU. If it doesn't, `platform.docker.resource_overrides` relaxes the limits locally, and the measured minimum is written down.
  - Changing the plan numbers themselves is left for real servers.
- **Paused and disabled containers** *(my call)*:
  - Moving a container to `paused` or `disabled` (Filament allows both) runs `deprovision()` to free the Docker containers, then publishes the route with that state.
  - Moving back to `running` re-provisions.
  - A model observer on `status` changes does this, so Filament needs no special code.
- **Secrets:** `CONTAINER_CONFIG` goes into a temp `--env-file` (mode 0600 where the OS allows), deleted in a `finally` block.
- **`deprovision()`:** `docker rm -f` on both containers, then delete the route. It runs when a container is deleted, and before re-provisioning on a config change.
- **`GatewayRoutes` service:** the only writer of the bus.
  - `publishContainer(Container)` writes one entry per host: the built-in host plus every custom domain in `active` state. `forgetHost(string)` removes one.
  - Called from: the provisioner, domain activation (simulated issuer → `active`), domain deletion, container deletion, and plan or `limit_state` changes.
- **`gateway:sync` command:** rebuilds `gw:routes` from the database (the source of truth), then publishes a `*` reload. Run at deploy time and whenever Redis was flushed.
- **`containers:reconcile`,** scheduled every minute when the driver is `docker` *(my call: a real reconciler, both directions)*:
  - It lists `docker ps -a --filter label=trackr.role` and, for every container the database says is `running` or `error` (not one mid-provision), it compares and repairs:
    - **Gone or exited** while the database says `running`: becomes `error` with the reason "Runtime stopped unexpectedly". Its route state is published as `error`.
    - **Running again** (Docker restarted it after a crash, a Docker Desktop restart or a reboot): it re-reads `docker port` and checks `/healthz`. If healthy, the container moves back to `running`.
    - **Port changed:** Docker hands out a new random port after a restart, so the upstream is updated whenever the published port differs from the route.
  - This keeps random host ports (no schema change) and stops the gateway pointing at a dead port.
- **`containers:redeploy-all` command:** provisions every container that has a config. Used once to move the existing simulated containers onto Docker.

### Redis bus contract (the gateway reads it; Laravel writes it)

- **`gw:routes`** is a hash. Each field is a host, lower-cased, without a port. Each value is JSON:
  ```json
  {"container":"qqmc59sw","state":"running","limit_state":"ok",
   "upstream":"127.0.0.1:49153","v":17}
  ```
  - `state` is one of `awaiting_config | provisioning | running | error | paused | disabled`.
  - `upstream` is empty unless the state is `running`.
  - `v` is a per-host version: it grows by one on every write (Redis `INCR gw:v`).
- **`cfg:updates`** is a pub/sub channel. Each message is a host whose entry changed (or was deleted), or `*` for a full reload.
- **The contract is versioned:** `gw:schema` = `1`. The gateway refuses to start on an unknown schema.

### Go gateway (`gateway/`, Go 1.24+, a module of its own)

**Packages:**
- `cmd/gateway`: `main`, flags and env.
- `internal/routes`: the in-memory map, Redis loader and subscriber.
- `internal/proxy`: handler and reverse proxy.
- `internal/logx`: JSON request logs.

**Dependencies:** `github.com/redis/go-redis/v9`, and `github.com/alicebob/miniredis/v2` (tests only). The rest is the standard library: `net/http`, `httputil.ReverseProxy`, `log/slog`.

**Config (env):** `GW_LISTEN=:8780`, `GW_REDIS_ADDR=127.0.0.1:6379`, `GW_RESYNC_INTERVAL=60s`.

**Routing table:**
- An immutable `map[string]Route` behind an `atomic.Pointer`, swapped copy-on-write.
- Loaded with `HGETALL` at boot. The gateway does not listen until the first load succeeds.
- A subscriber on `cfg:updates` updates single hosts with `HGET`. A message of `*` triggers a full reload.
- A full resync runs every `GW_RESYNC_INTERVAL` as a safety net for missed messages.
- When Redis drops, the gateway keeps serving the last good map, logs a warning, and reconnects with backoff.

**Request handling, in order:**
1. **`/_gw/health`**, any host: 200 `ok` once the map has loaded, 503 before. Load balancers use this.
2. **Unknown host:** 421 Misdirected Request, with a plain-text body.
3. **`/healthy`** on a known host: always `ok` (200), whatever the container state. A domain can verify before the config exists, as in docs/05 §5.
4. **`limit_state = blocked`, or state `disabled`:** 403. `grace`, `warn` and `ok` pass through.
5. **State is not `running`:** 503 with `Retry-After: 30`. The JSON body is `{"error":"container_not_running","state":"…"}`.
6. **Anything else:** reverse-proxy to `upstream`. The gateway:
   - Sets `X-Forwarded-For`, `X-Forwarded-Host` and `X-Forwarded-Proto`, plus `X-Gw-Request-Id` (a random 16-byte hex value, also returned to the client).
   - Strips hop-by-hop headers (`ReverseProxy` does this).
   - Uses `FlushInterval -1`.
   - On upstream errors, returns 502 with a JSON body. These requests are logged.

**Logs and shutdown:**
- **Logs:** one JSON line per request with `ts`, `request_id`, `host`, `container`, `method`, `path` (no query string), `status`, `bytes`, `duration_ms` and `ga4_event` (`en=` parsed from `/g/collect`). **Never the client IP or the query string**, per docs/05 §3.2.
- **Graceful shutdown:** on SIGINT/SIGTERM, a 10 s drain.

**Tests (`go test ./...`):**
- Map loading and live updates against miniredis.
- Every row of the handler table above, with `httptest` upstreams.
- `X-Gw-Request-Id` propagation.
- The log line has no IP and no query string.
- Redis outage keeps the last map.

### Dashboard (Nuxt)

- `builtin_url` already comes from the API, so it shows `http://….trk.localhost:8780` with no frontend change.
- The "Development environment" banner splits in two:
  - "Real runtime (Docker on this machine) · certificates simulated" when `runtime_simulated` is false.
  - The current text when it is true.
- Container `error` shows `status_reason`, which the page already does.
- The status poll (every 15 s while `provisioning`) already exists.

### Processes and setup

**New processes:**
- `redis` (Docker container `trackr-redis`, `-p 127.0.0.1:6379:6379`).
- `gateway`: `go run ./cmd/gateway` in development. Added to `.claude/launch.json` and the README.

**One-time setup, each step needing the user's go-ahead:**
- Install Go with `winget install GoLang.Go`.
- Start Docker Desktop.
- `docker pull` the sGTM image (a few hundred MB) and `redis:7-alpine`.
- `composer require predis/predis`.

## Testing

- **PHP:** `Process::fake()` covers the provisioner:
  - The exact `docker` command lines.
  - The env file being deleted.
  - Readiness timeout leading to `error`.
  - Log scrubbing.
  - Deprovision on delete.
- **`GatewayRoutes`** is tested against a fake bus (bound interface). Redis is not needed in the PHP test suite. Existing tests keep `simulated`.
- **Go:** as listed above.
- **End to end, manual, recorded in the README:**
  1. With Docker, Redis, the gateway and the queue worker running, the user pastes their real config.
  2. The container reaches `running` in under 2 minutes.
  3. `curl -H "Host: {id}.eu.trk.localhost" localhost:8780/healthy` returns `ok`.
  4. A GA4 `/g/collect` hit returns 2xx and shows in `docker logs trackr-{id}`.
  5. `docker stop trackr-{id}` makes the dashboard show `error` within about a minute. Redeploy recovers it.
  6. Deleting the container removes both Docker containers and the route (now 421).
- **GTM Preview: best effort, not an acceptance gate locally.** Google's Tag Manager UI may refuse a plain-HTTP `localhost` server URL. The outcome gets written down either way. It becomes a gate on real servers.

## Open item for the builder to settle by experiment (first task)

**How the preview server is reached.** The tagging server calls `PREVIEW_SERVER_URL` itself, server to server. Inside a container, `*.localhost` points back at that container, so locally it cannot go through the gateway.
- *(My call.)* Locally, the tagging container reaches its preview container directly over the `trackr` Docker network. The gateway has no preview route in this phase.
- docs/05 §3.3's idea of routing the preview server through the gateway at `/gtm-preview` is tested on real servers, where hostnames resolve publicly.
- **First task:** boot both images with the user's config on the network, and confirm the tagging server accepts the container-name URL. At the same time, measure boot time and memory (see Resource limits).

## Left to the builder

- File layout inside `gateway/` beyond the packages named.
- Exact log field order, flag names and backoff numbers.
- Whether `containers:reconcile` and the provisioner share a small `DockerCli` helper class.
- Wording of the dashboard banner and error reasons, kept in the existing plain style.

## Spike results (2026-12-11, image `sha256:59ef3fa6…a3749`, Docker Desktop 29.9.3)

- **The tagging server needs a real config to start.** At boot it fetches `https://www.googletagmanager.com/server.js?id=…&gtm_auth=…&gtm_preview=…`. If that fetch fails (404 for the fake `GTM-TEST1234`), the process exits with code 1. So its boot time and memory under Free limits can only be measured with the user's real config (end-to-end step).
- **The failure log contains the decoded `gtm_auth` and `gtm_preview` values.** Scrubbing must remove the base64 string **and** each decoded parameter value. A 404 on that fetch is turned into a plain reason: "Google could not find this container config (HTTP 404). Copy it again from the server container's settings in GTM."
- **The preview server** starts with any config, listens on 8080 and idles at about 17 MB under 256m / 0.25 CPU.
- **`PREVIEW_SERVER_URL` must match `^https://`.** The image rejects `http://…` with "Invalid preview server URL" and exits.

### Changes to the design, driven by the spike *(my call)*

- **The preview server is not run locally in this phase.** It can only be reached over HTTPS, and there is no TLS until Phase 3, so a local preview container could never be used.
  - The tagging container gets `PREVIEW_SERVER_URL=https://{public_id}-preview.{region}.{base}`. That passes validation and is the host-routed URL the gateway will serve once TLS exists.
  - The `trackr-{public_id}-preview` container, its labels and its route arrive with Phase 3.
  - The `trackr` Docker network stays, so containers keep a shared network for later.
- **The GTM Preview end-to-end check moves to Phase 3.** It is no longer "best effort" locally: it cannot work without TLS.
- **`--restart unless-stopped` with a bad config** would restart forever. The provisioner already removes the container when readiness fails, which stops the loop.

## Acceptance results (2026-12-12, real GTM server container, Docker Desktop 29.9.3)

Run against an empty GTM server container made for testing, so no live GA4 or Meta data was touched.

| Check | Result |
|---|---|
| Config saved → `running` | **5 s** from job start (6 s from save). Target: under 2 minutes. |
| Resources at the Free limits (256 MiB, 0.25 CPU) | **24 MiB** in use, 0 restarts. No override needed. |
| GA4 `/g/collect` through the gateway | **200 in 12 ms**. The gateway logged `ga4_event: page_view` with no IP or query string. |
| Unclaimed path | 400 from sGTM itself, which proves the request reached the container. |
| Unknown host | 421 |
| `docker stop` | `error` ("Runtime stopped unexpectedly.") after **54 s**; the gateway answers 503 `container_not_running`. |
| `docker start` | `running` again after **65 s**, on the same fixed port (20001). |
| Delete in the dashboard | Host returns 421 within seconds, the Docker container and the Redis route are gone, and other containers are unaffected. |

### Changes after the code review *(my call)*

- **Fixed host ports** (`containers.host_port`, range 20000–29999) replace Docker's random ports. Docker re-assigns random ports on restart, which could briefly route one tenant's hostname to another tenant's container.
- **Status changes from the provisioner and the reconciler are guarded updates.** They never overwrite a pause, disable or delete made meanwhile; a deploy that finishes late is removed.
- **Customers cannot redeploy a disabled container** (409). A config saved while paused deploys on resume.
- **Config strings must be one line without whitespace.** Before this, extra lines reached the env file Docker reads.
- **The reconciler removes orphaned runtimes** and rebuilds the Redis map only when Redis lost it, instead of every minute (a full rewrite could undo a concurrent publish).
