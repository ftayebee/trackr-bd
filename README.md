# Trackr (working name): managed server-side GTM platform

The control plane of a Stape-class hosting platform. The audit and design are in [`docs/`](docs/). Start with
[`docs/01-executive-summary.md`](docs/01-executive-summary.md) and [`docs/05-saas-technical-architecture.md`](docs/05-saas-technical-architecture.md).

| Folder | What it is |
|---|---|
| [`api/`](api/) | Laravel 13 API + Filament 5 ops admin, MariaDB/MySQL |
| [`web/`](web/) | Nuxt 4 app: WebGL landing page (three.js) and the customer dashboard |
| [`gateway/`](gateway/) | Go tracking gateway (data plane): routes requests by `Host` to each container's sGTM runtime |
| `docs/` | Audit reports, architecture, roadmap |

## Building for production

Run `npm ci && npm run build` in `web/` on the operating system you deploy to. The landing page's image pipeline uses `sharp` (and the OG image `@resvg/resvg-js`), native dependencies with per-OS binaries, so a build made on Windows will not run on a Linux server.

## What works today (roadmap Phase 1, plus containers and domains)

- **Accounts:** sign up, sign in, password reset, and two-factor auth (TOTP plus recovery codes) via Fortify. Sanctum SPA cookies.
- **Workspaces:** every account gets one. You can create more and switch between them. Invite people by email with the roles owner / admin / developer / billing / viewer. An audit log records actions.
- **Containers:** pick a region and get a built-in URL straight away. The GTM server config string is validated (decoded, `GTM-` id, env, auth) and encrypted at rest. A one-time container API key is issued and can be rotated.
- **Custom domains with real DNS verification:**
  - Every check queries Cloudflare and Google DNS-over-HTTPS.
  - States: `pending_dns → dns_ok → issuing → active`.
  - Detects a wrong target (and shows what DNS actually returns), Cloudflare proxying (orange cloud), a CAA record that blocks Let's Encrypt, and partial propagation.
  - Re-checks every minute for 30 tries, then every 15 minutes, and gives up after 72 hours with an email. "Check now" restarts the window.
  - Domains verify **before** a GTM config exists.
  - Warns when the subdomain name is one ad blockers target.
- **Ops admin** at `/admin` (platform admins only): users, workspaces, containers, domains (with a "Check DNS" action), and a read-only audit log.

### Runtime drivers
Selected in `api/.env`:
- `PLATFORM_PROVISIONER=simulated` (the default) marks a container *running* once its config is saved, without starting anything.
- `PLATFORM_PROVISIONER=docker` runs Google's real `gtm-cloud-image` per container in Docker on this machine, behind the Go gateway. See **Phase 2** below.
- `PLATFORM_CERT_ISSUER=simulated` (the default) marks a domain *active* once DNS verifies, without a certificate.
- `PLATFORM_CERT_ISSUER=acme` gets a real certificate through the gateway. See **Phase 3** below.

The dashboard says which mode is on. On real servers, Nomad replaces Docker behind the same `ContainerProvisioner` interface (`api/app/Services/Runtime/`).

## Phase 2 (local): real sGTM containers behind the Go gateway

Design: [`docs/superpowers/specs/2026-12-11-phase2-local-runtime-design.md`](docs/superpowers/specs/2026-12-11-phase2-local-runtime-design.md), with spike results.

How it fits together:
- Laravel starts one `trackr-{id}` container per customer container with the `docker` CLI. The GTM config goes through a temporary env file, never on a command line. Laravel then writes a host → `127.0.0.1:{port}` map into Redis (DB 2: `gw:routes`, `gw:schema`, channel `cfg:updates`).
- The gateway on **:8780** loads that map and follows updates. It never calls Laravel.
- Built-in URLs become `http://{id}.eu.trk.localhost:8780`. Browsers resolve `*.localhost` to this machine. For `curl`, send the `Host` header.

One-time setup (needs Go 1.27+ and Docker Desktop running):

```powershell
docker network create trackr
docker run -d --name trackr-redis --restart unless-stopped -p 127.0.0.1:6379:6379 redis:7-alpine
```

In `api/.env` set:

```
PLATFORM_PROVISIONER=docker
GATEWAY_BUS=redis
TRACKING_BASE_DOMAIN=trk.localhost
GATEWAY_PUBLIC_SCHEME=http
GATEWAY_PUBLIC_PORT=8780
```

Then:

```powershell
cd api; C:\xampp\php\php.exe artisan config:clear; C:\xampp\php\php.exe artisan platform:rebase-domains   # rewrites built-in hosts to trk.localhost and syncs the gateway
C:\xampp\php\php.exe artisan containers:redeploy-all                                                       # moves existing containers onto Docker
```

Processes to run, on top of the API and web:

```powershell
cd gateway; go run ./cmd/gateway                                          # :8780 (GW_REDIS_ADDR, GW_REDIS_DB=2, GW_RESYNC_INTERVAL)
cd api; C:\xampp\php\php.exe artisan queue:work --queue=default,provision,dns --timeout=440   # restart it after changing .env or code
cd api; C:\xampp\php\php.exe artisan schedule:work                           # DNS checks + containers:reconcile every minute
```

Checks:

```powershell
curl.exe -H "Host: {id}.eu.trk.localhost" http://localhost:8780/healthy                           # ok
curl.exe -i -H "Host: {id}.eu.trk.localhost" "http://localhost:8780/g/collect?v=2&tid=G-XXXX&en=page_view"
curl.exe -i -H "Host: nope.example" http://localhost:8780/                                        # 421
docker logs trackr-{id}
```

What the gateway answers:

| Situation | Response |
|---|---|
| `/_gw/health` | `ok` once the route map is loaded, `503` before |
| Unknown host | `421` |
| `/healthy` on a known host | `ok`, in any state (a domain can verify before the config exists) |
| Limit `blocked`, or container `disabled` | `403` |
| Container not `running` (`provisioning`, `error`, `paused`, `awaiting_config`) | `503` + `Retry-After: 30` + JSON `{"error":"container_not_running","state":…}` |
| Running | Proxied, with the original `Host` kept (first-party cookies), plus `X-Forwarded-*` and `X-Gw-Request-Id` |

Logs are one JSON line per request with no client IP and no query string. The GA4 event name is the only value kept from the query.

Operations:
- `php artisan gateway:sync` rebuilds Redis from the database, which is the source of truth. `containers:reconcile` does the same every minute, but only when Redis has lost the map (after a Redis restart).
- `containers:reconcile` marks a container whose Docker container stopped as `error`. It brings it back to `running` when Docker restarts it and it answers `/healthz`. It also removes Docker containers whose owner was deleted, paused or disabled.
- Each container gets a fixed host port from `SGTM_PORT_MIN`–`SGTM_PORT_MAX` (default 20000–29999, bound to 127.0.0.1 only). Docker keeps an explicit port across restarts, so one customer's traffic can never reach another customer's container. If another program holds the port, the container moves to the next free one.
- Pausing or disabling a container (Filament) stops its Docker container. Resuming redeploys it. A deploy that finishes after a pause or disable is removed rather than marked running.
- Customers cannot redeploy a container the platform disabled (HTTP 409). Saving a config on a paused container stores it and deploys it on resume.
- The config string must be one line with no spaces. This stops a pasted value from adding lines to the runtime's env file.
- A config that Google does not recognise fails within seconds, with a plain reason ("Google could not find this container config (HTTP 404)…").

Known limits, by design:
- **No GTM Preview locally.** The tagging server only accepts an `https://` preview server URL. HTTPS now works (Phase 3), but Preview is not wired up yet.
- No failover, no metering.
- The Free plan's 256 MB limit is applied as-is. If the image will not boot there, set `SGTM_MEMORY_OVERRIDE=512m` locally.

## Phase 3 (local): custom domains with real HTTPS, from a test CA

The gateway gets certificates on demand with certmagic, the way it will in production. Locally the certificate authority is [Pebble](https://github.com/letsencrypt/pebble), Let's Encrypt's test CA, and the customer's DNS is a table in the API that the dashboard can edit.

**What happens when a customer adds a domain:**
1. DNS verifies (the CNAME points at the region's target, no Cloudflare proxy, no blocking CAA).
2. The domain becomes `issuing`. The API publishes it to the gateway with `tls: allow`.
3. A queued warm-up job opens a TLS connection to the gateway with the domain as SNI. That handshake makes the gateway order the certificate (HTTP-01 or TLS-ALPN-01).
4. The domain becomes `active` when the gateway presents a valid certificate. If the CA refuses, it becomes `acme_failed` with the CA's error. If nothing arrives within about 2 minutes, the reason is "The certificate was not issued in time."

The gateway only orders a certificate for a host the API has published with `tls: allow`. Certificates, keys and the ACME account are stored encrypted (AES-256-GCM) in Redis, so a restart serves them without a new order. certmagic renews on its own. The daily `certificates:check` copies the new expiry into the dashboard, and shows a failed renewal in amber while the current certificate still works.

### Run it

1. Start the CA and its DNS helper. Run this again whenever Docker restarts Pebble: Pebble makes a new root every time, and the script resets the gateway's certificates to match.
   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\pebble-up.ps1
   ```
   It saves Pebble's root to `api/storage/pebble-root.pem` (git-ignored).
2. Copy `gateway/.env.example` to `gateway/.env` and set `GW_TLS_STORAGE_KEY` (the file shows a PowerShell one-liner). Start the gateway with `powershell -ExecutionPolicy Bypass -File scripts\gateway-run.ps1`. It serves HTTP on 8780 and HTTPS on 8743.
3. In `api/.env`:
   ```
   PLATFORM_CERT_ISSUER=acme
   DNS_RESOLVERS=local
   GATEWAY_PUBLIC_SCHEME=https
   GATEWAY_PUBLIC_PORT=8743
   ```
   Then run `php artisan gateway:sync`, the queue worker (it needs the `dns` queue) and the scheduler.
4. Add a custom domain ending in `.localhost`, for example `track.shop.localhost`. The domain panel shows a **Simulate DNS (local only)** card: *Create the correct CNAME*, *Create a wrong CNAME*, *Proxy it through Cloudflare*, *Add a blocking CAA record*, *Remove all records*. The card and `.localhost` domains only exist while `DNS_RESOLVERS=local`.

### Check it with curl

Windows curl needs `--ssl-no-revoke` next to `--cacert`: Pebble certificates have no revocation endpoint.

```powershell
curl.exe --ssl-no-revoke --cacert api\storage\pebble-root.pem https://track.shop.localhost:8743/healthy
curl.exe --ssl-no-revoke --cacert api\storage\pebble-root.pem -X POST "https://track.shop.localhost:8743/g/collect?v=2&tid=G-TEST000000&cid=1.2&en=page_view"
```

Without `--cacert` curl refuses the certificate (`SEC_E_UNTRUSTED_ROOT`), as it should.

### Commands
- `certificates:check` (daily): updates expiry and renewal status for active custom domains. A domain whose certificate has expired becomes `acme_failed`.
- `certificates:reset`: deletes every stored certificate and the ACME account, tells gateways to clear their caches, and fetches new certificates. Active domains stay active. `pebble-up.ps1` runs it.

Known limits, by design:
- Pebble certificates last 1 hour, so renewals happen while you watch. Production uses Let's Encrypt's 90 days.
- A domain that is removed, or whose DNS breaks, keeps its certificate until it expires. The gateway still answers the TLS handshake but returns 421 for every request.
- GTM Preview is still not wired up.

## Run it locally (Windows / XAMPP)

Ports 8000 and 3000 are used by other projects on this machine, so this one uses **8710 (API)** and **3710 (web)**.
Composer is not installed globally. A verified `composer.phar` is in `.tools/`, with a `composer.bat` shim.

```powershell
# one-time
cd api
C:\xampp\php\php.exe ..\.tools\composer.phar install
copy .env.example .env; C:\xampp\php\php.exe artisan key:generate
C:\xampp\php\php.exe artisan migrate --seed      # needs MariaDB running and databases `trackr` + `trackr_test`
cd ..\web; npm install
```

Run these four processes:

```powershell
C:\xampp\php\php.exe artisan serve --port=8710                            # in api/
C:\xampp\php\php.exe artisan queue:work --queue=default,provision,dns     # in api/ (provisioning, emails)
C:\xampp\php\php.exe artisan schedule:work                                # in api/ (DNS re-checks)
npm run dev -- --port 3710                                                # in web/
```

Then open http://localhost:3710. In the Claude desktop app, `.claude/launch.json` starts `api` and `web`.

**Local test accounts** (seeded / created during development, local only):
- Demo admin, which can open `/admin`: `admin@trackr.test` / `password`
- Marketing demo ("Example Store", used for the landing-page screenshots): `marketing@trackr.test` / `password`. Seed it with `php artisan db:seed --class=MarketingDemoSeeder` after `CatalogSeeder`; it is idempotent and dispatches no jobs. For the screenshots (`web/scripts/capture-screens.ts`) set `TRACKING_BASE_DOMAIN=trk.example.com` and `PLATFORM_PROVISIONER=simulated` in `api/.env` before seeding, because built-in hostnames are stored at seed time.
- QA user: `qa@trackr.test` / `qa-password-123`

Mail goes to `api/storage/logs/laravel.log` (`MAIL_MAILER=log`), including invitation links.

## Tests

```powershell
cd api; C:\xampp\php\php.exe artisan test     # 116 tests: auth + 2FA, roles, invitations, containers, DNS + local DNS, gateway bus, Docker provisioner, reconcile, ACME issuer
cd gateway; go vet ./...; go test ./...        # 43 tests: routing table + Redis sync, request handler, TLS decisions, encrypted cert storage (race detector needs a C compiler; not on this machine)
cd web; npx -p typescript@5 -p vue-tsc@3 vue-tsc --noEmit -p .nuxt/tsconfig.app.json
```

DNS tests fake the DoH resolvers, and runtime tests fake the `docker` CLI and Redis, so the PHP suite needs neither network, Docker nor Redis. The ACME tests fake `gw:certs` and the TLS probe. The Go tests use an in-memory Redis (miniredis), so they need no Redis either.

## Decisions that differ from or add to `docs/05`

- **MySQL/MariaDB instead of PostgreSQL**, as requested. Migrations avoid Postgres-only types (JSON columns, no citext; hosts are lower-cased in code).
- **The browser only talks to Nuxt.** `web/server/middleware/api-proxy.ts` forwards `/api`, `/auth` and `/sanctum` to Laravel, so the Sanctum cookies are first-party.
  - It is not a `routeRules` proxy: h3 drops the `Accept` header there and follows redirects server-side, which loses `Set-Cookie`.
  - Laravel also forces JSON on `api/*` and `auth/*` (`ForceJsonResponse`).
- **Fortify routes live under `/auth/*`** in JSON-only mode (`views: false`). Passkeys are off for now.
- **Error format:** Laravel's default `{message, errors}`, not RFC 7807. That is simpler for the Nuxt forms; revisit for the public API (Phase 8).
- **Plan prices in `CatalogSeeder` are placeholders.** Pricing is still an open decision (Doc 7, C5). The landing page shows limits only.

## Next (roadmap)
- **Phase 2 on real servers:** Nomad cluster behind `ContainerProvisioner`, the `k6` density baseline, node-failure rescheduling.
- **Phase 3 on real servers:** Let's Encrypt instead of Pebble, real DNS resolvers, GTM Preview.
- **Phase 4:** metering and Stripe.
