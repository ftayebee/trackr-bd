# Document 5: SaaS Technical Architecture (our server-side tracking platform)

- **Goal:** a Stape-class managed sGTM platform. The product scope comes from Document 2 §8 (P0–P1).
- **Requested stack:** Nuxt 3 / Vue 3, Laravel, Filament, MySQL or Postgres, Redis, Docker, Nginx or Traefik, Let's Encrypt, GTM server image, VPS, Prometheus + Grafana, Loki.
- **Status labels:** decisions in this document are design choices, not audit findings. Where a choice rests on an audit observation, the observation is cited.

---

## 1. Principles

1. **Laravel stays out of the hot path.** Every tracking request is handled by a small data-plane gateway that never calls Laravel synchronously. Laravel is the control plane: accounts, billing, provisioning, configuration and reporting.
2. **Edges are cattle.** Each edge node holds all the state it needs in a local cache built from Redis. If the control plane is down, tracking keeps working.
3. **One sGTM process per customer container.** Google's image accepts one `CONTAINER_CONFIG` per process, which gives isolation per tenant. Stape is INFERRED to do the same.
4. **Asynchronous everything:** domain verification, TLS, metering roll-ups and logs.
5. **Honest billing.** Auto-upgrade is off by default (the opposite of Stape's VERIFIED default). Warnings go out at 80% and 100%, with a soft grace period.

---

## 2. System overview

```mermaid
flowchart TB
  subgraph CP["Control plane (2 VPS + managed DB)"]
    NUXT["Nuxt 3 dashboard<br/>(SSR, app.example.io)"]
    API["Laravel 12 API<br/>Sanctum auth"]
    FIL["Filament admin<br/>(ops / support)"]
    HZN["Laravel Horizon workers<br/>provision, DNS verify, billing, rollups"]
    PG[("PostgreSQL 16")]
    RDS[("Redis 7<br/>cache, queues, config bus")]
    STR["Stripe / Paddle"]
  end
  subgraph EDGE["Data plane: region N (k VPS nodes)"]
    GW["Tracking gateway (Go)<br/>TLS on-demand (certmagic), routing,<br/>metering, Power-Ups, logs"]
    SG1["sGTM container A"]
    SG2["sGTM container B"]
    PV["sGTM preview server (per container, on demand)"]
    AG["Node agent (Nomad client)"]
    VEC["Vector"]
  end
  subgraph OBS["Observability"]
    PROM["Prometheus"]
    GRAF["Grafana"]
    LOKI["Loki (ops logs)"]
    CH[("ClickHouse<br/>customer request logs + usage")]
  end
  NUXT --> API
  FIL --> API
  API --> PG
  API --> RDS
  HZN --> PG
  HZN --> RDS
  HZN -- "Nomad API: run/stop jobs" --> AG
  API --> STR
  RDS -- "config pub/sub + snapshot" --> GW
  GW --> SG1
  GW --> SG2
  GW --> PV
  GW -- "counters (batched)" --> RDS
  GW -- "JSON logs" --> VEC --> CH
  VEC --> LOKI
  PROM --> GW
  PROM --> AG
  GRAF --> PROM
  GRAF --> LOKI
  GRAF --> CH
  API -- "log/usage queries" --> CH
```

---

## 3. Data plane

### 3.1 Choosing the gateway

| Option | Pros | Cons | Verdict |
|---|---|---|---|
| **Laravel / PHP-FPM handles each request** | One codebase | 20–50 ms of PHP bootstrap per hit, FPM worker exhaustion during spikes, cost per request around 10–50× higher | ✗ Rejected |
| **Traefik + middlewares** (what Stape appears to use, VERIFIED) | Mature, dynamic configuration from Redis or HTTP providers | Traefik OSS ACME storage is per instance (`acme.json`), so HA certificates need Traefik Enterprise or a shared external store. Custom logic (metering, Power-Ups) needs Go plugins (Yaegi) and is slow | ◐ Workable |
| **Nginx / OpenResty + Lua** | Very fast, Lua handles headers and metering | Dynamic per-tenant TLS needs lua-resty-auto-ssl, which is unmaintained; it is a niche skill | ◐ |
| **Caddy + on-demand TLS** | `on_demand_tls` with an `ask` endpoint is built for SaaS custom domains; shared storage plugins (Redis, Postgres, S3) | Custom logic needs Caddy modules (Go) | ◑ Good |
| **Custom Go gateway with certmagic** (the library behind Caddy) | One small binary: on-demand TLS, Host-based routing, metering, Power-Ups, structured logs; full control; about 2–5k lines | We own the code | **✔ Recommended** |

**Recommendation:** build a Go gateway on `certmagic` (on-demand TLS, with Redis storage for certificates shared across nodes) and `net/http/httputil.ReverseProxy`. Caddy with custom modules is the fallback if we want less code: same TLS engine, more framework.

### 3.2 Gateway request pipeline

```mermaid
flowchart LR
  A[TLS handshake<br/>SNI] --> B{host in<br/>local map?}
  B -- no --> X[421/404 + no cert issued]
  B -- yes --> C{container<br/>state}
  C -- paused/over-limit --> Y[204 or 403 per plan policy]
  C -- running --> D[Power-Ups pre:<br/>Custom Loader rewrite, Click ID restore,<br/>block IP, bot score]
  D --> E[Add headers:<br/>X-GEO-*, X-Device-*, X-User-Id,<br/>X-Forwarded-For, X-Gw-Request-Id]
  E --> F[Reverse proxy to sGTM<br/>unix socket / 127.0.0.1:port]
  F --> G[Power-Ups post:<br/>Cookie Keeper Set-Cookie]
  G --> H[Response]
  H --> I[async: counter++ per container/day<br/>log line to Vector]
```

| Gateway responsibility | Implementation |
|---|---|
| Host → container map | Snapshot loaded from Redis at boot and updated by pub/sub (`cfg:updates`); kept in memory as a `sync.Map` |
| On-demand TLS `ask` | Allowed only when the host is in the map **and** `domain.status ∈ {dns_ok, active}`; per-host issuance rate limit |
| Built-in URLs | Wildcard `*.{region}.trk.example.io` through DNS-01 (Cloudflare API) |
| Metering | In-memory counters flushed every 5 s with `HINCRBY usage:{container}:{yyyymmdd}`; Laravel rolls them into Postgres every hour |
| Limit enforcement | `limit_state` (ok / warn / grace / blocked) pushed from the control plane; the gateway only reads it |
| Health | `/healthy` → `ok` (Stape-compatible); `/_gw/health` for load balancers; Prometheus `/metrics` on a private port |
| Logs | One JSON line per request (container, host, path, status, latency, event name parsed from `/g/collect` or `/data`, UA class, bot score). **No PII and no IP** in customer logs; the IP is used only for GEO and then dropped |
| GeoIP / UA | MaxMind GeoLite2 (licence key needed) and `uap-go` |

### 3.3 sGTM runtime

- **Image:** `gcr.io/cloud-tagging-10302018/gtm-cloud-image:stable`, pinned by digest and updated by a controlled rollout.
- **Tagging server:** one per container, with env `CONTAINER_CONFIG`, `PORT`, and `PREVIEW_SERVER_URL=https://{host}/gtm-preview` (routed by the gateway).
- **Preview server:** one per container, started on demand when the user opens GTM Preview, with `RUN_AS_PREVIEW_SERVER=true` and stopped after 30 minutes idle.
- **Resources:**

  | Plan | Memory limit | CPU |
  |---|---|---|
  | Free | 256 MB | 0.25 |
  | Pro | 512 MB | 1 |
  | Business | 1 GB | 2 |

  Business gets ≥ 2 replicas on different nodes. Stape's "3 or 5 servers" (DOCUMENTED) is a replica count, so we can offer a similar spread.
- **Density (INFERRED; to be measured in Phase 2):** a 16 GB, 8 vCPU VPS fits about 40 Free containers, or about 20 Pro containers at real traffic.

### 3.4 Orchestration

| Option | Verdict |
|---|---|
| Plain Docker + a custom agent | Fine for the Phase 2 MVP on a single node; poor at multi-node placement and failover |
| **HashiCorp Nomad** (Docker driver) | **Recommended**: one binary, an HTTP API that Laravel jobs call directly, bin-packing, rolling updates, service discovery through Consul or Nomad native services |
| k3s (Kubernetes) | Richer ecosystem (cert-manager, KEDA), but more operational load for a small team; we can migrate later |

Laravel `ProvisionContainerJob` renders a Nomad job spec (`group` with `count = replicas`, the `gtm-cloud-image` task, and the config from Vault or an encrypted env). It submits it to the regional Nomad cluster, then writes the allocation addresses into Redis for the gateways.

### 3.5 Regions and networking

- **Phase 1–5:** one region (EU or US) on 3+ VPS nodes (Hetzner, OVH or Vultr) behind a floating IP or DNS round-robin. Each node runs the gateway and Nomad client; 3 control nodes run Nomad servers.
- **Phase 10:** more regions. Each region gets a hostname `{region}.trk.example.io` (customers CNAME to it, as in Stape's VERIFIED `usw.stape.io` pattern). Global multi-zone uses GeoDNS (for example NS1 or Route 53 latency records) on `global.trk.example.io`.

---

## 4. Control plane

| Component | Technology | Notes |
|---|---|---|
| Customer UI | Nuxt 3 (SSR), Vue 3, Pinia, TailwindCSS, Nuxt UI or PrimeVue | Talks to the Laravel API through `ofetch`; SSR only for marketing pages |
| API | Laravel 12, Sanctum (SPA cookies + PATs), Spatie permissions, Cashier (Stripe) or a Paddle SDK | `/api/v1` REST, OpenAPI via Scribe |
| Admin | Filament 3 | Customers, containers, nodes, domains, impersonation (audited), plans, feature flags |
| Jobs | Horizon + Redis | Queues: `provision`, `dns`, `billing`, `rollup`, `notify` |
| Scheduler | `schedule:run` | DNS rechecks, usage roll-up, limit evaluation, certificate-expiry scan |
| Database | **PostgreSQL 16** (chosen over MySQL for JSONB, partial indexes, partitioning of usage tables, `citext` for domains) | Managed or Patroni |
| Cache / bus | Redis 7 (Sentinel) | Separate DB indexes: cache, queues, gateway configuration bus |
| Secrets | Laravel encrypted casts + Vault or SOPS for platform secrets | Vendor tokens are encrypted per workspace key |

---

## 5. Domain and SSL automation

```mermaid
sequenceDiagram
  autonumber
  participant U as User (Nuxt)
  participant L as Laravel API
  participant Q as Horizon job
  participant R as Redis bus
  participant G as Gateway (certmagic)
  participant CA as Let's Encrypt
  U->>L: POST /containers/{id}/domains {host}
  L->>L: validate (public suffix, not apex-only, not taken, CAA pre-check)
  L-->>U: 201 {status: pending_dns, records:[CNAME host → us.trk.example.io]}
  loop every 1 min ×30, then every 15 min ≤72h
    Q->>Q: resolve via 1.1.1.1, 8.8.8.8, authoritative NS
    Q->>Q: CNAME/A/AAAA match? proxied? CAA allows LE?
  end
  Q->>L: status dns_ok (store observed values)
  L->>R: PUBLISH cfg:updates {host→container, allow_tls}
  R-->>G: update map
  Q->>G: warm-up HTTPS request to host (triggers on-demand issuance)
  G->>CA: ACME order (TLS-ALPN-01 / HTTP-01)
  CA-->>G: certificate
  G-->>Q: 200 /healthy
  Q->>L: status active, cert_expires_at
  L-->>U: websocket/email "Domain active"
```

Domain states: `pending_dns → dns_ok → issuing → active`, with failure states `dns_mismatch`, `proxied_detected`, `caa_blocked`, `acme_failed` and `expired_unverified` (after 72 hours).
- Every failure state stores the **observed DNS values and error text** and shows them to the user. This fixes the Stape gap VERIFIED in Document 2 §9.3.
- **The domain can be verified before the GTM config exists.** The gateway can serve `/healthy` from a placeholder, unlike the Stape behaviour VERIFIED and DOCUMENTED in Document 4 §6.
- **Certificate renewal** is handled by certmagic (30 days before expiry), with certificates stored in Redis. A daily job cross-checks expiry dates and alerts.
- **Automatic DNS (P3):** use Entri (as Stape does), or OAuth integrations with Cloudflare, Hostinger and GoDaddy APIs.

---

## 6. Database schema (PostgreSQL, core tables)

```mermaid
erDiagram
  users ||--o{ workspace_user : ""
  workspaces ||--o{ workspace_user : ""
  workspaces ||--o{ containers : ""
  workspaces ||--o{ api_keys : ""
  workspaces ||--o{ subscriptions : ""
  plans ||--o{ subscriptions : ""
  regions ||--o{ nodes : ""
  regions ||--o{ containers : ""
  containers ||--o{ domains : ""
  domains ||--o{ domain_checks : ""
  domains ||--o| certificates : ""
  containers ||--o{ container_power_ups : ""
  power_ups ||--o{ container_power_ups : ""
  containers ||--o{ deployments : ""
  deployments ||--o{ allocations : ""
  nodes ||--o{ allocations : ""
  containers ||--o{ usage_daily : ""
  containers ||--o{ alert_rules : ""
  alert_rules ||--o{ alert_events : ""
  workspaces ||--o{ connections : ""
  workspaces ||--o{ audit_logs : ""
```

| Table | Key columns |
|---|---|
| `users` | id, name, email (citext unique), password, two_factor_secret, passkeys (jsonb), locale, created_at |
| `workspaces` | id (uuid), name, owner_id, billing_country, stripe_customer_id, region_scope (`global`/`eu`) |
| `workspace_user` | workspace_id, user_id, role (`owner`/`admin`/`developer`/`billing`/`viewer`): finer than Stape's "full rights" |
| `api_keys` | id, workspace_id, name, token_hash (sha256), last_used_at, scopes (jsonb), max 10 per workspace |
| `plans` | id, code (`free`/`pro`/…), request_limit, domain_limit, log_retention_days, replicas, features (jsonb), price_monthly, price_annual |
| `subscriptions` | id, workspace_id, container_id, plan_id, status, provider_ref, period_start/end, auto_upgrade (**default false**), grace_used (bool) |
| `regions` | id, code (`eu-c`, `us-w`), ingress_host, ipv4, ipv6, provider, active |
| `nodes` | id, region_id, hostname, public_ip, nomad_node_id, capacity_mem, capacity_cpu, status, last_heartbeat |
| `containers` | id (uuid), public_id (8 chars, like Stape's), workspace_id, region_id, name, gtm_config (encrypted), status (`awaiting_config`/`provisioning`/`running`/`paused`/`disabled`/`error`), limit_state, api_key_hash, created_at |
| `deployments` | id, container_id, image_digest, replicas, resources (jsonb), nomad_job_version, created_by, created_at |
| `allocations` | id, deployment_id, node_id, address, port, health, started_at |
| `domains` | id, container_id, host (citext unique), kind (`builtin`/`custom`), cdn_mode (`none`/`own`/`same_origin`), record_type (`cname`/`a`), expected_target, status, status_reason, observed (jsonb), verified_at |
| `domain_checks` | id, domain_id, resolver, rrtype, answer (jsonb), ok, checked_at (partitioned monthly) |
| `certificates` | id, domain_id, issuer, not_before, not_after, serial, last_error |
| `power_ups` / `container_power_ups` | code, min_plan / container_id, power_up_code, enabled, config (jsonb) |
| `usage_daily` | container_id, date, requests, by_client (jsonb), by_domain (jsonb), PK (container_id, date) |
| `alert_rules` / `alert_events` | conditions (jsonb), channels (`email`/`slack`/`webhook`), threshold, window / rule_id, fired_at, resolved_at, payload |
| `connections` | workspace_id, provider (`meta`/`google`/`microsoft`), oauth tokens (encrypted), expires_at, scopes |
| `data_store_items` (P2) | container_id, collection, doc_id, data (jsonb), expires_at |
| `audit_logs` | workspace_id, actor_id, action, subject, before/after (jsonb), ip_hash, created_at |

Customer request logs live in **ClickHouse** (`request_logs` MergeTree, TTL by plan retention, partitioned by day), not in Postgres.

---

## 7. API endpoints (public `/api/v1`, Sanctum token or session)

| Method & path | Purpose |
|---|---|
| `POST /auth/register` · `/auth/login` · `/auth/2fa` | Account authentication |
| `GET/POST /workspaces` · `GET/PATCH /workspaces/{ws}` | Workspaces |
| `GET/POST/DELETE /workspaces/{ws}/members` | Team members and roles |
| `GET/POST/DELETE /workspaces/{ws}/api-keys` | API keys |
| `GET /regions` | Available regions |
| `GET/POST /containers` · `GET/PATCH/DELETE /containers/{id}` | Container CRUD |
| `PUT /containers/{id}/config` | Set or replace the GTM config string, then redeploy |
| `POST /containers/{id}/actions/{restart\|pause\|resume}` | Lifecycle |
| `GET /containers/{id}/status` | Allocations, health, limit_state |
| `GET/POST /containers/{id}/domains` · `DELETE /domains/{id}` | Domains |
| `GET /domains/{id}/records` | Exact DNS records to add (like Stape's `example-domain-records`) |
| `POST /domains/{id}/verify` | Force a recheck now |
| `GET /domains/{id}/checks` | Recent resolver observations (diagnostics) |
| `GET/PUT /containers/{id}/power-ups/{code}` | Enable or configure Power-Ups |
| `GET /containers/{id}/usage?from&to&group_by=client\|domain` | Usage |
| `GET /containers/{id}/logs?type=in\|out&filters…` | Logs (ClickHouse-backed; paginated by cursor) |
| `GET/POST/PATCH/DELETE /containers/{id}/alerts` | Alert rules |
| `GET /plans` · `POST /containers/{id}/subscription` · `PATCH …/subscription` | Plans, change plan, auto-upgrade toggle |
| `POST /billing/portal` · `POST /billing/payment-links` | Stripe portal; payment link for a client (agency feature) |
| `POST /webhooks/stripe` · `POST /webhooks/nomad` | Inbound webhooks |
| `GET/PUT /containers/{id}/data-store/{collection}/{doc}` (P2) | KV store |
| `POST /wizard/scan` · `POST /wizard/templates` (P1) | Site scan; generate GTM web and server JSON |

Internal (gateway ↔ control plane, mTLS):
- `GET /internal/v1/gateway/snapshot?region=` (full map)
- `POST /internal/v1/gateway/heartbeat`
- The `ask` endpoint is served from the gateway's local map, so it needs no round trip.

Response envelope: plain JSON resources plus RFC 7807 problem+json errors. Stape's `{"body","error"}` envelope is not copied.

---

## 8. Observability and SLOs

| Signal | Source | Store | Dashboard / alert |
|---|---|---|---|
| Gateway RPS, p50/p95/p99 latency, 4xx/5xx by container | Go `prometheus/client_golang` | Prometheus | Grafana; alert at p99 > 300 ms or 5xx > 1% for 5 min |
| sGTM container health | Nomad service checks, `/healthy` | Prometheus (Nomad exporter) | Page the on-call engineer when a paid container is down for more than 2 min |
| Node CPU, memory, disk | node_exporter, cAdvisor | Prometheus | Capacity planning |
| Certificate expiry | Gateway metric `cert_not_after_seconds` | Prometheus | Alert at < 14 days |
| Domain verification backlog | Laravel metric | Prometheus | Alert when > 50 domains are stuck for more than 24 h |
| Ops logs (gateway, Laravel, Nomad) | Vector | Loki | Grafana Explore |
| Customer request logs and usage | Vector | ClickHouse | Customer Logs UI, usage charts |
| Vendor outgoing success (CAPI 2xx rate) | sGTM log lines (stdout JSON) parsed by Vector | ClickHouse | Customer Monitoring tab; alert rules |
| Status page | Uptime checks from 3 locations | Upptime / Gatus | status.example.io |

**SLO targets:**
- Gateway availability 99.95% per region, matching Stape's DOCUMENTED SLA.
- Ingest p95 below 50 ms at the gateway, excluding sGTM processing.

---

## 9. Security and compliance

- **Edge exposure:** only 80/443 are public on edge nodes. Nomad, Redis and Prometheus sit on a WireGuard mesh.
- **Tenant isolation:**
  - One container per tenant process.
  - Memory and CPU limits.
  - Egress allowed but monitored.
  - The sGTM preview servers are protected by per-session tokens.
- **Encryption:**
  - GTM config strings, vendor tokens and OAuth tokens are encrypted at rest.
  - API keys are hashed.
  - No secrets appear in logs.
- **PII:**
  - The gateway drops IPs after the GEO lookup.
  - Customer logs store hashed or truncated values.
  - A DPA template and a sub-processor list are published (Stape's sub-processor list was UNKNOWN in the audit).
- **Abuse prevention:**
  - Rate limits per host and per IP.
  - ACME issuance only for verified domains (the `ask` endpoint), which prevents certificate-issuance DoS.
- **Backups:**
  - Postgres PITR (WAL-G to S3).
  - Redis AOF.
  - ClickHouse backups weekly.
