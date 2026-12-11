# Document 3 — Domain Configuration Report (ironflue.com → Stape)

Status: **DNS change APPLIED 2026-12-10 12:12 UTC** (user approval "Yes, add it"). One record added; nothing else modified. **track.ironflue.com ACTIVE with a Let's Encrypt certificate since 12:39 UTC**, after a GTM server config was attached. See §7.

## 1. Original DNS snapshot (VERIFIED, 2026-12-10 ~10:55 UTC)

Source: Hostinger hPanel → Domains → ironflue.com → DNS / Nameservers → DNS records (account accessed via hPanel **Admin access** banner), cross-checked with public DNS (1.1.1.1 and the authoritative server lunar.dns-parking.com).

Nameservers: `lunar.dns-parking.com`, `solar.dns-parking.com` (Hostinger). SOA serial `2026121001`. DNSSEC: not inspected (tab exists, untouched).

| # | Type | Name | Priority | Content | TTL |
|---|---|---|---|---|---|
| 1 | CNAME | www | 0 | www.ironflue.com.cdn.hstgr.net | 300 |
| 2 | CNAME | autodiscover | 0 | autodiscover.outlook.com | 3600 |
| 3 | A | ftp | 0 | 72.61.234.14 | 1800 |
| 4 | ALIAS | @ | 0 | ironflue.com.cdn.hstgr.net | 300 |
| 5 | TXT | @ | 0 | "MS=ms82362502" | 3600 |
| 6 | TXT | @ | 0 | "v=spf1 include:spf.protection.outlook.com -all" | 3600 |
| 7 | MX | @ | 0 | ironflue-com.mail.protection.outlook.com | 3600 |

Observations:
- Apex `@` is an ALIAS to Hostinger CDN (`*.cdn.hstgr.net`), resolving to Hostinger Anycast A/AAAA (values rotate; e.g. 88.222.243.x / 91.108.106.x, 2a02:4780:…).
- Mail = Microsoft 365 (MX, SPF, autodiscover, MS verification TXT). No DKIM/DMARC records present.
- **No CAA record** → any public CA (Let's Encrypt / Google Trust Services used by Stape) may issue for subdomains.
- **No wildcard record** (probe `zz-wildcard-probe.ironflue.com` → no answer).
- `track.ironflue.com` → **NXDOMAIN** (Cloudflare DoH Status 3). No hosting subdomains defined (Subdomains tab: "No subdomains yet").

## 2. Conflict analysis
| Check | Result |
|---|---|
| Existing record named `track` (any type) | None |
| Wildcard `*` that would shadow/collide | None |
| CNAME-at-name rule (CNAME cannot coexist with other records at same name) | Safe — `track` has no records |
| CAA restricting certificate issuance | None |
| Hostinger hosting subdomain `track` | None |
| Effect on apex / www / mail | None — new record is at a distinct leaf name |

## 3. Stape's exact instructions (VERIFIED from Stape UI, container `uiofxatw`, domain status "Verifying")

Default (CNAME mode, CDN disabled) — **the one we propose to use**:

| Type | Host | Value |
|---|---|---|
| CNAME | track.ironflue.com | usw.stape.io |

Stape note: "TTL — keep it without changes, Proxy status should be OFF." Verification "can take up to 72 hours".

Alternative offered by Stape ("Use A records instead of CNAME records", NOT proposed):

| Type | Host | Value |
|---|---|---|
| A | track.ironflue.com | 104.198.8.50 |
| AAAA | track.ironflue.com | 2600:1901:0:7cd2:: |

(These equal the current resolution of `usw.stape.io` — a shared regional Google Cloud ingress.)

## 4. Proposed change (requires approval)

**Add exactly one record in Hostinger:**

| Type | Name (Hostinger field) | Target | TTL |
|---|---|---|---|
| CNAME | `track` | `usw.stape.io` | Hostinger default (14400) or 300 |

Purpose: points the tracking subdomain at Stape's US-West regional ingress; Stape matches the Host/SNI `track.ironflue.com` to container `uiofxatw`, verifies the CNAME, and issues a TLS certificate for it.

Not touched: apex ALIAS, www, MX, SPF/TXT, autodiscover, ftp, nameservers, DNSSEC.

## 5. Rollback
Delete the single `CNAME track → usw.stape.io` record in hPanel (DNS records → row actions → Delete), and remove `track.ironflue.com` from Stape container `uiofxatw` → Domains. The original zone in §1 is then restored exactly. Hostinger also keeps a "DNS history" tab.

## 6. Post-change verification plan
1. `track.ironflue.com CNAME` → `usw.stape.io` at authoritative NS and at 1.1.1.1 / 8.8.8.8.
2. Stape domain status: Verifying → Active (record each status/timestamp).
3. TLS: `openssl s_client -servername track.ironflue.com` → subject/SAN, issuer, validity dates, chain.
4. HTTP tests (GET `/`, unknown path, HTTP→HTTPS, `/data` with synthetic payload) — container has no GTM config yet ("Waiting for config"), so expected responses are documented as-is.
5. Confirm ironflue.com, www, and MX unchanged (re-run §1 queries).

## 7. Results

### 7.1 Change applied (VERIFIED)
- **When:** 2026-12-10 **12:12 UTC**.
- **What:** in hPanel → DNS records → Add Record, the fields were Type **CNAME**, Name **track**, Target **usw.stape.io**, TTL **14400** (Hostinger default, left unchanged as Stape advises). hPanel confirmed "DNS Record created successfully".
- **Zone after the change** (read back from hPanel): the 7 original records are identical to §1, plus `CNAME track → usw.stape.io 14400`. Nothing else changed. Note: the hPanel session is an **Admin access** session into the domain owner's account.

### 7.2 DNS propagation (VERIFIED, 12:12:33 UTC, under 1 minute after the change)
| Resolver | Answer |
|---|---|
| lunar.dns-parking.com (authoritative) | `track.ironflue.com CNAME usw.stape.io` |
| 1.1.1.1 | same |
| 8.8.8.8 | same |
| Cloudflare DoH (type A) | CNAME usw.stape.io (TTL 14400) → A 104.198.8.50 |
| Google DoH (type A) | CNAME usw.stape.io → A 104.198.8.50 |

SOA serial went from 2026121001 to 2026121002 (seen in an authority section).

### 7.3 Existing services unchanged (VERIFIED, 12:13 UTC)
| Check | Result |
|---|---|
| Apex A / AAAA | Hostinger CDN Anycast (147.79.69.x / 88.222.243.x; 2a02:4780:…). Values rotate exactly as before |
| `www` | CNAME www.ironflue.com.cdn.hstgr.net |
| MX | 0 ironflue-com.mail.protection.outlook.com |
| TXT | SPF and MS verification unchanged |
| autodiscover / ftp | unchanged |
| CAA | still none |
| Website | `https://ironflue.com/` → **200**; `https://www.ironflue.com/` → 301 (as before) |

### 7.4 Stape verification and TLS timeline
| Time (UTC) | Stape status | Certificate served for SNI track.ironflue.com | HTTP |
|---|---|---|---|
| 12:13 | Verifying ("Verifying…" next to the CNAME row) | `CN=TRAEFIK DEFAULT CERT` (self-signed, 1-year, SAN `*.traefik.default`) | All paths `404 page not found`, text/plain; strict TLS fails (curl exit 60) |
| 12:16 | Verifying | Traefik default (same for an unrelated SNI → shared Traefik ingress) | same |
| 12:19 | Verifying | Traefik default | same |
| 12:20 | Verifying | Traefik default | same |
| ~12:37 | GTM server container config (GTM-M7SCWQL3) saved in Stape; container badge "Waiting for config" → "Verifying" | Traefik default | built-in and custom: 404 |
| 12:38:28 | deploying | Traefik default | built-in 404, custom **502** (backend starting) |
| **12:39:03** | **Running**; domain badge cleared (active) | **Let's Encrypt `CN=YE1`** | built-in and custom `/healthy` → **200** |

**Result: verification was blocked only by the missing GTM config.** Once the config was saved, Stape deployed the container, verified the domain and issued the certificate in **under 2 minutes**. DNS had already been correct for 25 minutes before that.

### 7.6 TLS details (VERIFIED, 12:39 UTC)
- Subject `CN=track.ironflue.com`; SAN `DNS:track.ironflue.com` only (a per-domain certificate, not a wildcard).
- Issuer Let's Encrypt **YE1** (ECDSA intermediate). Chain: YE1 → ISRG Root YE → ISRG Root X2 → ISRG Root X1.
- Validity: notBefore 2026-12-10 11:40:08 GMT (Let's Encrypt backdates by 1 h), notAfter 2027-03-10 (90 days).
- Strict verification passes (`curl` ssl_verify_result 0), served over HTTP/1.1.

### 7.7 Endpoint behaviour with the config attached (server container not published)
| Request | Status | Body |
|---|---|---|
| `GET /healthy` | 200 `text/plain` | `ok` (headers include `Trace-Id`, `X-Robots-Tag: noindex, nofollow`) |
| `GET /` | 200 HTML (17 KB) | Stape-branded "Stape server container / Hello world!" page |
| `GET /data`, `POST /data`, `GET /g/collect`, unknown path | 400 HTML | "Invalid request — Stape server container: received the request, but could not process it" (no published client claims it) |
| `GET /gtm.js` | 404 HTML | Google-style 404 (no web container ID given) |
| `http://track.ironflue.com/healthy` (port 80) | 404 `text/plain` | **No HTTP→HTTPS redirect**; Traefik's default 404 |

### 7.8 Synthetic GA4 test after publishing (VERIFIED, 12:42–12:45 UTC)
GTM server container **Version 2, "Audit v1 - default GA4 client, no tags"**, was published at 12:42 UTC. It contains 0 tags, 0 triggers, 1 client (the default GA4 client) and 1 variable, so **nothing can be forwarded to any vendor**. All test hits used the fake measurement ID `G-SYNTHETIC0`, fake client IDs, a `synthetic-audit-test` user agent and no personal data.

| Request | Result |
|---|---|
| `GET /g/collect?v=2&tid=G-SYNTHETIC0&en=page_view…` | **200** on the first try (12:43:10, under 30 s after publishing) |
| Response cookie | `Set-Cookie: FPID=…; Max-Age=63072000; Domain=ironflue.com; Path=/; Secure; HttpOnly` (server-managed first-party GA client ID, 2 years, scoped to the **registrable domain**; no `SameSite` attribute) |
| Response headers | `Trace-Id`, `X-Robots-Tag: noindex, nofollow`; empty body |
| `POST /g/collect` (batched, 2 events) | **200** |
| Built-in URL `uiofxatw.usw.stape.io/g/collect` | **200** (same container behind both hostnames) |
| `POST /data` | 400 (no Data Client in this container; the Stape wizard template adds one) |
| `OPTIONS /g/collect` (CORS preflight) | 400, no CORS headers (GA4 browsers send beacon / no-cors, so this does not break gtag) |

Stape's usage counter still read "0 (0%) of 10,000" about 2 minutes after these 200 responses and about 20 earlier requests, so **usage is not real-time** (INFERRED: periodic aggregation). Either 400s and `/healthy` do not count, or the counter lags (Document 7 A5).

Interpretation (confirmed by the rows below): Stape does not finish verification while the container is "Waiting for config", even when DNS is correct.

### 7.5 Rollback status
Not needed; nothing is broken. **User decision (2026-12-10): keep the record and the Stape domain in place.** To roll back, delete the single `track` CNAME in hPanel and remove the domain from Stape.
