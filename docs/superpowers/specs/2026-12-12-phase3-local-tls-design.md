# Phase 3 (local): custom domains with real HTTPS, tested with Pebble

Status: approved by the user on 2026-12-12 ("Skip Preview for now, sounds right").
Roadmap: `docs/06-development-roadmap.md`, Phase 3. Architecture: `docs/05-saas-technical-architecture.md` (gateway, on-demand TLS, `ask` rule).
Builds on Phase 2: `docs/superpowers/specs/2026-12-11-phase2-local-runtime-design.md`.

## Intent

Prove the certificate automation end to end on this PC, so moving to a real server later is a configuration change (a different ACME directory URL, ports 80/443), not new code.

A customer adds `track.shop.example`, creates the CNAME, and within minutes the domain is **active** with a real certificate the gateway serves. There are no manual steps. Failures say what went wrong in plain words.

## Goals

- The Go gateway terminates TLS for every host in its route map and obtains certificates **on demand** from an ACME CA (certmagic).
- Issuance happens **only for hosts the platform approved**: builtin hosts, and custom domains whose DNS check passed. Nobody can make the gateway request certificates for arbitrary names.
- Certificates and ACME account data are stored in **Redis**, so a second gateway shares them.
- A domain moves `dns_ok → issuing → active` with real certificate data (issuer, expiry), or to `acme_failed` with the CA's own error text.
- Renewal really happens and is observed, using short-lived Pebble certificates.
- Locally, a **"Simulate DNS" panel** stands in for the customer's DNS provider, so the full flow can be clicked through in the dashboard.

## Non-goals

- **GTM Preview.** Skipped by the user for now. It would need the Pebble root CA in the Windows trust store.
- Browser-trusted certificates. Only curl and the tests trust Pebble's root.
- Ports 80/443, a public server, Let's Encrypt staging or production, ZeroSSL fallback. These are later, as configuration.
- Wildcard certificates for builtin hosts through DNS-01. Production may want this; locally every builtin host gets its own on-demand certificate.
- HTTP→HTTPS redirects. Plain HTTP on 8780 keeps working locally, because Phase 2 tooling and tests use it.

## Anti-goals

- **No certificate request for a host that is not approved.** That would be a certificate-issuance DoS against the CA and a rate-limit hazard in production.
- No secrets (ACME account key, private keys) in logs, the API, the UI or `status_reason`.
- The simulated DNS panel must never exist when the platform uses real DNS resolvers.

## Constraints and facts

- Ports 80 and 443 on this PC are used at times by XAMPP Apache and other Docker projects. The gateway serves **HTTP on 8780** (as now) and **HTTPS on 8743**. Pebble is configured to validate HTTP-01 on 8780 and TLS-ALPN-01 on 8743.
- Pebble runs in Docker. It resolves names through **pebble-challtestsrv**, whose default answer for every name is the Docker host's IP. So Pebble reaches the gateway for any test hostname.
- Pebble generates a **new root CA every time it starts**. Certificates issued before a restart then fail verification against the new root.
- Pebble's ACME directory uses its own TLS certificate, signed by a CA in the Pebble repository (`pebble.minica.pem`). The gateway must trust it to talk to Pebble.
- Test domains use names under `.localhost` (for example `track.shop.localhost`), which browsers and curl send to 127.0.0.1 with no hosts-file change.

## Approaches considered

1. **Pebble in Docker plus a local DNS stand-in (chosen by the user).** Everything runs on this PC, no cost, real ACME protocol and real validation. The trade-off is that browsers don't trust the certificates.
2. **A public VPS plus a test subdomain with Let's Encrypt staging.** Proves trusted HTTPS and GTM Preview, but costs money and needs DNS changes. Deferred.
3. **mkcert-style local CA with no ACME.** Browser-trusted, but skips the ACME protocol, so nothing about issuance, validation or renewal gets proved. Rejected.

## Design

### Local DNS stand-in (API)

- New DNS driver **`local`** (`DNS_RESOLVERS=local`). It reads records from a dev-only table `local_dns_records` (`host`, `type` A/AAAA/CNAME/CAA, `value`). It implements the existing `DnsResolver` interface, so `DomainVerifier` is unchanged.
- In `local` mode, hostnames ending in `.localhost` are accepted for custom domains. The existing rules still apply: a subdomain is required, and platform hosts are refused.
- **"Simulate DNS" panel** on the domain page, shown only when the API reports `dns_simulated: true`. It offers:
  - **Create the correct CNAME** (to the region's ingress host).
  - **Create a wrong CNAME** (to test `dns_mismatch`).
  - **Proxy it through Cloudflare** (an A record in a Cloudflare range, to test `proxied_detected`).
  - **Add a blocking CAA record** (to test `caa_blocked`).
  - **Remove all records.**
  After any action the panel triggers the existing "Check now".
- API: `POST /api/v1/domains/{domain}/simulate-dns` with an `action`. It returns 404 unless the resolver is `local`, and it is authorised like the domain's other actions.

### Route map and the issuance rule

- The `gw:routes` entry gets a new field **`tls`**: `"allow"` or `"deny"`.
  - Builtin hosts: `allow`.
  - Custom domains in `issuing` or `active`: `allow`.
  - The schema version goes to `"2"`, and the gateway accepts 1 and 2 (`tls` missing means `deny`).
- Custom domains in `issuing` are now **published** (today only active ones are).
  - Requests to an `issuing` host answer **503 `{"error":"domain_not_ready"}`**, except ACME challenges. Traffic starts when the domain is active.
  - The route field for this is **`domain_state`**: `active` or `issuing`. Builtin hosts are always `active`.
- The gateway's on-demand **decision function** allows a certificate only when the host is in the loaded map with `tls: allow`, and the host is not throttled (below). The map is local, so no network round trip is needed.
- Deleting a domain removes its route (as today); its stored certificate is left to expire. *(my call)*

### Gateway TLS (Go)

- certmagic with:
  - an ACME issuer pointed at the directory URL from env, trusting the Pebble directory CA from a PEM file;
  - on-demand issuance with the decision function above;
  - a **Redis storage** implementation of `certmagic.Storage`, with locks using SET NX, a TTL and refresh, under the key prefix `gw:tls:`.
- **Listeners:**
  - HTTPS on `GW_TLS_LISTEN` (`:8743`).
  - HTTP on `:8780`, wrapped by the ACME HTTP-01 challenge handler.
  - TLS-ALPN-01 is handled by the TLS listener.
- **Issuance status for the API:** a `gw:certs` hash, host → JSON with two parts, written from certmagic's event hooks (obtained, failed, renewed). The error text is the CA's message, with no keys. *(my call: two parts, so a failed renewal never hides the certificate still being served)*
  ```json
  {"current": {"issuer": "Pebble Intermediate CA 3f1a2b", "not_after": "2026-12-12T15:00:00Z", "serial": "…"} | null,
   "last_attempt": {"ok": true|false, "renewal": true|false, "error": "…", "at": "…"}}
  ```
- **Per-host issuance throttle** *(my call, from the docs/05 ask rule)*: after a failed attempt, the decision function refuses that host for 2 minutes, then 4, 8, … up to 1 hour, in memory per gateway. A success clears it. This stops an approved host that keeps failing (builtin hosts included) from causing an order on every handshake.
- **Encryption at rest** *(my call, so production needs no new code)*: the Redis storage encrypts every value with AES-256-GCM using `GW_TLS_STORAGE_KEY` (32 bytes, base64, from env). The gateway refuses to start TLS without it. Keys are only plain bytes in memory.
- When TLS is not configured (`GW_ACME_DIRECTORY` empty), the gateway behaves exactly as in Phase 2.
- Request logs gain `"tls": true|false`.

### Certificate issuer (API)

- New `CertificateIssuer` driver **`acme`** (`PLATFORM_CERT_ISSUER=acme`). `issue(Domain)`:
  1. Sets the domain to `issuing` and publishes the route (`tls: allow`, `domain_state: issuing`).
  2. Dispatches **`WarmUpCertificateJob`**. It makes an HTTPS request to the gateway's TLS port with SNI = the host, which triggers issuance. Then it reads `gw:certs[host]`:
     - `valid` → domain `active`, `cert_expires_at` = `not_after`, `observed.certificate = {issuer, not_after}`, route republished with `domain_state: active`.
     - `failed` → `acme_failed` with the CA's error, and the route is set back to `tls: deny`.
     - no entry yet → retry with backoff (about 2 minutes in total), then `acme_failed` "The certificate was not issued in time."
- A **daily** job (`certificates:check`) reads `gw:certs` for active domains and updates `cert_expires_at` and `observed.certificate` from `current`, so renewals show in the UI.
  - A failed renewal (`last_attempt.ok = false` with a `current` certificate) **keeps the domain active**. The error goes into `observed.certificate.renewal_error` and the log; certmagic keeps retrying. *(my call: a renewal hiccup must never stop live tracking)*
  - Only an expired `current` certificate moves the domain to `acme_failed` (route `tls: deny`).
  - An expiry within 7 days is logged as a warning.
- Builtin hosts are not tracked in the domain status flow; their certificates appear on first HTTPS request.
- The `simulated` issuer stays the default for tests and for machines without Pebble.
- `ContainerResource.certificates_simulated` becomes false with `acme`, so the dashboard banner updates. `server_url` uses `https` and port 8743 through the existing `GATEWAY_PUBLIC_*` settings.

### Pebble setup

- Two containers on the `trackr` network:
  - `trackr-pebble`: ACME on 14000, management on 15000.
  - `trackr-challtestsrv`: default IPv4 = the Docker host.
- Config: `httpPort 8780`, `tlsPort 8743`, a short certificate validity for the renewal test, and `PEBBLE_VA_NOSLEEP=1`.
- A script `scripts/pebble-up.ps1` (re)creates both and writes Pebble's current root to `storage/pebble-root.pem`, for curl and the warm-up job. Pebble's directory CA (`pebble.minica.pem`) is kept in `gateway/testdata/`.
- **After a Pebble restart** the old certificates and the ACME account are unknown to the new Pebble. `php artisan certificates:reset` *(my call; a local tool only)*:
  1. Deletes everything under `gw:tls:*` (account and certificates) and `gw:certs`.
  2. Publishes `tls-reset` on `cfg:updates`. Gateways drop their in-memory certificate cache (the bus contract gains this one message; everything else is unchanged).
  3. Re-warms every active domain **without** changing its status, through the same warm-up job in a "re-warm" mode: success updates the certificate fields; failure is logged and left for the daily check.
  `scripts/pebble-up.ps1` runs it automatically after recreating Pebble.

## Acceptance criteria (local)

1. Add `track.shop.localhost`, click **Create the correct CNAME**: the domain reaches **active** in under 2 minutes, with no other step.
2. `curl --cacert storage/pebble-root.pem https://track.shop.localhost:8743/healthy` returns `ok`. The certificate's issuer is Pebble's intermediate.
3. GA4 `/g/collect` over HTTPS through the custom domain returns 200 from the tagging server.
4. Wrong CNAME → `dns_mismatch` with the observed value. Cloudflare proxy → `proxied_detected`. Blocking CAA → `caa_blocked`.
5. A TLS handshake for a host not in the map (or `tls: deny`) gets no certificate, and Pebble shows no order for it.
6. Renewal: with short-lived certificates, certmagic renews before expiry, `gw:certs` shows the new `not_after`, and the daily check (run by hand) updates the UI.
7. Restarting the gateway serves the stored certificate without a new order (Redis storage).
8. Unit and feature tests cover the decision function, Redis storage (including locks), the issuer job outcomes, the DNS stand-in and the schema-2 route fields.

## Left to the builder

- certmagic configuration details (event names, the renewal window for short certificates).
- Exact Pebble config file fields for validity, verified in a first spike.
- Retry and backoff numbers in `WarmUpCertificateJob`, within about 2 minutes in total.
- The layout of the Simulate DNS panel, following the existing domain page styles.

## Acceptance results (local, 2026-12-12)

Run on test container `nhtj6kkm` (GTM-NB753W3Q) with `track.shop.localhost`, Pebble 2.10.3 (1-hour certificates), gateway on 8743, API with `PLATFORM_CERT_ISSUER=acme` and `DNS_RESOLVERS=local`.

| # | Criterion | Result |
|---|---|---|
| 1 | Correct CNAME → active, no other step | Pass. Active 5 s after the click. |
| 2 | `curl --cacert storage/pebble-root.pem …/healthy` | Pass. `ok`. Issuer `Pebble Intermediate CA 45556f`, SAN `track.shop.localhost`. Without `--cacert`: `SEC_E_UNTRUSTED_ROOT`. |
| 3 | GA4 `/g/collect` over HTTPS on the custom domain | Pass. 200 (built-in host also 200). |
| 4 | Wrong CNAME / Cloudflare proxy / blocking CAA | Pass. `dns_mismatch` ("…DNS returns wrong.example.net"), `proxied_detected`, `caa_blocked`. Route removed from the gateway in each case. |
| 5 | Host not in the map gets no certificate | Pass. Handshake for `stranger.shop.localhost` refused; Pebble order count unchanged (29 → 29 log lines). |
| 6 | Renewal shows after `certificates:check` | Pass. certmagic renewed 11 min after issuance (`renewal: true`, new `not_after` 09:02:26); the check moved the dashboard expiry from 08:51:49 to 09:02:26. |
| 7 | Gateway restart serves stored certificates | Pass. Same serials before and after; Pebble "Added order" count 5 → 5. |
| – | `pebble-up.ps1` (new root) + `certificates:reset` | Pass. Script 6 s; both hosts re-issued from `Pebble Intermediate CA 581e14` within 15 s; the domain stayed active. |

Found during the run and fixed (commit `3a5dc20`): a domain returning from `caa_blocked` while the gateway still stored its certificate timed out as "not issued in time", because re-issuing cleared `gw:certs` and certmagic serves a stored certificate without a new event. The warm-up now accepts a still-valid record and the verified certificate its own TLS handshake is shown.

Noted, by design: a host that leaves the map keeps its already-issued certificate at the TLS layer until expiry; every HTTP request to it gets 421.
