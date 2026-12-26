# Visitor country, and pause / resume / change region: design

Date: 2026-12-26. Source: the owner's brief of the same day.

## What was found first

**The gateway never sees the visitor's address in production.** Traefik (host network) passes TLS for
tracking hosts through to the gateway as plain TCP, on two paths: built-in hosts by a Docker label router to
the gateway's `trackr-edge` address, customer domains by the gateway's own `/traefik` output to
`127.0.0.1:18743`. Neither sends the PROXY protocol. The gateway therefore sees a Docker bridge address
(172.16.x.1) as the peer, and `SetXForwarded` sends that to server GTM as `X-Forwarded-For`. This explains
both symptoms in the brief: no country (nothing could compute one) and a private proxy address in event
data. It affects every container, not only preview. Verified on the server on 2026-12-26: Traefik 3.8.2, its
compose file, the gateway's `/traefik` output and the network addresses.

**There is no trusted edge signal.** Tracking DNS is "DNS only" (a Cloudflare-proxied record is a failure
state), and Traefik adds no HTTP headers because it does not terminate this TLS. All regions (global, eu,
usw, use) run on the same server behind the same gateway. So the country source is the same everywhere: a
local GeoIP database read by the gateway, fed with the real peer address once the proxy chain passes it on.

**Pause exists already, for admins.** `ContainerStatus::Paused`, the observer (tears the runtime down,
publishes the route), the gateway (503 `container_not_running`), reconcile and the admin pause/resume
endpoints are all there. Customers have no endpoint and no button.

**A region only changes addresses.** One Docker host runs every container. The region decides the built-in
host (`<id>.<region>.<base>`), the preview host, and the CNAME target of custom domains. Nothing changes
`region_id` after creation today, and plans do not restrict regions.

## Goals

1. An opt-in **Visitor country** setting per container, default off, that makes the gateway add
   `X-GEO-Country: <ISO 3166-1 alpha-2>` to requests sent to the container's tagging server.
2. The gateway learns the real visitor address through a trusted proxy chain, so the country (and the
   `X-Forwarded-For` server GTM already receives) is right.
3. **Pause** and **Resume** for customers, and **Change region** while paused, from the Containers page.

## Non-goals

- No plan gating of regions or of Visitor country (none exists; one function decides eligibility so it can
  be added).
- No second server or real multi-region runtime.
- No marketing copy for Visitor country until it is live (owner's rule: no claim the product does not do).
- City, region or coordinates headers.

## Anti-goals

- A raw visitor IP in any log, request log, Redis key or database row.
- A country header a caller can forge.
- A move that leaves two runtimes serving one container, or one that goes live without the customer's
  explicit Resume.
- A deploy step that can take tracking down with no quick way back.

## Approaches considered

**Country source**

- *Edge header* (CF-IPCountry or similar): not available, see above.
- *PROXY protocol + local MMDB in the gateway* (chosen): the only trustworthy source here. Works the same
  for Global and every region because they share the gateway.
- *Lookup in the API or a sidecar*: adds a network hop per request to the hot path.

**Passing the visitor address**

- *Traefik sends PROXY protocol v2; the gateway accepts it only from listed peers* (chosen).
- *Traefik terminates TLS and adds X-Forwarded-For*: would move certificate handling for customer domains
  out of the gateway; a redesign.

**Traefik configuration**

Traefik 3.5.2+ configures PROXY protocol on a TCP `serversTransport`. Its docs describe defining one in the
file/HTTP provider, not by Docker labels, and do not document cross-provider references from labels. So the
built-in hosts' router moves from Docker labels into the gateway's `/traefik` output, where the transport
and the service live side by side (chosen). Keeping the label router would need an undocumented
`@http` reference.

**Region move**

- *Switch addresses in one transaction after a destination check, container stays paused* (chosen).
- *Run old and new side by side and cut over*: two runtimes for one container, against an anti-goal, and
  pointless on one host.

## Part 1: Visitor country

### Gateway

Environment:

| Variable | Meaning |
|---|---|
| `GW_TRUSTED_PROXIES` | Comma-separated IPs/CIDRs allowed to send a PROXY protocol header. Empty: no PROXY support (today's behaviour). |
| `GW_TRAEFIK_PROXY_PROTOCOL` | `1`: the `/traefik` output defines TCP serversTransport `trackr-proxy` (`proxyProtocol.version = 2`) and the service uses it. |
| `GW_TRAEFIK_STATIC_RULE` | A Traefik TCP rule (must start with `HostSNI`) emitted as router `trackr-static` to the same service. Replaces the Docker label router for built-in hosts. |
| `GW_GEOIP_DB` | Path of an MMDB country database (GeoLite2-Country or DB-IP country lite; field `country.iso_code`). Empty or unreadable: no lookups. |

- Both listeners (`GW_LISTEN`, `GW_TLS_LISTEN`) are wrapped when `GW_TRUSTED_PROXIES` is set. From a trusted
  peer a PROXY v1/v2 header is optional and, when present, its source address becomes the connection's
  remote address. From any other peer a PROXY header ends the connection; a connection without one is
  served as today. The header must arrive within 5 s.
- A PROXY header refused from a private or loopback peer is logged once per peer address (that address is
  infrastructure, so it may be logged; it is how a wrong `GW_TRUSTED_PROXIES` is found). A public peer's
  address is never logged.
- `internal/geo`: opens the MMDB, answers `Country(netip.Addr) string` ("" when unknown: no record, private
  or invalid address, no database, a value that is not two letters A-Z). Re-reads the file when its
  modification time changes (checked every 10 minutes); a failed re-read keeps the old data and logs once.
- Route field `geo_country` (bool, default false). Schema stays 2: old gateways ignore the field.
- Handler, tagging routes only: always remove the caller's `X-GEO-Country`; when the route has
  `geo_country` and the lookup gives a code, set `X-GEO-Country` to it. Unknown country or failed lookup:
  the request is forwarded without the header. Preview routes are untouched (their caller is the tagging
  server, which relays the visitor's request).
- Nothing else about the request changes: query, body, cookies and consent parameters pass as before.
- The request log line, the request log entry and the usage/event counters still hold no address.

### API

- `containers.visitor_country` boolean, default false.
- `config('platform.visitor_country')` from `PLATFORM_VISITOR_COUNTRY` (default false): whether this
  installation's gateway has a country database. Off: the setting cannot be turned on.
- `PUT /api/v1/containers/{container}/visitor-country` `{ "enabled": bool }`: policy `update`,
  `not_suspended`; 422 on `enabled: true` while unavailable; audit `container.visitor_country_enabled` /
  `container.visitor_country_disabled`; publishes the container's routes; returns the container.
- Routes for tagging hosts (built-in and custom) carry `geo_country`; preview routes do not.
- Container resource: `visitor_country` (bool), `visitor_country_available` (bool).

### Dashboard

A "Visitor country" card in the container page's side column: a switch, one sentence on what it adds, and
that the country comes from the visitor's IP on our gateway and the IP is not stored. Unavailable: the
switch is disabled and the card says the setting is not available yet. Only infra roles can change it.

### Deploy and the country database (owner's decision)

The database's source is a licensing choice: MaxMind GeoLite2 needs an account and licence key; DB-IP
country lite needs none but requires a visible attribution link. The gateway reads either. Compose mounts a
`trackr-geoip` volume at `/geoip`.

Rollout, each step reversible:

1. Deploy API and gateway with `GW_TRUSTED_PROXIES` set (no change yet: nothing sends a header).
2. Set `GW_TRAEFIK_STATIC_RULE` and `GW_TRAEFIK_PROXY_PROTOCOL=1`, restart the gateway, check a built-in
   host and a custom domain answer `/healthy`; a refused header shows in the gateway log with the peer to
   add. Unset to go back.
3. Remove the Docker label router (compose change in this work), `up -d` the gateway.
4. Put the database in the volume, set `GW_GEOIP_DB` and `PLATFORM_VISITOR_COUNTRY=true`.
5. Turn the setting on for a test container and read `X-GEO-Country` in server GTM Preview.

## Part 2: Pause, resume, change region

### Rules

| Action | Allowed when | Result |
|---|---|---|
| Pause | running, provisioning, error | paused; runtime removed (existing observer). Already paused: 200, nothing done. |
| Resume | paused, no move in flight, no domain still waiting on the move's DNS change | provisioning (or awaiting_config without a config). Already provisioning/running: 200, nothing done. |
| Change region | paused, no move in flight, destination active, eligible and different | a move starts; the container stays paused throughout and after. |

`disabled` is an admin's state: customers get 409 for all three. All three: policy `update` (owner, admin,
developer), `not_suspended`, an audit entry, and a row lock so concurrent requests are serialised.

### Moves

Table `container_moves`: `id`, `container_id`, `from_region_id`, `to_region_id`, `status`
(`queued`, `checking`, `switching`, `awaiting_dns`, `completed`, `failed`), `error`, `requested_by`,
`closed_at`, timestamps. The container's *open* move is its latest with `closed_at` null. `completed` closes
itself; a `failed` move is closed by the next move or a resume.

`MoveContainerRegionJob` (unique per container, queue `provision`):

1. `checking`: destination still active and eligible; the new built-in and preview hosts are free; when the
   container has a config, `ContainerProvisioner::checkDestination()` boots a temporary runtime with the
   destination's settings, waits for health and removes it (simulated driver: nothing to do). Failure:
   `failed` with a scrubbed reason; nothing was changed; the customer can retry or resume where it was.
2. `switching`, one transaction with the row locked, only if the container is still paused: `region_id`;
   the built-in domain's host and target; every custom domain's `expected_target`; a custom domain whose
   required DNS record differs between the regions restarts its checks (`pending_dns`), one whose record
   is the same stays active. After commit: old built-in and preview hosts are forgotten, new routes
   published (state paused).
3. `awaiting_dns` if any custom domain restarted its checks, else `completed`. The existing domain flow
   verifies DNS, then the certificate over HTTPS, and marks it active; when none is left waiting, the move
   completes.

A domain "needs a DNS change" when its record type is CNAME and the regions' ingress hosts differ, or its
type is A and the regions' IPv4 differ (or the destination has none, in which case it becomes CNAME).

Stuck moves: a move left in `queued`/`checking`/`switching` for 15 minutes counts as failed (the job's
`failed()` hook also marks it). Retrying is starting the move again.

Related fixes, needed for "exactly one runtime after resume":

- `DeprovisionContainerJob` skips removal when the container exists and is no longer paused/disabled (a
  retry after a resume must not remove the new runtime).
- `SimulatedProvisioner` sets running only from provisioning.

### API

- `POST /api/v1/containers/{container}/pause` → 200 container.
- `POST /api/v1/containers/{container}/resume` → 200 container; 409 `invalid_transition`,
  `move_in_progress`, `dns_pending`.
- `GET /api/v1/containers/{container}/region-options` → destinations with the new built-in host and, per
  custom domain, whether DNS changes and the exact record.
- `POST /api/v1/containers/{container}/region` `{ "region": code }` → 202 container; 409 `not_paused`,
  `move_in_progress`; 422 for an unknown, inactive, ineligible or current region.
- Container resource: `move` (open move or null: status, from, to, error, pending domains with their
  records), `can_resume`, `resume_blocked` (`null`, `move_in_progress`, `dns_pending`).
- Audit: `container.paused`, `container.resumed`, `container.region_change_started`,
  `container.region_changed`, `container.region_change_failed`.

### Containers page

- An Actions column at the right of each row: a visible **Pause** (running, provisioning, error) or
  **Resume** (paused) button, and a three-dot menu with **View details**, **Settings** and
  **Change region**. Members who cannot manage infrastructure get the menu with View details only.
- Pause asks first: tracking delivery stops while the container is paused.
- Change region is enabled only while paused with no move in flight; otherwise it says why. Its dialog
  lists eligible destinations, the new built-in address, and each custom domain's DNS change with the
  exact record, before the move starts.
- The row shows the move's progress and its error with a Retry; while DNS is pending it names the domain
  and links to the container page, where the domain panel shows the record and the check; Resume is
  disabled with the reason until then.
- A button is disabled from click until the server answers. The list reloads after each confirmed action
  and polls while a container is provisioning or moving, so the row status and the stat cards follow.
- The container name stays a link to its details. The menu works by keyboard (Enter/Space, arrows, Home,
  End, Escape returns focus) and the row's controls are reachable on a phone.
- "It can't be changed later" on the new-container page becomes "You can change it later while the
  container is paused."

## Left to the builder

Class and component names, where helpers live, test names, the exact wording of messages not quoted here.

## Verification that needs production

The PROXY rollout, the country header in server GTM Preview, and a real move with a real custom domain
(DNS + HTTPS) can only be confirmed on the live server after deploy.

## As built (2026-12-27): where the build differs from the text above

- The region dialog shows no location: every region runs in one data centre, so it shows the region's name and says so. The same goes for the new-container page and the container page header.
- The dialog also shows the current built-in address and says it stops working once the move is done (the gateway answers 421 for it), and what to update before resuming.
- `domains.container_move_id` (nullable) marks the domains a move is waiting on. `move.pending_domains` lists them whatever the open move's status.
- A new move may be started while an earlier one is `awaiting_dns` (the way back for a customer who cannot change DNS). It takes over the waiting domains.
- A domain waiting on a move becomes active only after a successful TLS handshake at the gateway, not on a stored certificate record.
- Resume applies the unverified-email rule of the config save. Admin resume is refused while a move is in flight, and may override a pending DNS change.
- `POST containers/{container}/region` is limited to 6 requests a minute per user.
- The config save locks the row, so it cannot undo a pause that lands at the same moment.
- A failed deploy job no longer overwrites a pause or marks a deleted container as an error.
- Country database: the owner chose DB-IP "IP to Country Lite" on 2026-12-27 (CC BY 4.0, monthly, `country.iso_code`). Its attribution link shows in the Visitor country card once the setting is available.
- Rollout: the rollback compose file is taken from git (`6da35d2`), and Traefik's log is checked for the new router before the label router is removed. See "Visitor country rollout" in `docs/HANDOVER.md`.
- Server values read on 2026-12-27: Docker network gateways `trackr-edge` 172.16.2.1, `trackr-private` 172.16.1.1, `trackr-runtime` 172.31.250.1 (candidates for `GW_TRUSTED_PROXIES`, to be confirmed by step 1's check); `GATEWAY_TLS_ADDRESS` is the public IP on port 443, so the HTTPS check goes through Traefik.

## Change of 2026-12-27: GEO headers, and one region

Decided by the owner on 2026-12-27. Nothing above was deployed, so names are changed in place rather than migrated.

### GEO headers (replaces "Visitor country")

The per-container setting becomes **GEO headers**, with the header names Stape's GEO Headers power-up uses, so GTM variables written for those keep working. Default off, on every plan (no plan gate).

Gateway, tagging routes only (preview routes stay untouched):

- Always remove every request header whose name starts with `X-GEO-` (any letter case) before forwarding.
- When the route has `geo_headers`:
  - `X-GEO-Ipaddress`: the visitor's address, only when it is a public address (not private, carrier-grade NAT 100.64.0.0/10, loopback, link-local, multicast or unspecified); an IPv4-mapped IPv6 address is written as IPv4.
  - `X-GEO-Country`: the two-letter code, when the lookup succeeds.
  - `X-GEO-Country-Name`: the database's English country name (`country.names.en`), with accents folded to plain ASCII letters (Côte d'Ivoire → Cote d'Ivoire); left out when the code is unknown, the name is missing, or anything outside printable ASCII remains.
- A caller's `X-GEO-*` trailers are removed too.
- The API publishes `geo_headers` for a container only while `platform.geo_headers` is on, so the platform switch (plus `gateway:sync`) turns the headers off everywhere.
- The privacy page carries the GEO headers sentence and the DB-IP link from 2026-12-27; it must be live before the switch is turned on.
- No region, city or postcode header yet (the country database has none). The lookup returns a struct so they can be added with a city database.
- The visitor's address still appears in no log line, request-log entry or Redis value. The header itself is the customer's opt-in.

Names (each replaces its "visitor country" counterpart everywhere):

| Thing | Name |
|---|---|
| Route field | `geo_headers` (bool) |
| Column | `containers.geo_headers` (bool, default false) |
| Config / env | `platform.geo_headers` / `PLATFORM_GEO_HEADERS` |
| Endpoint | `PUT /api/v1/containers/{container}/geo-headers` `{ "enabled": bool }` |
| Container resource | `geo_headers`, `geo_headers_available` |
| Audit actions | `container.geo_headers_enabled`, `container.geo_headers_disabled` |
| Dashboard card | "GEO headers", `data-testid="geo-headers"` |

Card text: what the three headers carry; that the names match Stape's GEO Headers; that a request whose country can't be determined is sent without the two country headers; that the country comes from the visitor's IP on our gateway and we do not store the IP; the DB-IP credit link when available.

### One region: Asia

The server is in Asia, not in Bangladesh (owner, 2026-12-27). The product has one region for new containers, named **Asia**, described as built for Bangladesh. Nothing may say containers are hosted in Bangladesh, that there are several regions, or that a region changes speed.

- Data: the `global` region keeps its code, ingress host and addresses (five live containers and three custom domains use them) and is renamed: name `Asia`, location `Asia`. `eu`, `usw` and `use` become `active = false`. Their rows, hosts and DNS names stay, so the three live containers and three custom domains there keep working.
- An inactive region cannot be chosen for a new container and is never a move destination (existing rules). The region resource gains `active`.
- New-container page: no region picker while there is one active region.
- Change region stays in the row menu only for a container whose region is inactive (the old Europe / US containers), and its only destination is Asia. Containers already in Asia have no Change region item.
- A container in an inactive region shows its region as "Europe (retired region)" in the row and on its page; containers in Asia show no region.
- Site and docs (English and Bangla): every mention of choosing a region, of several regions, the region map, and region rows in pricing/comparison tables is rewritten to the single region.
