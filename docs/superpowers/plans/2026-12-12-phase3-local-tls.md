# Phase 3 (local TLS with Pebble) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The Go gateway serves HTTPS with certificates it obtains on demand from Pebble, only for hosts the platform approved. The API drives domains `dns_ok → issuing → active` from real issuance results, and a "Simulate DNS" panel stands in for the customer's DNS provider.

**Architecture:**
- **Gateway:** certmagic (on-demand, ACME issuer pointed at Pebble) with an encrypted Redis `certmagic.Storage`. It writes issuance results to `gw:certs`.
- **API:**
  - Publishes schema-2 routes (`tls`, `domain_state`).
  - Warms up new hosts with an HTTPS request and reads `gw:certs` to decide the domain's status.
  - A `local` DNS driver backed by a table replaces public resolvers on this PC.

**Tech Stack:** Go 1.27, certmagic v0.25.6, go-redis v9, miniredis (tests); Laravel 13 / PHP 8.5; Nuxt 4; Pebble v2.10.3 and pebble-challtestsrv in Docker.

**Spec:** `docs/superpowers/specs/2026-12-12-phase3-local-tls-design.md`. Read it with this plan. The Phase 2 spec and plan describe the route bus and the gateway this builds on.

## Global Constraints

- **Ports:** gateway HTTP `:8780` (unchanged), HTTPS `GW_TLS_LISTEN` default `:8743`. Pebble validates HTTP-01 on 8780 and TLS-ALPN-01 on 8743. Nothing binds 80/443.
- **The issuance rule:** a certificate only for a host in the loaded map with `tls: "allow"` and not throttled.
- **Throttle:** after a failed attempt, refuse the host for 2 min, doubling each failure, capped at 1 h. A success clears it. In memory, per gateway.
- **Redis:**
  - Certificate storage lives under the key prefix `gw:tls:` in DB 2. Values are AES-256-GCM encrypted with `GW_TLS_STORAGE_KEY` (32 bytes, base64). TLS does not start without it.
  - `gw:certs` hash: host → `{"current": {"issuer","not_after","serial"}|null, "last_attempt": {"ok","renewal","error","at"}}`.
  - Route schema `"2"`. The gateway accepts `"1"` and `"2"`; a missing `tls` means `"deny"` and a missing `domain_state` means `"active"`.
  - Pub/sub `cfg:updates` gains the message `tls-reset`.
- **Secrets:** no private keys or account keys in logs, the API, the UI or `status_reason`.
- **Simulate DNS:** exists only with `DNS_RESOLVERS=local`. The endpoint returns 404 otherwise.
- **Domain warm-up:** about 2 minutes in total, then `acme_failed` "The certificate was not issued in time."
- **Renewal failure:** keeps the domain `active`, with `observed.certificate.renewal_error`. Only an expired `current` certificate moves it to `acme_failed`.
- **Defaults:** `simulated` stays the default certificate issuer, in phpunit.xml and `.env.example`.

## Review Focus

1. **A host's DNS is removed after it went active.** The domain stays active; serving keeps working until the existing re-verification flow changes the status. Pinned in Task 6 (`test_active_domain_keeps_tls_allow`).
2. **Two gateway processes renew the same certificate at once.** The Redis lock means only one orders it. Pinned in Task 2 (`TestLockExcludesSecondHolderUntilUnlock`, `TestLockExpiresIfHolderDies`).
3. **The SNI is uppercase, has a trailing dot, or is an IP address.** It is normalised like Host routing; an IP never gets a certificate. Pinned in Task 4 (`TestDecisionNormalisesAndRefusesIPs`).
4. **A Pebble restart while domains are active.** `certificates:reset` re-warms them without leaving `active`. Pinned in Task 7 (`test_reset_rewarms_without_changing_status`).
5. **A warm-up whose `gw:certs` entry is left over from an earlier failure.** The job clears it before warming, so an old failure is never read as the new result. Pinned in Task 7 (`test_stale_failure_is_cleared_before_warmup`).

---

### Task 1: Pebble environment and spike

**Files:**
- Create: `scripts/pebble-up.ps1`, `scripts/pebble/pebble-config.json`, `gateway/testdata/pebble.minica.pem`
- Modify: `.gitignore` (add `api/storage/pebble-root.pem`)

**Produces:** Pebble's ACME directory at `https://localhost:14000/dir` and management at `https://localhost:15000`; `api/storage/pebble-root.pem` (the current root plus intermediate); `gateway/testdata/pebble.minica.pem` (the directory's own TLS CA).

- [ ] **Step 1:** Pull `ghcr.io/letsencrypt/pebble:v2.10.3` and `ghcr.io/letsencrypt/pebble-challtestsrv:v2.10.3`. In a throwaway run, find the config field for certificate validity in this version (a profile `validityPeriod` or `certificateValidityPeriod`). Note the result at the top of the config file as a comment line inside the `_note` key.
- [ ] **Step 2:** Write `pebble-config.json`: `listenAddress 0.0.0.0:14000`, `managementListenAddress 0.0.0.0:15000`, `httpPort 8780`, `tlsPort 8743`, the image's own cert and key paths, and a default validity of **1 hour** (renewal is testable in about 20 minutes with certmagic's 1/3 window).
- [ ] **Step 3:** Write `pebble-up.ps1`. It:
  - removes and recreates `trackr-challtestsrv` and `trackr-pebble` on network `trackr`, with `--restart unless-stopped`;
  - starts challtestsrv with `-defaultIPv4` set to the Docker host IP, resolved inside the network from `host.docker.internal`, with DNS on 8053;
  - starts Pebble with `-dnsserver trackr-challtestsrv:8053` and `PEBBLE_VA_NOSLEEP=1`;
  - publishes 14000 and 15000 on 127.0.0.1 only;
  - waits for `/dir`;
  - downloads `/roots/0` and `/intermediates/0` into `api/storage/pebble-root.pem`;
  - runs `php artisan certificates:reset` if the artisan command exists.
  Copy `test/certs/pebble.minica.pem` from the Pebble repository at tag v2.10.3 into `gateway/testdata/`.
- [ ] **Step 4:** Run the script. Expected: `curl --cacert gateway/testdata/pebble.minica.pem https://localhost:14000/dir` returns JSON with `newOrder`, and `api/storage/pebble-root.pem` contains two certificates.
- [ ] **Step 5:** Commit: `Phase 3: Pebble test CA setup`.

### Task 2: Encrypted Redis storage for certmagic

**Files:**
- Create: `gateway/internal/tlsstore/store.go`, `gateway/internal/tlsstore/store_test.go`

**Interfaces:**
- **Produces:**
  - `tlsstore.New(rdb *redis.Client, key []byte, prefix string) (*Store, error)`. It errors unless the key is 32 bytes.
  - `*Store` implements `certmagic.Storage`: `Store, Load, Delete, Exists, List, Stat, Lock, Unlock`.
  - `(*Store) DeleteAll(ctx) error` deletes every key under the prefix, for `tls-reset`.
- `Load` of a missing key returns `fs.ErrNotExist`, as certmagic expects.
- `List(prefix, recursive)` follows certmagic's path semantics. Keys are stored as `gw:tls:` plus the certmagic key, plus a `gw:tls:meta:` sibling holding modified time and size for `Stat`.
- `Lock` uses `SET NX PX 30000` with a random token, polls every 500 ms until the context is done, and refreshes every 10 s until `Unlock`. `Unlock` deletes only if the token matches (Lua compare-and-delete).

- [ ] **Step 1: Write the failing tests** (miniredis):
  - `TestStoreLoadRoundTripIsEncrypted`: `Store("certificates/x/x.key", []byte("PRIVATE"))`, then `Load` returns `PRIVATE`. The raw Redis value does not contain `PRIVATE`.
  - `TestLoadMissingIsErrNotExist`: `errors.Is(err, fs.ErrNotExist)`.
  - `TestWrongKeyCannotDecrypt`: a second `Store` with a different key gets an error from `Load`.
  - `TestListRecursiveAndNot`: for keys `a/b/c` and `a/d`, `List("a", false)` gives `[a/b, a/d]` and `List("a", true)` gives `[a/b, a/b/c, a/d]`, order-insensitive.
  - `TestStatReportsSizeAndIsTerminal`.
  - `TestLockExcludesSecondHolderUntilUnlock`: the second `Lock` blocks; after `Unlock` it succeeds within 1 s.
  - `TestLockExpiresIfHolderDies`: miniredis `FastForward(31s)` without refresh, then a second `Lock` succeeds.
  - `TestDeleteAllRemovesOnlyPrefix`: `gw:routes` survives.
  - `TestNewRejectsShortKey`.
- [ ] **Step 2:** `go test ./internal/tlsstore/` → FAIL (package missing).
- [ ] **Step 3:** Implement. Use `crypto/aes` + `cipher.NewGCM`, storing `nonce‖ciphertext`.
- [ ] **Step 4:** `go test ./internal/tlsstore/ && go vet ./...` → PASS.
- [ ] **Step 5:** Commit: `gateway: encrypted Redis storage for certmagic`.

### Task 3: Route schema 2 in the gateway

**Files:**
- Modify: `gateway/internal/routes/table.go`, `gateway/internal/routes/redis.go`, `gateway/internal/proxy/handler.go`, and their tests

**Interfaces:**
- **Produces:**
  - `routes.Route` gains `TLS string` (json `tls`) and `DomainState string` (json `domain_state`).
  - `(Route) TLSAllowed() bool`: true only when `TLS == "allow"`.
  - `routes.SupportedSchemas = []string{"1","2"}`.
  - `Syncer` calls an optional `OnTLSReset func()` when `cfg:updates` carries `tls-reset`. That message is not treated as a host.

- [ ] **Step 1: Write the failing tests:**
  - `TestSchemaOneAndTwoAccepted`, `TestSchemaThreeRejected`.
  - `TestMissingFieldsDefault`: a v1 entry gives `TLSAllowed()==false` and `DomainState=="active"`.
  - `TestTLSResetMessageCallsHook`: the hook is called once and the table is unchanged.
  - Handler: `TestIssuingDomainIs503DomainNotReady`: 503 with body `{"error":"domain_not_ready"}` and `Retry-After: 30`. Not proxied, even when running.
  - Handler: `TestLogHasTLSField`: a request with `r.TLS != nil` logs `"tls":true`.
- [ ] **Step 2:** `go test ./...` → the new tests FAIL.
- [ ] **Step 3:** Implement. The `domain_not_ready` check goes after the unknown-host and `/healthy` rules and before the state rules.
- [ ] **Step 4:** `go test ./... && go vet ./...` → PASS.
- [ ] **Step 5:** Commit: `gateway: route schema 2 (tls, domain_state)`.

### Task 4: Gateway TLS: decision, throttle, cert status, listeners

**Files:**
- Create: `gateway/internal/tlsmgr/manager.go`, `gateway/internal/tlsmgr/manager_test.go`
- Modify: `gateway/cmd/gateway/main.go`, `gateway/go.mod` (add `github.com/caddyserver/certmagic v0.25.6`), `.claude/launch.json` (gateway env)

**Interfaces:**
- **Consumes:** `tlsstore.Store` (Task 2); `routes.Table.Lookup`, `Route.TLSAllowed` and `Syncer.OnTLSReset` (Task 3).
- **Produces:**
  - `tlsmgr.Config{Directory, DirectoryCAFile string; Email string; Store *tlsstore.Store; Redis *redis.Client; Table Lookuper; Log *slog.Logger; Now func() time.Time}`.
  - `tlsmgr.New(Config) (*Manager, error)`.
  - `(*Manager) Decide(ctx, name string) error`: the on-demand DecisionFunc.
  - `(*Manager) OnEvent(ctx, event string, data map[string]any) error`: writes `gw:certs`.
  - `(*Manager) TLSConfig() *tls.Config`.
  - `(*Manager) HTTPHandler(next http.Handler) http.Handler`: the HTTP-01 challenge wrapper.
  - `(*Manager) Reset(ctx) error`: clears the certmagic cache, `DeleteAll` on the store, and the throttle.
- **Env:**
  - `GW_ACME_DIRECTORY`: empty means TLS off and Phase 2 behaviour.
  - `GW_ACME_CA_FILE`: the directory CA.
  - `GW_ACME_EMAIL`: default `ops@trackr.localhost`.
  - `GW_TLS_LISTEN`: default `:8743`.
  - `GW_TLS_STORAGE_KEY`.
- `OnEvent`:
  - `cert_obtained` sets `current` from the leaf (issuer CN, NotAfter RFC3339, serial hex), read from storage through the event's `certificate_path`, and `last_attempt.ok=true`. It also clears the host's throttle.
  - `cert_failed` keeps `current`, sets `last_attempt` `{ok:false, renewal, error}`, and throttles the host.
- The error text comes from the event's `error`, passed through `scrubSecrets` (drops anything that looks like PEM or a JWS).

- [ ] **Step 1: Write the failing tests** (no network; miniredis plus a fake Lookuper):
  - `TestDecisionAllowsOnlyTLSAllowedHosts`: allow → nil; deny, missing, or table not loaded → error.
  - `TestDecisionNormalisesAndRefusesIPs`: `TRACK.Shop.localhost.` → allowed as `track.shop.localhost`; `127.0.0.1` and `::1` → error.
  - `TestFailedEventThrottlesWithBackoff`: a fake `Now`. After failure 1, `Decide` errors for 2 min and allows at 2:01. After failure 2, it errors for 4 min. The cap is 1 h.
  - `TestObtainedEventWritesCurrentAndClearsThrottle`: a self-signed test certificate saved in the store at the event's path; `gw:certs` JSON has `current.not_after` equal to the certificate's NotAfter and `last_attempt.ok == true`.
  - `TestRenewalFailureKeepsCurrent`: obtained, then `cert_failed` with `renewal:true` → `current` unchanged and `last_attempt.ok == false`.
  - `TestResetClearsStoreAndThrottle`.
- [ ] **Step 2:** `go test ./internal/tlsmgr/` → FAIL.
- [ ] **Step 3:** Implement with `certmagic.NewCache` plus `certmagic.New(cache, cfg)`.
  - Use `NewACMEIssuer` with `CA: Directory`, `TrustedRoots` from the CA file, `Agreed: true`, `Email`, and `DisableTLSALPNChallenge: false`.
  - Set `OnDemand: &certmagic.OnDemandConfig{DecisionFunc: m.Decide}`.
  - Wire `main.go`: when TLS is on, also run `http.Server{Addr: GW_TLS_LISTEN, TLSConfig: m.TLSConfig(), Handler: proxyHandler}` with `ListenAndServeTLS("","")`.
  - Wrap the HTTP handler with `m.HTTPHandler` and set `syncer.OnTLSReset = func(){ m.Reset(ctx) }`.
  - Graceful shutdown for both servers.
- [ ] **Step 4:** `go test ./... && go vet ./... && go build ./cmd/gateway` → PASS.
- [ ] **Step 5:** Commit: `gateway: on-demand TLS with certmagic`.

### Task 5: Local DNS stand-in (API)

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_120000_create_local_dns_records_table.php`
  - `api/app/Models/LocalDnsRecord.php`
  - `api/app/Services/Dns/LocalResolver.php`
  - `api/app/Services/Dns/DnsSimulator.php`
  - `api/tests/Feature/LocalDnsTest.php`
- Modify:
  - `api/app/Services/Dns/ResolverPool.php` (or wherever resolvers are built from `platform.dns.resolvers`): add `local`.
  - `api/app/Http/Controllers/Api/DomainController.php`: the `simulateDns` action, and `.localhost` acceptance in local mode.
  - `api/routes/api.php`: `POST domains/{domain}/simulate-dns`.
  - `api/app/Http/Resources/DomainResource.php`: `dns_simulated: bool`.

**Interfaces:**
- **Produces:**
  - `LocalResolver implements DnsResolver`, `name() = 'local'`. It answers A/AAAA/CNAME/CAA from the table, follows one CNAME level for A like a real resolver, and returns an empty answer otherwise.
  - `DnsSimulator::apply(Domain $domain, string $action): void` with actions `correct_cname | wrong_cname | cloudflare_proxy | blocking_caa | clear`:
    - The wrong CNAME target is `wrong.example.net`.
    - The Cloudflare A record is `104.16.0.1`.
    - The CAA record is on the domain's parent: `0 issue "digicert.com"`.
  - `DnsSimulator::enabled(): bool`: true only when the resolvers are exactly `['local']`.

- [ ] **Step 1: Write the failing tests:**
  - `test_endpoint_404_unless_local_mode`.
  - `test_correct_cname_leads_to_dns_ok_then_issuer`: local mode, simulated issuer; add `track.shop.localhost`, run `correct_cname`, and the domain is `active`.
  - `test_wrong_cname_is_dns_mismatch_with_observed_value`: `observed` contains `wrong.example.net`.
  - `test_cloudflare_proxy_is_proxied_detected`.
  - `test_blocking_caa_is_caa_blocked`.
  - `test_localhost_hosts_rejected_outside_local_mode`.
  - `test_only_workspace_members_with_infrastructure_rights_can_simulate`: 403 for a viewer.
- [ ] **Step 2:** `php artisan test --filter=LocalDnsTest` → FAIL.
- [ ] **Step 3:** Implement. After `apply`, the controller runs the existing verification synchronously (as the "Check now" endpoint does) and returns the domain resource.
- [ ] **Step 4:** Run the filter → PASS. Run the full suite → PASS.
- [ ] **Step 5:** Commit: `api: local DNS stand-in and Simulate DNS endpoint`.

### Task 6: Schema-2 routes from the API

**Files:**
- Modify: `api/app/Services/Gateway/GatewayRoutes.php`, `RouteBus.php` (`SCHEMA = '2'`), `api/app/Observers/DomainObserver.php`, `api/tests/Feature/GatewayRoutesTest.php`

**Interfaces:**
- **Produces:**
  - Route JSON gains `tls` (`allow` | `deny`) and `domain_state` (`active` | `issuing`).
  - `GatewayRoutes::routable(Domain)`: true for builtin, `issuing` or `active`.
  - `GatewayRoutes::routeForDomain(Domain $d): array` replaces `routeFor(Container)` where per-host fields differ. `publishContainer` publishes each host with its own `tls` and `domain_state`.

- [ ] **Step 1: Write the failing tests:**
  - `test_builtin_route_has_tls_allow_and_active`.
  - `test_issuing_domain_is_published_with_issuing_state`.
  - `test_active_domain_keeps_tls_allow`.
  - `test_failed_domain_is_forgotten`: `acme_failed` → the host is removed.
  - `test_schema_is_2_after_replace_all`.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the full suite → PASS.
- [ ] **Step 5:** Commit: `api: schema-2 routes (tls, domain_state)`.

### Task 7: ACME certificate issuer, warm-up, daily check, reset

**Files:**
- Create:
  - `api/app/Services/Runtime/AcmeCertificateIssuer.php`
  - `api/app/Services/Gateway/GatewayCerts.php`
  - `api/app/Jobs/WarmUpCertificateJob.php`
  - `api/app/Console/Commands/CheckCertificates.php` (`certificates:check`)
  - `api/app/Console/Commands/ResetCertificates.php` (`certificates:reset`)
  - `api/tests/Feature/AcmeIssuerTest.php`
- Modify:
  - `api/app/Providers/AppServiceProvider.php`: `'acme' => AcmeCertificateIssuer`.
  - `api/config/platform.php`: a `tls` block with `gateway_https` (`https://127.0.0.1:8743`), `ca_file` (`storage_path('pebble-root.pem')`), and `warmup` attempts and backoff.
  - `api/routes/console.php`: `certificates:check` daily.
  - `.env.example`, and `.env` to switch to acme and https.

**Interfaces:**
- **Consumes:** routes from Task 6; `gw:certs` written by Task 4.
- **Produces:**
  - `GatewayCerts::get(string $host): ?array` (the decoded two-part JSON), `forget(string $host)`, `forgetAll()`.
  - `WarmUpCertificateJob(string $domainId, bool $rewarm = false)`: tries 8, backoff `[5,10,15,20,20,20,20]` seconds (about 2 minutes).
  - Each attempt makes a Laravel Http GET to `gateway_https.'/healthy'`, with a Guzzle `curl` option `CURLOPT_RESOLVE` mapping `host:8743` to `127.0.0.1`, `verify` set to `ca_file`, and a 10 s timeout. Then it reads `GatewayCerts::get`.

- [ ] **Step 1: Write the failing tests** (Http::fake for the warm-up; `gw:certs` through a fake `GatewayCerts` bound in the container):
  - `test_issue_sets_issuing_publishes_and_dispatches_warmup`.
  - `test_valid_cert_makes_domain_active_with_expiry_and_issuer`.
  - `test_failed_cert_is_acme_failed_with_ca_error_and_route_forgotten`.
  - `test_no_result_after_retries_is_not_issued_in_time`.
  - `test_stale_failure_is_cleared_before_warmup`.
  - `test_check_updates_expiry_after_renewal`.
  - `test_renewal_failure_keeps_active_with_renewal_error`.
  - `test_expired_current_becomes_acme_failed`.
  - `test_reset_rewarms_without_changing_status`.
  - `test_reset_publishes_tls_reset`.
  - `test_ca_error_with_pem_is_scrubbed_from_reason`.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement. `RouteBus` gains `publishControl(string $message)` (Redis: `PUBLISH cfg:updates tls-reset`; the in-memory bus records it in `$published`). `ContainerResource.certificates_simulated` reads `isSimulated()` (already true for `simulated`, false for `acme`).
- [ ] **Step 4:** Run the full suite → PASS. Run Pint.
- [ ] **Step 5:** Commit: `api: ACME issuer, warm-up, certificate check and reset`.

### Task 8: Dashboard: Simulate DNS panel and certificate details

**Files:**
- Modify: the domain detail component on `web/app/pages/app/containers/[id].vue` (or the domain component it uses), `web/app/utils/types.ts` (`dns_simulated`, `observed.certificate`)

**Produces:**
- When `dns_simulated` is true, a "Simulate DNS (local only)" card on a custom domain with five buttons, labelled exactly:
  - "Create the correct CNAME"
  - "Create a wrong CNAME"
  - "Proxy it through Cloudflare"
  - "Add a blocking CAA record"
  - "Remove all records"
  Each calls the endpoint and refreshes the domain.
- An active domain shows "Certificate: {issuer} · expires {date}", plus `renewal_error` in amber when present.

- [ ] **Step 1:** Implement following the existing domain card styles.
- [ ] **Step 2:** `npx vue-tsc --noEmit` → exit 0.
- [ ] **Step 3:** Commit: `web: Simulate DNS panel and certificate details`.

### Task 9: End-to-end acceptance, docs

**Files:**
- Modify: `README.md` (a Phase 3 local section: Pebble setup, env, curl checks, reset), the spec (append the results table)

- [ ] **Step 1:** Run `scripts/pebble-up.ps1`. Start the gateway with TLS env, the API (acme issuer, `DNS_RESOLVERS=local`, `GATEWAY_PUBLIC_SCHEME=https`, `GATEWAY_PUBLIC_PORT=8743`), the worker and the scheduler.
- [ ] **Step 2:** Run spec acceptance criteria 1–7 in the dashboard and with curl (`--cacert api/storage/pebble-root.pem`), on the user's test container `nhtj6kkm`. Record times.
- [ ] **Step 3:** Run the full PHP and Go test suites and `vue-tsc`.
- [ ] **Step 4:** Commit: `Phase 3: docs and acceptance results`.
