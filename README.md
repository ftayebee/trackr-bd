# Trackr (working name): managed server-side GTM platform

The control plane of a Stape-class hosting platform. The audit and design are in [`docs/`](docs/). Start with
[`docs/01-executive-summary.md`](docs/01-executive-summary.md) and [`docs/05-saas-technical-architecture.md`](docs/05-saas-technical-architecture.md).

| Folder | What it is |
|---|---|
| [`api/`](api/) | Laravel 13 API + Filament 5 ops admin, MariaDB/MySQL |
| [`web/`](web/) | Nuxt 4 app: WebGL landing page (three.js) and the customer dashboard |
| `docs/` | Audit reports, architecture, roadmap |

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

### Simulated until the data plane exists
There is no Go tracking gateway or Nomad/sGTM runtime yet (roadmap Phases 2–3). Two drivers stand in, selected in `api/.env`:
- `PLATFORM_PROVISIONER=simulated` marks a container *running* once its config is saved.
- `PLATFORM_CERT_ISSUER=simulated` marks a domain *active* once DNS verifies. No certificate is requested.

The dashboard shows a "Development environment" banner while either is simulated. To plug in the real runtime, implement `ContainerProvisioner` / `CertificateIssuer` (`api/app/Services/Runtime/`) and bind them in `AppServiceProvider`.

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
- QA user: `qa@trackr.test` / `qa-password-123`

Mail goes to `api/storage/logs/laravel.log` (`MAIL_MAILER=log`), including invitation links.

## Tests

```powershell
cd api; C:\xampp\php\php.exe artisan test     # 37 tests: auth + 2FA, roles, invitations, containers, DNS state machine
cd web; npx -p typescript@5 -p vue-tsc@3 vue-tsc --noEmit -p .nuxt/tsconfig.app.json
```

DNS tests fake the DoH resolvers, so they never touch the network.

## Decisions that differ from or add to `docs/05`

- **MySQL/MariaDB instead of PostgreSQL**, as requested. Migrations avoid Postgres-only types (JSON columns, no citext; hosts are lower-cased in code).
- **The browser only talks to Nuxt.** `web/server/middleware/api-proxy.ts` forwards `/api`, `/auth` and `/sanctum` to Laravel, so the Sanctum cookies are first-party.
  - It is not a `routeRules` proxy: h3 drops the `Accept` header there and follows redirects server-side, which loses `Set-Cookie`.
  - Laravel also forces JSON on `api/*` and `auth/*` (`ForceJsonResponse`).
- **Fortify routes live under `/auth/*`** in JSON-only mode (`views: false`). Passkeys are off for now.
- **Error format:** Laravel's default `{message, errors}`, not RFC 7807. That is simpler for the Nuxt forms; revisit for the public API (Phase 8).
- **Plan prices in `CatalogSeeder` are placeholders.** Pricing is still an open decision (Doc 7, C5). The landing page shows limits only.

## Next (roadmap)
- **Phase 2:** the Go gateway, Nomad and `gtm-cloud-image` behind the `ContainerProvisioner` interface.
- **Phase 3:** certmagic on-demand TLS behind `CertificateIssuer`.
- **Phase 4:** metering and Stripe.
