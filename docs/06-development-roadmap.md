# Document 6: Development Roadmap (Phases 1–10)

**Assumed team:**
- **BE:** 1 Laravel/PHP engineer
- **GO:** 1 Go + DevOps engineer
- **FE:** 1 Nuxt/Vue engineer
- **QA:** part-time QA and product

Effort is in **engineer-weeks (ew)**. Calendar time assumes the three engineers work in parallel. Priorities P0–P3 are from Document 2 §8; architecture is from Document 5.

| Phase | Name | Main priority | Effort | Calendar |
|---|---|---|---|---|
| 1 | Foundations | P0 | 9 ew | weeks 1–3 |
| 2 | sGTM runtime MVP (single node) | P0 | 12 ew | weeks 4–7 |
| 3 | Custom domains + SSL automation | P0 | 9 ew | weeks 8–10 |
| 4 | Metering, plans, billing | P0 | 9 ew | weeks 11–13 |
| 5 | Observability: health, usage, logs, alerts | P0/P1 | 12 ew | weeks 14–17 |
| — | **Private beta** (≈ 10 friendly agencies) | — | — | week 18 |
| 6 | Power-Ups v1 | P1 | 12 ew | weeks 18–21 |
| 7 | Onboarding: wizard, templates, WooCommerce plugin | P1 | 12 ew | weeks 22–25 |
| — | **Public launch** (Free / Pro / Business) | — | — | week 26 |
| 8 | Teams, public API, Data Store, utilities | P1/P2 | 12 ew | weeks 26–29 |
| 9 | Gateways product line + automatic DNS | P2/P3 | 12 ew | weeks 30–33 |
| 10 | Multi-region, enterprise, scale | P3 | 18+ ew | weeks 34–40+ |

---

## Phase 1: Foundations
- **Deliverables:**
  - Monorepo: `api/` Laravel 12, `web/` Nuxt 3, `gateway/` Go, `infra/` Terraform + Ansible + Nomad specs.
  - CI on GitHub Actions: lint, tests, Docker builds.
  - Auth: register, login, email verification, 2FA (TOTP).
  - Workspaces and membership, basic roles.
  - Filament admin shell.
  - Nuxt dashboard shell with an empty containers page.
  - Staging environment on 2 VPS.
- **Dependencies:** none.
- **Effort:** BE 4, FE 3, GO 2 (infrastructure bootstrap).
- **Infrastructure:**
  - Staging: 1 control VPS (4 vCPU / 8 GB), 1 edge VPS.
  - Managed Postgres or self-hosted, plus Redis.
- **Risks:** stack sprawl. Mitigation: a strict monorepo and conventions set up front.
- **Acceptance criteria:**
  - A user signs up, enables 2FA, creates a workspace and invites a member.
  - CI deploys to staging on merge.
  - The Filament admin lists users and workspaces.

## Phase 2: sGTM runtime MVP
- **Deliverables:**
  - **Container CRUD:**
    - Name, region (one region), GTM config string with format validation.
    - Container statuses `awaiting_config / provisioning / running / error`.
  - **Runtime and gateway:**
    - Nomad cluster with 3 servers and ≥ 2 clients.
    - `ProvisionContainerJob` submits a Nomad job running `gtm-cloud-image`, pinned by digest.
    - Gateway v0: Host routing from a Redis snapshot, reverse proxy, `/healthy`.
  - **Built-in URL:**
    - `https://{public_id}.{region}.trk.example.io` with a wildcard DNS-01 certificate.
    - Preview server on demand.
  - **Load test baseline (k6):** RPS and memory per sGTM container, to fix density numbers.
- **Dependencies:** Phase 1.
- **Effort:** GO 6, BE 4, FE 2.
- **Infrastructure:**
  - 3 small VPS as Nomad servers (they can share with control).
  - 2 edge VPS (8 vCPU / 16 GB).
  - Wildcard DNS for the region host on Cloudflare.
- **Risks:**
  - Google changes the sGTM image or its env contract. Mitigation: pin the digest and run a weekly canary.
  - Memory per container is higher than assumed. Mitigation: measure early and adjust plan pricing.
- **Acceptance criteria:**
  - Pasting a real GTM server config string brings the container to `running` in under 2 minutes.
  - A GA4 hit to the built-in URL appears in GTM Preview.
  - `/healthy` returns `ok`.
  - Killing a node reschedules the container in under 60 s.

## Phase 3: Custom domains and SSL automation
- **Deliverables:**
  - **Domain add flow:** validation and a record generator (CNAME to the region host; A/AAAA alternative). Stape behaviour VERIFIED in Document 3.
  - **Verification jobs:** multi-resolver checks, detection of Cloudflare proxying (the IP is in Cloudflare ranges), CAA check.
  - **Domain state machine** with *observed values* shown in the UI.
  - **Certificates:** certmagic on-demand TLS with an `ask` allow-list and Redis certificate storage; renewal metrics.
  - **Multiple domains per container**, gated by plan.
  - **Email notifications.**
- **Dependencies:** Phase 2 gateway.
- **Effort:** GO 4, BE 3, FE 2.
- **Infrastructure:** ACME account (Let's Encrypt production + staging). Watch the rate limit of 50 certificates per registered domain per week; it applies per customer apex, so it is rarely hit.
- **Risks:**
  - ACME rate limits during mass onboarding. Mitigation: test on LE staging first; set up a ZeroSSL fallback CA.
  - Customer DNS mistakes. Mitigation: show the exact error.
- **Acceptance criteria:**
  - Adding `track.<testdomain>` and creating the CNAME leads to `active` with a valid certificate in under 10 minutes after the DNS change, with no manual step.
  - A wrong target shows `dns_mismatch` with the observed value.
  - A proxied Cloudflare record shows `proxied_detected`.

## Phase 4: Metering, plans, billing
- **Deliverables:**
  - **Gateway counters** in Redis, rolled up hourly into `usage_daily`.
  - **Limit evaluator:** warn at 80% and 100%, grace, block at 110%. Free is soft-blocked, not destroyed (better than Stape's hard disable, Document 2 §9.7).
  - **Plans:** Free, Pro and Business seeded (pricing decision required; see Document 7).
  - **Payments:** Stripe Billing with Cashier (or Paddle as merchant of record for VAT), monthly and annual billing, customer portal, invoices, a payment link for clients.
  - **Auto-upgrade:** opt-in and off by default.
- **Dependencies:** Phases 2–3.
- **Effort:** BE 5, FE 3, GO 1.
- **Infrastructure:** Stripe account (or Paddle); tax settings.
- **Risks:**
  - Billing edge cases (proration, failed payments). Mitigation: use provider-native proration and dunning.
  - Counter loss on a node crash. Mitigation: flush every 5 s; accept ≤ 0.01% under-count.
- **Acceptance criteria:**
  - A test container on Free blocks at 110% of a lowered test limit and resumes after a test-mode upgrade.
  - Invoices are generated in Stripe test mode.
  - Usage matches the k6-generated counts within 0.1%.

## Phase 5: Observability
- **Deliverables:**
  - **Platform monitoring:** Prometheus, Grafana and Loki for ops.
  - **Customer data:** Vector feeding ClickHouse for customer logs and usage.
  - **Customer UI:**
    - Container health.
    - Usage charts (by client, by domain).
    - Incoming and outgoing logs with Stape-equivalent filters (date, status, event, client, URL, domain), JSON detail and CSV export.
  - **Alert rules** with email, Slack and webhook channels (a differentiator), plus default rules "no requests 1h" and "no purchase 24h".
  - **Status page.**
- **Dependencies:** Phases 2–4.
- **Effort:** GO 4, BE 4, FE 4.
- **Infrastructure:** 1 monitoring VPS (Prometheus, Grafana, Loki); ClickHouse on one 8 GB VPS (later a cluster).
- **Risks:**
  - Log volume cost. Mitigation: sampling on Free, TTL by plan.
  - PII leakage into logs. Mitigation: redaction at the gateway and Vector stages, plus tests.
- **Acceptance criteria:**
  - Every paid container has its logs searchable within 10 s of the request.
  - An alert fires within 5 minutes of a synthetic outage and reaches Slack.
  - A Grafana SLO dashboard is live.

## Phase 6: Power-Ups v1
- **Deliverables, all at the gateway:**
  - Custom Loader: first-party `gtm.js` / `gtag.js` proxying with path obfuscation.
  - GEO headers (MaxMind), User-Agent info, User ID.
  - Anonymizer (GA4).
  - Click ID Restorer.
  - Cookie Keeper.
  - Block by IP.
  - Bot detection v1: rules and IP reputation lists.
  - Per-container Power-Up config UI.
- **Dependencies:** Phase 2 gateway, Phase 4 plan gating.
- **Effort:** GO 7, BE 2, FE 3.
- **Infrastructure:** MaxMind licence (GeoLite2 is free, with attribution).
- **Risks:**
  - Ad-block lists target our loader paths. Mitigation: per-container random paths.
  - Legal and consent issues with cookie restoration. Mitigation: respect consent signals and document them.
- **Acceptance criteria:**
  - With uBlock Origin enabled, gtm.js loaded through the Custom Loader succeeds on a test site.
  - Headers are visible in GTM Preview's request headers.
  - Gateway p95 overhead stays below 5 ms with all Power-Ups on.

## Phase 7: Onboarding and integrations
- **Deliverables:**
  - **Setup Wizard:**
    - Site scan (CMS detection).
    - Choice of destinations.
    - Generation of web and server GTM JSON from our own templates, reusing the open-source stape-io templates where licence-compatible.
    - Default subdomain suggestion with obscure names.
  - **WordPress/WooCommerce plugin:** dataLayer e-commerce events, server URL injection, container API key.
  - **Integration guides with test procedures:** Meta CAPI (deduplication via event_id), GA4, Google Ads + Enhanced Conversions, TikTok, Snapchat, Pinterest, Microsoft UET, LinkedIn.
- **Dependencies:** Phases 2, 3 and 6 (Custom Loader).
- **Effort:** BE 4, FE 5, GO 1, plus 2 for the plugin.
- **Infrastructure:** wordpress.org plugin listing; test ad accounts **in sandbox or test-event mode only**.
- **Risks:**
  - Template licensing. Mitigation: legal review (Document 7).
  - Platform API changes. Mitigation: a version-pinned template registry.
- **Acceptance criteria:**
  - On a fresh WooCommerce store, the wizard plus plugin produce a working purchase event in GA4 DebugView and in Meta Test Events (test code), with browser and server events deduplicated.

## Phase 8: Teams, API, data features
- **Deliverables:**
  - **Workspace roles** (owner, admin, developer, billing, viewer), finer than Stape's "full rights".
  - **Audit log.**
  - **Public REST API v1:** API keys with at most 10 per workspace (Stape parity), OpenAPI docs, rate limits.
  - **Data Store:** Redis-backed KV with TTL and a REST API, plus sGTM templates.
  - **Utility Power-Ups:** Schedule, Request Delay (a delayed queue in Redis streams) and File Proxy.
  - **Agency features:** client workspaces, consolidated billing.
- **Dependencies:** Phases 4–5.
- **Effort:** BE 6, FE 3, GO 3.
- **Infrastructure:** Redis memory for the Data Store (cap by plan).
- **Risks:** API abuse. Mitigation: per-key rate limits and scopes.
- **Acceptance criteria:**
  - A CRUD round-trip through the API covers containers and domains.
  - A viewer role cannot change anything (tests).
  - Data Store reads from an sGTM tag in under 10 ms p95 in-region.

## Phase 9: Gateways product line and automatic DNS
- **Deliverables:**
  - **Meta CAPI Gateway:** a hosted Meta CAPIG image per gateway, or our own forwarder. Meta OAuth (business login), pixels billed per pixel.
  - **Optional Snapchat and TikTok gateways**, after their partner programmes are confirmed.
  - **Automatic DNS connect:** Entri integration, or direct OAuth with the Cloudflare API, Hostinger API and GoDaddy.
- **Dependencies:** Phases 3–5.
- **Effort:** GO 5, BE 4, FE 3.
- **Infrastructure:** Meta partner or tech-provider approval (UNKNOWN requirements; Document 7).
- **Risks:** partner approval timelines. Mitigation: start applications in Phase 5.
- **Acceptance criteria:**
  - A test pixel (test events) receives gateway events, with EMQ shown.
  - Automatic DNS creates the CNAME on a test Cloudflare zone, and the domain becomes active without manual steps.

## Phase 10: Multi-region, enterprise and scale
- **Deliverables:**
  - **Regions:** 2–4 more regions (EU, US-E, US-W, APAC); EU-only data residency mode.
  - **Global multi-zone:** GeoDNS or latency routing.
  - **Enterprise:**
    - Log export to S3, GCS and BigQuery.
    - SSO (WorkOS, SAML/OIDC).
    - Dedicated egress IP.
    - Private node pools.
    - Custom log retention.
  - **Hardening:** SOC 2 readiness work.
  - **Optional:** CMP partnership, AI assistant / MCP server.
- **Dependencies:** all previous phases.
- **Effort:** 18+ ew.
- **Infrastructure:** per-region Nomad clusters, a GeoDNS provider, a ClickHouse cluster.
- **Risks:**
  - Operational load. Mitigation: infrastructure as code, regional runbooks, an on-call rotation.
  - Cross-region data rules. Mitigation: region pinning per workspace.
- **Acceptance criteria:**
  - Region failover drill: traffic shifts in under 5 minutes.
  - An EU workspace never writes logs outside the EU (automated check).
  - SSO login works with Okta and Azure AD test tenants.

---

## Cross-phase acceptance gates
- **Security review** before beta (Phase 5) and before launch (Phase 7). This means code review and dependency audit, not intrusive testing of third parties.
- **Load test gate:** 2,000 RPS per edge node with p95 gateway overhead below 10 ms before launch.
- **Runbooks:** node loss, Redis failover, ACME outage, Postgres restore, before launch.
