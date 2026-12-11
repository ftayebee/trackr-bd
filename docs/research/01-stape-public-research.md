# Stape.io: public website and documentation research (competitive functional audit)

- **Date read:** 2026-12-10. All pages were read on this date with an automated page fetcher (no login, no forms submitted).
- **Method:** Marketing pages on stape.io, the Stape Helpdesk (`/helpdesk/documentation`, `/helpdesk/knowledgebase`), a few Stape blog/news posts, and one public Stape GitHub repo. A handful of facts come only from web-search result snippets; they are labelled **(search snippet, page not opened)**.
- **Citation format:** `[S#]` refers to the numbered list in section 11 (Sources). Each claim carries at least one source.
- **Rules applied:** No values invented. **UNKNOWN** means the value was not found in a public page. Quotes are kept under 15 words; everything else is paraphrased.
- **Fetch limitation:** Several Helpdesk "section" pages are index pages that only link to articles. Where possible the linked articles were opened. Screenshots, collapsed sections and JS-only widgets (for example, the pricing page's per-plan check marks) could not be read. Those gaps are marked UNKNOWN.

---

## 1. Product inventory

Status key: **DOCUMENTED** = confirmed in a Helpdesk documentation or knowledgebase article. **MARKETING-ONLY** = seen only on marketing, pricing or blog pages.

| # | Feature | Description | User benefit | Configuration requirements | Impl. complexity | Status |
|---|---|---|---|---|---|---|
| 1 | sGTM container hosting | Managed hosting for Google Tag Manager server containers. Create via dashboard, paste or auto-fetch the GTM Container Config, pick a server location and plan. Takes about 5 min to deploy; status "Running" [S13] | No GCP setup or maintenance [S2] | GTM server container; container name; Container Config (manual paste or "Automatically with Google Auth"); server location; plan; billing for paid plans [S13] | Low | DOCUMENTED |
| 2 | Free plan / free containers | Up to 5 free sGTM containers per account, plus 2 more for each paid sGTM subscription [S11]. Free tier: up to 10K requests [S3] | Free trial use and small sites | None (no credit card for Free [S3]) | Low | DOCUMENTED |
| 3 | Server locations (zones) | 15 "Stape Global" zones and 4 "Stape Europe" zones (see section 4) [S15] | Lower latency, region choice | Choose at creation. Cannot be changed later; a new container is needed [S16] | Low | DOCUMENTED |
| 4 | Global multi-zone | Routes each request to the nearest zone based on the visitor's IP [S15][S16] | Lower latency for global traffic | Business plan or higher. Pick "Global multi-zone" as the location when you create the container [S16] | Low | DOCUMENTED |
| 5 | EU hosting (Stape Europe) | Separate EU region account, run by Stape Europe (Estonia) on Scaleway. The Global region runs on Google Cloud [S91] | EU data-processing requirements | Location chosen at account sign-up. Cannot be changed for agency accounts [S65] | Low | DOCUMENTED |
| 6 | Custom domain (subdomain) | Tagging server on a subdomain via CNAME (default) or A/AAAA records. Automatic connection via Entri or manual DNS [S14][S20] | First-party cookies, ad-block resistance | DNS access. Avoid words like gtm/analytics/tracking in the subdomain [S14] | Med | DOCUMENTED |
| 7 | Default Stape domain | Every container has a built-in URL, e.g. `aaurzxtc.dgl.stape.io` [S20] | Works with no DNS changes | None | Low | DOCUMENTED |
| 8 | Stape Global CDN | Serves gtm.js/gtag.js from Cloudflare's network near the visitor. Available on all plans [S17] | Faster script loads | Toggle on at domain creation; CNAME records with proxy off [S17] | Low | DOCUMENTED |
| 9 | Own CDN | Routes the tagging subdomain through your own CDN (proxied CNAME) so its IP matches your site's [S18] | Longer Safari/Firefox cookie life (ITP) | You issue the SSL cert. Manual connection only. Cloudflare config rule, header transform and cache bypass [S18] | High | DOCUMENTED |
| 10 | Disabled CDN | Default: scripts served from the container's own server location [S19] | Simplest setup, easiest to trace | CNAME (or optional A records), proxy off [S19] | Low | DOCUMENTED |
| 11 | Same Origin | Tagging server served on a path of the main domain (e.g. `/metrics`) through a reverse proxy or CDN. Guides for Cloudflare, Nginx, Apache, Fastly, CloudFront, Azure Front Door, Vercel, Netlify, Deno Deploy, Caddy [S82][S108] | Longest cookie lifetime, best ad-block resistance [S20] | Reverse proxy rule; path set in Custom Loader; `server_container_url` must match the page hostname and path [S82] | High | DOCUMENTED |
| 12 | Multi-Domains power-up | Several custom domains on one container [S33] | One container for several sites | Business plan or higher: 20 domains (Business), 50 (Enterprise), custom [S33] | Med | DOCUMENTED |
| 13 | Custom Loader | Loads GTM/GA4 through your domain/path with an encoded URL. Optional "Enhanced ad blocker protection". CMS apps or JS snippet [S26] | Ad-block resistance; needed by Requests Analytics [S25] | Free plan or higher. Custom domain or same-origin path [S26] | Low–Med | DOCUMENTED |
| 14 | Cookie Keeper | Master ID cookie. Restores expired or missing marketing cookies (GA, Google Ads, Meta, TikTok, etc.) [S27] | Survives ITP 7-day cookie caps | Pro or higher (standard cookies). Business or higher (custom cookies) [S27] | Med | DOCUMENTED |
| 15 | Anonymizer | Masks or removes IP, client ID, system info, UA, campaign params for GA4 [S28] | Privacy and compliance | Free plan or higher. GA4 only, per the docs [S28] | Low | DOCUMENTED |
| 16 | Bot Detection | Scores requests 0–100. Adds `X-Device-Bot` / `X-Device-Bot-Score` headers. Optional block (403) above 75 [S29] | Cleaner analytics and ads data | Pro or higher. Request Header variable + trigger condition in sGTM [S29] | Low | DOCUMENTED |
| 17 | GEO Headers | Adds `X-GEO-*` country/region/city/IP/postal headers (MaxMind GeoLite2) [S30] | Geo enrichment without external API | Free plan or higher [S30] | Low | DOCUMENTED |
| 18 | User Agent Info | Adds `X-Device-*` headers (OS, browser, model, etc.) [S31] | Device enrichment | Free plan or higher [S31] | Low | DOCUMENTED |
| 19 | Request Delay | Delays processing via `/stape/delay/{minutes}/{path}`, 1–2000 minutes [S32] | Align with attribution windows | Business plan or higher [S32] | Med | DOCUMENTED |
| 20 | Schedule | Sends HTTP requests to an sGTM path hourly or daily [S47] | Built-in cron | Business plan or higher [S47] | Low | DOCUMENTED |
| 21 | Block Request by IP | Exclude up to 30 IP addresses [S41] | Filter internal traffic | Business plan or higher [S41] | Low | DOCUMENTED |
| 22 | Dedicated IP | Static outbound IP for allowlisting. Custom paid, via sales [S42] | IP-allowlisted APIs | Sales request. Plan and price UNKNOWN [S42] (pricing page lists it under Custom [S3]) | Low | DOCUMENTED |
| 23 | File Proxy | Serves external files through the sGTM subdomain, with a cache max-age [S44] | Ad-block resistance for third-party scripts | Business plan or higher [S44] | Low | DOCUMENTED |
| 24 | XML to JSON | Converts XML webhook payloads to JSON [S45] | Webhook ingestion without code | Business plan or higher [S45] | Low | DOCUMENTED |
| 25 | User ID power-up | Hashed `X-Stape-User-Id` header from IP, UA, hostname, TLS signals [S39] | Cookieless identifier | Free plan or higher [S39] | Low | DOCUMENTED |
| 26 | Click ID Restorer | Restores GCLID/MSCLKID stripped by Safari/Brave private mode, plus custom params [S37] | Better ad attribution | Free plan or higher. Final URL suffix backup param. Custom-param count by plan: 5/10/20/25 [S37] | Med | DOCUMENTED |
| 27 | AI Traffic Detection | `X-User-AI` / `X-User-AI-Name` headers for LLM-originated visits [S36] | Measure AI referrals | Pro or higher [S36] | Low | DOCUMENTED |
| 28 | Ad Blocker Info | `X-User-Adblocker` header [S43] | Measure ad-block share | Pro or higher. Requires Custom Loader [S43] | Low | DOCUMENTED |
| 29 | sGTM Preview Header Config | Shows non-web requests (webhooks, apps, APIs) in the sGTM debugger via `X-Gtm-Server-Preview` [S38] | Debug server-to-server flows | Free plan or higher [S38] | Low | DOCUMENTED |
| 30 | Google Service Account | Upload a GCP service-account JSON key for BigQuery/Firestore access [S40] | Read/write GCP data from sGTM | Free plan or higher [S40] | Med | DOCUMENTED |
| 31 | Open Container for Bot Index | Lifts the default crawler block on the container [S46] | Lets search bots access the container | Free plan or higher [S46] | Low | DOCUMENTED |
| 32 | Enricher | Stores user data (cookies and/or Data Store) and enriches later events [S35] | Better match rates for returning users | Pro or higher [S35] | Med | DOCUMENTED |
| 33 | POAS Data Feed | Uploads a margin feed and sends profit instead of revenue via a Store Margin Lookup variable [S34] | Profit-based bidding | Pro or higher [S34] | Med | DOCUMENTED |
| 34 | Data Store ("Stape Store") | Built-in NoSQL JSON store. Collections with TTL, max 1MB per document. CSV import, REST API, GTM templates [S49] | Lookups and persistence inside sGTM | Pro or higher. Activate in the Data Store tab [S49] | Med | DOCUMENTED |
| 35 | Logs | Incoming and outgoing request logs with filters, JSON detail and CSV download. Retention 3 days (Pro) and 10 days (Business/Enterprise) [S22] | Debugging | Paid plans only. Outgoing logging is a toggle [S22] | Low | DOCUMENTED |
| 36 | Log export to S3/GCS | Real-time export to AWS S3, GCP bucket or S3-compatible storage (not Cloudflare R2). BigQuery guides [S22][S110] | Long-term retention and BI | Enterprise or higher [S22] | Med | DOCUMENTED |
| 37 | Monitoring & alerts | Rule-based alerts on incoming/outgoing logs, email only (up to 10 addresses). Success-rate dashboard [S23][S24] | Detects tracking breakages | Business or higher. Alert limits 5/10/20 [S23] | Low | DOCUMENTED |
| 38 | Requests Analytics | Recovered-request share (ad blockers, ITP), requests by client, bots, consent (`gcs`), browser [S25] | Proves the value of server-side tracking | Custom Loader strongly recommended [S25]. Listed in Free on the pricing page [S3] | Low | DOCUMENTED |
| 39 | Usage statistics & forecast | Usage by client type (Data Client, GA4, GTM preview, JS libraries, Stape, Other). Forecast email before reaching 100% [S52] | Avoid overages | Forecast needs at least 7 days of traffic [S52] | Low | DOCUMENTED |
| 40 | Auto-upgrade | Moves the subscription up one tier when the limit is exceeded, to avoid a pause [S10][S53][S104] | No data loss on traffic spikes | Toggle per container/Signals Gateway; saved card [S104] | Low | DOCUMENTED |
| 41 | Connections (OAuth) | Sign-in connections where Stape manages OAuth tokens: Google Data Manager API, Google Sheets, Meta, Microsoft Advertising, Google Ads (deprecated) [S50] | No app or token management | Pro or higher [S50] | Low | DOCUMENTED |
| 42 | CMS apps | WordPress, Shopify, Magento 2, BigCommerce, Wix, PrestaShop, Salla, Shopware, Odoo, Drupal, Nuvemshop, Squarespace [S9] | One-click data layer and sGTM integration | App install + container API key [S51] | Low | DOCUMENTED |
| 43 | CRM apps | Salesforce, Pipedrive, Zoho, HighLevel, HubSpot, Klaviyo, Odoo CRM, ActiveCampaign [S9]. Send lead-status conversions (e.g. to Meta) [S5] | Offline/lead conversion tracking | Container API key / webhook [S51] | Med | DOCUMENTED |
| 44 | Stape CMP | Consent banner with TCF, Google Consent Mode v2, regional rules. Deployed via Custom Loader. Each script load counts as 1 request [S97] | Consent compliance | Available to all users [S97] | Med | DOCUMENTED |
| 45 | Setup Wizard | Generates pre-filled web and server GTM setups for ~11 ad/analytics platforms after a site scan [S7][S113] | Faster setup | GTM container permissions [S113] | Low | DOCUMENTED |
| 46 | Website Tracking Checker | Free URL-only scan with a 0–100 tracking score and recommendations [S6] | Lead-gen / audit | URL only [S6] | Low | DOCUMENTED (toolkit doc exists [S9]); details from marketing page |
| 47 | Stape API | REST API v2 (Global and EU). Accounts, containers, domains, power-ups, logs, stats, gateways, partners [S54][S55] | Automation for agencies | Account API key [S55] | Med | DOCUMENTED |
| 48 | SDKs | PHP, Node.js, Android, iOS [S56] | Server/app event sending | UNKNOWN details | Med | DOCUMENTED (index only) |
| 49 | MCP servers | Stape MCP (container management), plus GTM, GA4, Google Ads MCP guides [S98][S115] | AI-assistant automation | API key (same key per [S54]) | Med | DOCUMENTED |
| 50 | AI Agent (beta) | In-app agent for Stape, GTM, GA4, Google Ads, Meta. 100 messages/month. Not available for EU accounts [S99] | Assisted setup and audits | Billing info + at least 1 product [S99] | Low | DOCUMENTED |
| 51 | Agency account | Manage client sub-accounts. Consolidated invoicing. `X-ACCOUNT-ID` API header. Team members [S65] | Multi-client operations | Client approves access [S65] | Low | DOCUMENTED |
| 52 | Partner program | From 5 paid products or $50 monthly referral value. Up to 40% lifetime recurring commission [S65] | Revenue share | Apply from agency account [S65] | Low | DOCUMENTED |
| 53 | Account sharing / 2FA | Share access to containers and gateways; 2FA [S66]. Role levels UNKNOWN | Team collaboration | Account settings [S66] | Low | DOCUMENTED |
| 54 | SSO | WorkOS-powered SAML/OIDC (28 providers). Paid feature on request. Not available for generic email domains [S67] | Enterprise identity | Request via Security tab [S67] | Med | DOCUMENTED |
| 55 | Meta CAPI Gateway | Hosted Meta CAPIG. Pixel events forwarded server-side [S57][S58] | No-sGTM Meta CAPI | Meta login or Business ID + Dataset ID + access token [S58] | Low | DOCUMENTED |
| 56 | Stape Gateway (GA4 + Google Ads) | Proxies GA4/Ads requests via a custom domain to Google's first-party host [S59][S60] | Simple Google first-party tagging | Web GTM ID, custom domain, Custom Loader (mandatory) [S60] | Low | DOCUMENTED |
| 57 | Snapchat CAPI Gateway | Hosted Snap CAPIG [S93] | No-sGTM Snap CAPI | Connect Snap Pixels [S93] | Low | DOCUMENTED |
| 58 | TikTok Events API Gateway | Hosted TikTok gateway. Billed per pixel [S64][S101] | No-sGTM TikTok Events API | Details: section 8 | Low | DOCUMENTED (overview thin) |
| 59 | Meta Signals Gateway | Pipelines from pixel, file upload, CRM, SDK to Meta, BigQuery, custom destinations. Event-based pricing [S61][S95] | Multi-source first-party routing | Pipeline config [S61] | Med | DOCUMENTED |
| 60 | LinkedIn-sponsored container | Free container for eligible LinkedIn advertisers, created from Campaign Manager. 1 per ad account, up to 3 domains, up to about 190M requests/month [S76] | Free LinkedIn CAPI hosting | LinkedIn eligibility [S76] | Low | DOCUMENTED |
| 61 | Chrome extension (Stape GTM Helper) | Colour-codes tags, formats JSON, shows consent in Preview [S96] | Faster debugging | Free [S96] | Low | DOCUMENTED |
| 62 | Stape Care / Tracking Care | Paid setup, monitoring and maintenance service via quote [S103][S100] | Done-for-you | Quote request [S103] | n/a | DOCUMENTED |
| 63 | Private cluster, custom DPA/SSA, BAA (HIPAA), custom log retention | Custom plan options [S3][S2] | Regulated industries | Sales | n/a | MARKETING-ONLY |
| 64 | Compliance badges (ISO 27001:2022, SOC 2, HIPAA, GDPR, CCPA, DORA) | Badges and JSON-LD on marketing pages [S1][S2] | Procurement | n/a | n/a | MARKETING-ONLY |
| 65 | Autoscaling | "we autoscale servers and add more CPU or memory" on traffic spikes [S88][S90]. Pro = 3 cloud servers, Business = 5 [S89] | Handles spikes | None | n/a | DOCUMENTED (server counts, KB); mechanics MARKETING-ONLY |
| 66 | 150+ integrations / outcome claims (+30% ROAS, +40% conversions) | Marketing claims [S1] | n/a | n/a | n/a | MARKETING-ONLY |
| 67 | Account Manager | For sGTM Enterprise plan or higher [S103][S3] | Named contact | Enterprise plan | n/a | DOCUMENTED |

---

## 2. Pricing plans (as published, read 2026-12-10)

### 2a. sGTM hosting, from https://stape.io/price [S3]

The page shows a toggle labelled "Annual 20% off". Each paid plan shows a lower price labelled "Per month, billed annually" next to a crossed-out higher price. The page does not explicitly label the crossed-out price as the monthly-billing price; that reading is an inference. Yearly totals are **not shown** on the English page. (A localized snapshot showed "$200 yearly" for Pro and "$1000 yearly" for Business **(search snippet, page not opened)**.)

| Plan | Price (per month, billed annually) | Crossed-out price (likely monthly billing) | Request limit / month | Custom domains | Log retention | Power-ups / features listed on card | Other limits |
|---|---|---|---|---|---|---|---|
| Free | $0 | n/a | Up to 10K | Not stated on the pricing page. Docs: default is 1 tagging server URL per container without Multi-Domains [S33] | None. Logs are paid-only [S22] | Custom Loader, Requests Analytics, CMP, Setup Wizard, Global CDN, Anonymizer [S3] | Up to 5 free containers per account [S11]. Hitting the limit disables the container until upgrade, with no monthly reset [S53]. Support: "Contact our community" [S3]. SLA response 48h [S102] |
| Pro | $17 | $20 | Up to 500K | Not stated (Multi-Domains requires Business [S33]) | 3 days [S3][S22] | Everything in Free + 3-day logs, Cookie Keeper (standard cookies), Bot Detection, Ad Blocker Info, Data Store, POAS Data Feed, Enricher [S3] | 3 cloud servers [S89]. Paused at 110% of limit with no grace period [S53]. Support: card says "Email & chat support 24/7", table says up to 3 business days [S3]. SLA response 24h [S102] |
| Business | $83 | $100 | Up to 5M | Up to 20 [S3][S33] | 10 days [S3][S22] | Everything in Pro + 10-day logs, Cookie Keeper (custom cookies), Multi-Domains, multi-zone infrastructure, Monitoring, File Proxy, Block Request by IP, Schedule Requests, Request Delay [S3] | 5 cloud servers [S89]. 5 alerts [S23]. One-time 30-day grace period on first overage [S53]. Support: up to 2 business days (pricing table) [S3]. SLA 12h [S102] |
| Enterprise | $167 | $200 | Up to 20M | Up to 50 [S3][S33] | Not stated on the pricing page. Docs: 10 days plus log export [S22] | Everything in Business + Account Manager, Export Logs to S3/GCS, call support [S3] | 10 alerts [S23]. 30-day grace period once [S53]. Support: up to 1 business day [S3]. SLA 8h [S102] |
| Custom | "Let's Talk" | n/a | Unlimited | By arrangement | Custom retention period | Everything in Enterprise + custom DPA, custom SSA, BAA for HIPAA, Dedicated IP, private cluster, SSO, custom scale [S3] | 20 alerts [S23]. Standard pause rules do not apply [S53]. Priority SLA; "2 hours of call session(s) per month" [S3] |

Notes:
- **Plus tiers:** Pro+, Business+ and Enterprise+ are named in the docs (log retention, alert limits [S22][S23]) and as "More in Pro+" style links on the pricing page [S3]. Their prices and request limits are **UNKNOWN** (not published on readable pages).
- **Number of containers or team members per plan:** UNKNOWN on the pricing page. Billing is per container [S64][S101].
- **When the limit is exceeded** [S53][S10][S104]:
  - Email warnings are sent as usage nears the limit. The thresholds are not stated.
  - Pause triggers at **110%** of the plan limit.
  - Free: the container is disabled until you upgrade.
  - Pro/Pro+: paused immediately.
  - Business and Enterprise (and their + tiers): one 30-day grace period per container on the first overage, then paused.
  - A pause lifts on upgrade (if usage fits the new limit) or at the next billing cycle.
  - Auto-upgrade (opt-in) moves the subscription up one tier and charges the card immediately. The counter is not reset and the renewal date stays the same.
- **Refunds:** monthly plans within 14 days of the latest charge; yearly plans within 60 days [S101].
- **Payment:** credit and debit cards [S101].

**Conflicts found between Stape pages:**
- Support response times: pricing table (3/2/1 business days) vs SLA (24h/12h/8h) [S3][S102].
- SSO: pricing page lists it under Custom [S3], while the KB says it is available on all plans as a paid request [S67].

### 2b. Dedicated Gateways, from https://stape.io/price-gateway [S62]

| Plan | Price (per month, billed annually) | Crossed-out price | Pixels | Events | Trial | Support |
|---|---|---|---|---|---|---|
| Pay as you go | $8 per Pixel | $10 | 1 included; additional Pixels $8 each | Up to 10M events/month per Pixel | 7-day free trial | Up to 2 business days |
| Unlimited (POWER) | $83 per 100 Pixels | $100 | Up to 100 | Up to 200M events/month per Pixel | 7-day free trial | Up to 1 business day |
| Custom | Sales | – | – | – | – | – |

- **Conflicts:**
  - The KB article on Meta CAPIG cost says Pay as you go is $10/month or $100/year per Pixel, and Unlimited is $100/month or $1,000/year for an **unlimited** number of Pixels [S63]. That differs from the "up to 100" on [S62].
  - The plan-tiers doc names gateway tiers "Ultimate" and "Unlimited" [S64]. The SLA lists "Ultimate" for Snapchat, TikTok and Stape Gateway [S102].
- **Pricing basis:** Stape Gateway is priced by domains; Meta, TikTok and Snapchat gateways by pixels [S101].
- Separate Snapchat, TikTok and Stape Gateway price points: **UNKNOWN**. They were not readable on [S62]. TikTok pay-as-you-go of $10/month or $100/year per Pixel, capped at 10M events, appears only in a **(search snippet, page not opened)** of a Stape page.

### 2c. Meta Signals Gateway, from https://stape.io/meta-signals-gateway [S95]

| Plan | Price | Events / month |
|---|---|---|
| Free | $0 | Up to 10K |
| Pro | $17/mo billed annually | Up to 1M |
| Business | $83/mo billed annually | Up to 10M |
| Enterprise | $167/mo billed annually | Up to 40M |
| Custom | Contact sales | Unlimited |

Signals Gateway is billed per workspace by events [S64].

---

## 3. Custom domain setup (documented workflow)

### 3.1 Options [S20][S14]
- **Default domain:** built-in Stape URL, e.g. `aaurzxtc.dgl.stape.io` [S20].
- **Subdomain:** e.g. `sst.example.com`, using a CNAME (or A/AAAA) record [S20].
- **Same origin:** a path on the main domain (e.g. `example.com/metrics`) routed through your CDN or web server [S20][S82].

### 3.2 Subdomain workflow [S14]

1. **Add the domain.** Container → **Domains (Tagging Server URLs)** → **+Add new**. Avoid terms like ad, gtm, stgm, tracking, analytics, metrics, stape, gtag.
2. **Choose a CDN option:**
   - Disabled (default). Scripts are served from the container's location.
   - **Stape Global CDN** (free on all plans).
   - **Own CDN**. Not compatible with the Entri automatic connection.
3. **Choose a connection method:**
   - **Automatically (via Entri):** one-time permission at the DNS provider; no manual records.
   - **Manually:** Stape displays the records. The records depend on the server location and the CDN choice [S14][S60].
4. **Add the records.**
   - **CNAME** is the default verification method.
   - **A and AAAA** records are optional, for cases where duplicate records must be avoided. The docs state that A/AAAA records are incompatible with an enabled CDN [S14].
   - Advanced options, including A records, appear only when the CDN is disabled [S33].
   - The A-record IP targets are **UNKNOWN**. They are shown only in the dashboard, and the collapsed doc sections could not be read [S19].
   - Shopify-managed domains cannot hold the A+AAAA pair, so leave "Use A records instead of CNAME record" unchecked **(search snippet, page not opened)** [S87].
5. **Verify.**
   - Click **Verify**. Status moves from "Verifying" to "Ready" (or "Verifying Error") [S14][S20].
   - Stated verification time varies by page: 2–3 h and up to 72 h [S14]; 30 min–2 h and up to 72 h [S17][S18][S19]; "within a few hours", up to 72 h [S85].
   - Stape emails the result [S14].
6. **Finish in GTM and on the site.**
   - Set the GTM server container's **Tagging server URL** to the subdomain.
   - Swap `googletagmanager.com` in the web snippet, or use the Custom Loader.
   - Test with `https://<domain>/healthy`, which should return "ok" [S14][S17][S19].

### 3.3 Record targets (as documented)

| Setup | Record type | Name / Host | Target / Value | Proxy (Cloudflare) | Source |
|---|---|---|---|---|---|
| Disabled CDN | CNAME (default); optional A/AAAA | Host value shown by Stape (prefix only, e.g. `data`, on providers that append the root) | Value shown by Stape. The example host given is `dgl.stape.io` [S20] | Off (DNS only) | [S19][S20] |
| Stape Global CDN | CNAME, one per record Stape provides | Host from dashboard | Value from dashboard (generated per domain) | Off (DNS only) | [S17] |
| Own CDN | CNAME, every record Stape provides | Host from dashboard | Value from dashboard | **On (proxied)**: "the CNAME record must be proxied" | [S18] |
| Stape Gateway | CNAME | Prefix only | "exact gateway target provided by Stape" | DNS only | [S60] |
| Meta CAPI Gateway | CNAME | Managed domain from the "Data routing → Optimize" step | Conversion API Gateway domain shown in Stape | DNS only | [S58] |

The docs never publish fixed targets. Stape generates them per container, location and CDN choice; the only example host is `dgl.stape.io` [S20].

### 3.4 SSL issuance
- Stape issues certificates itself, except with **Own CDN**. With Own CDN you must have an active certificate before Stape can verify the domain [S18][S85].
- CAs Stape uses: "digicert.com, letsencrypt.org, pki.goog, sectigo.com, ssl.com" [S86].
- If your domain has CAA records, you must allow the right CAs [S86]:
  - Without Stape CDN: `letsencrypt.org`.
  - With Stape CDN: all five CAs above.
  - "With Disabled CDN": `sectigo.com`.
  - This list was read directly from the page and differs from a search-engine snippet of the same page. The page itself is internally inconsistent between "without Stape CDN" and "Disabled CDN".
- CAA problems surface as an error in the Stape UI [S85].

### 3.5 Verification failure causes [S85][S60][S18]
- Missing, edited or extra records (stray AAAA records in particular).
- Cloudflare proxy on (unless using Own CDN).
- CAA records blocking Stape's CAs.
- No SSL certificate (Own CDN only).
- Host typo that duplicates the root domain.
- Container has no GTM configuration.
- Suggested check: the Google Admin Toolbox Dig tool.

### 3.6 Cloudflare guidance
- **Non-Own-CDN setups:** proxy off (DNS only) [S17][S19][S85].
- **Own CDN on Cloudflare** [S18]:
  1. Proxied CNAMEs.
  2. A Configuration Rule (Hostname contains the domain) setting SSL = **Full**.
  3. A Request Header Transform rule: set static header `X-From-Cdn` = `cf-stape`.
  4. A Cache Rule set to **Bypass cache**.
  - For `ERR_TOO_MANY_REDIRECTS`, remove redirect rules and use Full SSL.
- **Same origin on Cloudflare** [S83][S84]:
  1. A Worker that strips the path prefix (e.g. `/metrics`) and forwards to the tagging host. It sets headers `Host`, `X-From-Cdn: cf-stape` and `X-Stape-Host` (the original host).
  2. A Worker route ending in `*` (e.g. `example.com/metrics*`).
  3. A Configuration Rule where URI Path starts with `/metrics`, with SSL set to Full.
  - Disable Query String Sort and URL normalization; they break `sendPixelFromBrowser`.
  - Without Full SSL, proxying may fall back to a 301 redirect, which the docs call incorrect.
  - The 2025 news post also mentions a Request Header Transform rule [S84]. The current Worker guide sets the headers in code instead [S83].

### 3.7 "Own CDN / same origin" option
- **Own CDN:** gives the subdomain the same IP as the website, so Safari/Firefox treat its cookies as first-party. Available on all sGTM plans [S18].
- **Same origin:**
  - Do not select Own CDN; use Disabled CDN [S20].
  - Set the path in the Custom Loader power-up [S82].
  - `server_container_url` must be the exact page hostname plus the path, because Stape uses `location.origin` [S82].
  - Plan availability: UNKNOWN [S82].

### 3.8 Multiple domains
- The Multi-Domains power-up allows 20 domains (Business), 50 (Enterprise) or a custom number [S33].
- Each domain can use Global CDN or Own CDN [S33].
- In GTM Preview, a domain selector appears next to Preview. The first preview on a new domain takes about 1 minute [S33].
- Usage stats can be viewed per domain [S52].

---

## 4. Container regions & infrastructure

- **sGTM zones** [S15]. Server location cannot be changed after creation [S16].
  - *Stape Global (15):* SA West (Chile), JP Center (Japan), ME Center (Qatar), CA East (Canada), US Center (Iowa), US East (South Carolina), US West (Oregon), EU North (England), EU West (Belgium), EU Center (Germany), EU North (Finland), AP South (India), AU East (Australia), SA East (Brazil), AP East (Singapore).
  - *Stape Europe (4):* EU East (Poland), EU Center (France), EU North (Netherlands), EU South (Italy).
- **Global multi-zone:** IP-based nearest-zone routing across all Global zones. Business plan or higher. Failover behaviour UNKNOWN [S16].
- **Gateway zones:**
  - Meta CAPIG: Global = US, Belgium, Singapore, Japan, Brazil; Europe = Germany [S57].
  - Stape Gateway: Global = US Center (Iowa), SA East (Brazil), EU West (Belgium), AP East (Singapore); Europe = France [S59].
  - Snap CAPIG: Global = US, Germany; Europe = Germany [S93].
- **Cloud providers:**
  - "Global" hosting runs on Google Cloud, entity "Stape Global" [S91].
  - "EU" hosting runs on Scaleway, entity "Stape Europe, registered in Estonia" [S91][S90].
  - Global CDN runs on Cloudflare [S17].
- **Region per account:**
  - The API has separate Global (`api.app.stape.io`) and EU (`api.app.eu.stape.io`) environments; a key from one returns 400 in the other [S54].
  - An agency account's location cannot be changed [S65].
- **Redundancy / autoscaling:**
  - Pro containers run on 3 cloud servers, Business on 5 (per the KB) [S89].
  - Marketing says Stape autoscales CPU and memory on spikes [S88][S90]. No scaling limits are published.
- **Uptime / SLA** [S102]:
  - Availability target 99.95%; Service Level Threshold 99.5%; measured on Stape's Status Page.
  - Service credits: the SLA table says 10% per percentage point below threshold, while section 3.3 says 1% (internal conflict). Credits are capped at 50% of the monthly fee.
  - Scheduled downtime: at least 5 days' notice, at most 3 h, at night (Delaware time), no more than once a month.
- **Data residency / GDPR:**
  - EU hosting is positioned for "stricter EU data-processing requirements" [S91].
  - CDN options may process data in other regions, so check local regulations [S14][S17].
  - GDPR, ISO 27001, SOC 2, HIPAA, CCPA and DORA badges appear on marketing pages only [S1][S2].
  - A sub-processor list or DPA text was not found: **UNKNOWN**.

---

## 5. Power-ups (22 listed in the docs [S21])

| Power-up | One-line description | Min. plan | Source |
|---|---|---|---|
| Custom Loader | Loads GTM/GA4 via your domain/path with encoded URLs to beat ad blockers | Free | [S26] |
| Cookie Keeper | Restores expired marketing cookies from a master ID cookie (ITP) | Pro (standard cookies); Business (custom cookies) | [S27] |
| POAS Data Feed | Sends profit (margin feed) instead of revenue | Pro | [S34] |
| Anonymizer | Masks or removes IP, client ID, device and campaign data for GA4 | Free | [S28] |
| Enricher | Stores user data and enriches later events | Pro | [S35] |
| Multi-Domains | Multiple custom domains per container (20/50/custom) | Business | [S33] |
| AI Traffic Detection | Flags LLM-originated traffic via `X-User-AI` headers | Pro | [S36] |
| Click ID Restorer | Restores GCLID/MSCLKID and custom params stripped by private browsing | Free (more params on higher plans) | [S37] |
| sGTM Preview Header Config | Shows non-web requests in the sGTM debugger | Free | [S38] |
| User ID | Hashed stable `X-Stape-User-Id` header | Free | [S39] |
| Bot Detection | 0–100 bot score headers; optional 403 block above 75 | Pro | [S29] |
| Google Service Account | GCP service-account key for BigQuery/Firestore | Free | [S40] |
| Block Request by IP | Exclude up to 30 IPs | Business | [S41] |
| Dedicated IP | Static outbound IP (custom paid, via sales) | UNKNOWN (Custom on pricing page [S3]) | [S42] |
| GEO Headers | `X-GEO-*` location headers from MaxMind GeoLite2 | Free | [S30] |
| Ad Blocker Info | `X-User-Adblocker` header; needs Custom Loader | Pro | [S43] |
| User Agent Info | `X-Device-*` device/browser headers | Free | [S31] |
| File Proxy | Serves third-party files from your sGTM domain, with caching | Business | [S44] |
| XML to JSON | Converts XML webhooks to JSON | Business | [S45] |
| Open Container for Bot Index | Lets crawlers access the container | Free | [S46] |
| Schedule | Hourly or daily HTTP requests to an sGTM path | Business | [S47] |
| Request Delay | Delays requests 1–2000 min via a `/stape/delay/{min}/` prefix | Business | [S32] |

---

## 6. Monitoring, logs, alerts and retention

**Logs** [S22]
- **Incoming request logs** (no cookies or PII) and **outgoing request logs** (toggle "Outgoing request logging"). Each carries an HTTP status code. Status-code reference: [S110].
- **Filters:**
  - Incoming: date, status, label (Bot/AdBlock/ITP), event type, event name, client, URL, subdomain.
  - Outgoing: date, label, platform, event type, event name, URL, status.
  - Event-name search matches substrings, case-insensitive.
- **Detail views:** full JSON payload, plus links between associated incoming and outgoing logs. CSV download.
- **Retention:** Pro/Pro+ 3 days; Business/Business+ 10 days; Enterprise/Enterprise+ 10 days plus export; Custom "custom logs retention period" [S3]. No logs on the Free plan.
- **Export:** Enterprise or higher. Real-time to AWS S3, GCP bucket or S3-compatible storage (not Cloudflare R2). BigQuery connection guides [S22][S110].
- **Tag-level logging:** "Logs Settings" inside Stape tag templates, e.g. Pinterest and Meta [S73][S68]. A Logger tag can write to Console, Data Store or BigQuery [S96].

**Monitoring & alerts** [S23][S24]
- Business plan or higher. Activating it enables outgoing logs.
- **Alert limits:** Business 5; Enterprise 10; Custom 20.
- **Alert fields:** name, log type (incoming/outgoing), domain, period, conditions (Platform / Event / Status code, combined with AND), and a threshold (count higher/lower than N).
- **Pre-made alerts** on containers created after 3 Aug 2026 (disabled by default): "No requests received in 1h" (fewer than 10 GA4 requests) and "No purchases in 24h" (1 or fewer).
- **Notifications:** email only, up to 10 addresses. Sent once per incident until it is resolved. Slack and webhook channels are **not documented**.
- **Dashboard:** outgoing requests by platform and event type, showing sent, failed and success rate (2xx), colour-coded.

**Requests Analytics** [S25]
- Recovered requests (ad blockers and ITP), requests by client, bot requests, consent split (`gcs`), and by browser.
- Requires Custom Loader for the full data.

**Usage statistics** [S52]
- Breakdown by client type and per domain.
- Forecast weighted 60% current cycle, 30% previous month, 10% the month before. Needs at least 7 days of traffic.
- Email alert when the forecast reaches 100%.

**Status page**
- The SLA references a Status Page [S102]. Its URL was not confirmed on a fetched Stape page: UNKNOWN.

---

## 7. Integrations

| Integration | Config location | Required credentials | Required identifiers | Required event fields | Auth method | Forwarding method | Dedup method | Testing process |
|---|---|---|---|---|---|---|---|---|
| **Meta Conversions API** (sGTM tag "Facebook Conversions API from Stape" [S68]) | sGTM container; template from the Gallery or GitHub `stape-io/facebook-tag` | Pixel ID (Events Manager → Data Sources); CAPI access token. Optional multiple Pixel IDs/tokens, one per line | Pixel ID; Action Source | Event name (Override or "Inherit from client" mapping); event_id read automatically from event data or overridden; User Data / Custom Data picked from lists. A field-level "required" list is **not documented** | Access token in the tag. No OAuth for CAPI in this doc. The separate Meta *Connection* (OAuth) is for Custom Audiences [S50] | Server-to-server HTTPS from sGTM to Meta Graph API (tag) | Same event_id in web pixel and server tag (Unique Event ID variable); Meta prefers dedup over removing web tracking | GTM debug mode; enter a "Test ID" (Meta test event code), then check Meta Test Events for "Received From: Server" |
| **Meta CAPI Gateway** [S58] | Stape dashboard → Gateways; gateway hub → Add data source | "Connect with Meta" (Facebook Login) **or** manual: Meta Business ID + Dataset ID + permanent Access Token | Dataset/Pixel ID | Pixel events from the browser; automatic advanced matching (default on) | Facebook Login (OAuth) or token | Browser pixel → gateway → Meta CAPI [S57] | Event IDs aligned automatically [S57] | Gateway Overview (about 30 min); Events Manager; EMQ target 6.0 or higher |
| **GA4** [S69] | Web GTM (Google tag + `server_container_url`) → sGTM GA4 client + GA4 tag | None beyond GA4 access | Google Tag ID / GA4 measurement ID | Event name (standard names recommended) | n/a (Google endpoint) | sGTM GA4 tag → Google Analytics | n/a (not documented) | Web and server Preview; GA4 DebugView |
| **Google Ads conversions + Enhanced Conversions** [S70] | sGTM: Conversion Linker + Google Ads Conversion Tracking tags. Web: GA4 with user_data | None stated | Conversion ID + Conversion Label | GA4-format user/product data; gclid (sets FPGCLAW cookie); User-Provided Data variable for Enhanced Conversions | Not covered | sGTM Google Ads tag | "Google Ads does not support deduplication": use web or server, not both | Tag fires in server Preview; FPGCLAW cookie set when gclid is present |
| **Google Ads offline / Data Manager API** [S80][S79] | Stape Connections tab + Google Data Manager API Conversion Events / Customer Match tags | Google sign-in with Standard/Admin access to the Ads or DV360 account | UNKNOWN (customer ID / conversion action not stated) | UNKNOWN | Stape-managed OAuth / Stape service account; tokens auto-refreshed. The legacy Google Ads connection is deprecated | sGTM tag → Data Manager API | UNKNOWN | UNKNOWN |
| **TikTok Events API** [S71] | Web: TikTok Pixel + Custom HTML base code. sGTM: "TikTok events API from Stape" (`stape-io/tiktok-tag`) | Access Token (Ads Manager → Pixel → Settings → Generate Access Token) | Pixel ID; test code "TEST" from the Test Events tab | IP, UA and ttclid added automatically; email, external ID. event_id via Unique Event ID | Access token | sGTM → TikTok Events API | Same event_id in the web pixel's De-duplication config and the server tag | GTM Preview (response body); TikTok test events; Monitor & Diagnose after about 24 h |
| **Snapchat CAPI** [S72] | sGTM "Snapchat Conversions API from Stape" (Gallery/GitHub) | Conversions API Token (Business Settings → Conversions API Tokens) | Snap Pixel ID | User and event data (fields not enumerated); event_id required for hybrid setups (web tag needs custom HTML) | Token | sGTM → Snap CAPI | Matching event_id web + server | Test Mode (VerifySetUp); GTM debug; Events Manager (no real-time server tool) |
| **Pinterest CAPI** [S73] | Web: Pinterest Tag (base code on Initialization). sGTM: Pinterest Conversion API tag (`stape-io/pinterest-tag`) | API Access Token (Manage Business → Conversions → Set Up API → Generate new token) | Pinterest Advertiser ID (differs from the web Tag ID); Action Source | Event name (Standard / Inherit / Custom); event ID automatic or override; User Data list | Token | sGTM → Pinterest CAPI | Per Pinterest docs; mechanism not described | Test Mode (events not recorded); GTM Preview; Stape logs |
| **Microsoft Ads UET CAPI** [S74] | sGTM "Microsoft Ads UET Conversion API by Stape" | Authorization token generated for the same UET tag ("Use Conversions API") | UET Tag ID; optional Customer/Manager ID (`cid`) | At least one user-data param (msclkid from URL/cookies, anonymous ID from uet_vid, hashed email, phone, external ID, IP); Event ID; ad-storage consent flag | Token | sGTM → Microsoft UET CAPI | `event_id` in web UET tag + Event ID in server tag | GTM Preview |
| **Microsoft Ads offline conversions** [S81] | Connections → Microsoft Advertising + Offline Conversion tag | Microsoft sign-in (Standard/Super Admin) | UNKNOWN | UNKNOWN | Stape-managed OAuth (no Azure app). Pro or higher | sGTM → Microsoft Ads | n/a | Preview: 200 OK; conversions appear after 6 h or more |
| **LinkedIn CAPI** [S75][S77][S78][S76] | sGTM LinkedIn Conversions API tag (`stape-io/linkedin-tag`), or LinkedIn-sponsored container from Campaign Manager | Access Token [S78] | Conversion ID [S78] (conversion created via "Create conversion → Conversions API" **(search snippet)**) | li_fat_id cookie, hashed email, LinkedIn first-party UUID, Acxiom/MOAT IDs [S78]; click ID or email needed in practice (community example) [S75]; Event ID override | Token. OAuth not documented | sGTM → LinkedIn CAPI | Shared event ID with Insight tag; the web event wins [S75] | UNKNOWN (no test section found) |
| **Snapchat CAPI Gateway** [S93] | Stape Gateways | UNKNOWN (configuration article not opened) | Snap Pixel(s); admin access per pixel | Pixel events | UNKNOWN | Pixel → gateway → Snap CAPI | Event IDs aligned automatically | Dashboard after about 30 min |
| **Stape Gateway (GA4/Ads)** [S60] | Stape Gateways | None | Web GTM ID | Existing GA4/Ads web requests | n/a | Proxy to Google first-party serving host | n/a | `/healthy`; GTM Preview "Hits Sent" uses the custom domain |

Other templates in the catalogue include Viant, RTB House, Yotpo, Tapfiliate, Adform, Spectacle, Cookie reStore, Data Tag/Data Client, Unique Event ID variable, Lookup Table variable [S5][S105].

---

## 8. Gateways product details

- **Positioning:**
  - Single-platform, low/no-code server-side delivery. Marketed "from $8/month" per pixel or domain, with a 7-day free trial [S4][S1].
  - Gateways need no sGTM container [S57][S59][S93].
- **Meta CAPI Gateway (CAPIG)** [S57][S58][S106]:
  - Stape-hosted. One gateway serves multiple Pixels.
  - Setup: gateway name, admin email, server location → plan → status "Running" → invitation email → gateway hub (Connect with Meta or manual token) → optional custom domain (CNAME, DNS only) → test.
  - Extra docs: data routing, event blocking, domain blocking, automatic advanced matching, automatic uploads [S106].
- **Stape Gateway (GA4 + Google Ads)** [S59][S60]:
  - Proxies GA4 and Google Ads (conversions and remarketing) through a custom domain.
  - Requires the Custom Loader ("Without enabling the Custom Loader, Stape Gateway won't work").
  - Inputs: gateway name, Web GTM ID, server location.
  - Priced by domains [S101].
  - Google's own "Google tag gateway" is discussed in Stape blogs as complementary. One blog says it needs Cloudflare Enterprise **(search snippet, page not opened)** [S121].
- **Snapchat CAPI Gateway** [S93]:
  - Stape-hosted Snap CAPIG. Multiple Snap Pixels, including across business accounts.
  - Zones: US and Germany.
- **TikTok Events API Gateway** [S64][S101]:
  - Listed as a gateway product billed per pixel.
  - Stape's overview page did not return TikTok specifics [S94].
  - **(search snippet, page not opened):** launched September 2025; setup needs admin email and server region, then connecting the data source; multiple pixels across Business Accounts are supported.
- **Meta Signals Gateway** [S61][S95]:
  - Sources: pixel, file uploads, CRM apps, SDK. App tracking is in beta.
  - Destinations: Meta Dataset, BigQuery, custom.
  - Pipelines: source → optional filter → destination; several can run in parallel.
  - Pricing is event-based (section 2c).
  - Docs cover offline events and migrating from CAPIG [S107].
- **Billing:** per gateway [S64]. Auto-upgrade applies to Signals Gateway [S10].

---

## 9. Stape API (as documented)

- **Interactive reference (Swagger-style "Try it out" / "Authorize"):**
  - Global: `https://api.app.stape.io/api/doc`
  - EU: `https://api.app.eu.stape.io/api/doc` [S54][S55]
- **Base URL:**
  - Global: `https://api.app.stape.io/api/v2`; example `GET /api/v2/containers` [S55].
  - The EU request base URL is not stated (UNKNOWN). Presumably `api.app.eu.stape.io` mirrors Global, but this is not confirmed.
- **Auth:**
  - Account API key sent in the `Authorization` header as the raw key (per the JS example). No "Bearer" prefix is shown [S55].
  - A Global key returns 400 against EU and vice versa [S54].
  - Agency accounts target a client by sending its UUID in an `X-ACCOUNT-ID` header [S65].
  - The MCP server routes to EU with `X-Stape-Region: EU` [S54].
- **Container API key:** a separate per-container key, used by CMS/CRM apps and webhooks [S51][S54].
- **Resource groups** [S54]:
  - Accounts: settings, agency conversion, invoices, notifications, deletion.
  - CAPI Gateways: create, edit, delete.
  - Containers: plan changes, cancel/reactivate, power-ups, domains & DNS, logs, daily and per-domain stats.
  - Partners: sub-users, commission, payouts.
- **Data Store API:** a separate article exists [S48]; endpoints were not read (UNKNOWN).
- **Rate limits:** not documented (UNKNOWN) [S54][S55].
- **SDKs:** PHP, Node.js, Android, iOS [S56].
- **MCP:** the Stape MCP server uses the same API key [S54][S98].

---

## 10. Support options

- **Channels** [S103]:
  - Email `support@stape.io`.
  - Ticket portal.
  - Helpdesk (KB, docs, templates, API docs, release notes).
  - Community forum (community.stape.io).
  - Stape Academy.
  - Personal/Account Manager (sGTM Enterprise or higher).
  - Partner Manager.
  - Paid **Stape Care / Tracking Care** service by quote [S103][S100].
- **Pricing-page claims** [S3]: Pro card says "Email & chat support 24/7"; Enterprise adds "Call support"; Custom gets "2 hours of call session(s) per month". Chat is **not** listed in the help-channel article [S103].
- **Hours:**
  - Support policy says "24/7" [S100].
  - The SLA lists 8:00–18:00 UTC Mon–Fri for incident handling, excluding Ukrainian and Delaware holidays [S102].
- **Response times (SLA)** [S102]:
  - sGTM / Signals Gateway: Free 48h, Pro 24h, Business 12h, Enterprise/Custom 8h.
  - Meta CAPIG: Pay as you go 24h, Unlimited 12h, Custom 8h.
  - Snapchat, TikTok and Stape Gateway: Pay as you go 24h, Ultimate 12h, Custom 8h.
  - Incident priorities: Major (respond 2h / resolve 8h), High (4h / 2 working days), Low (8h / 5 working days).
  - The pricing table instead shows 3/2/1 business days (see the conflict note in section 2).
- **Scope:** sGTM hosting, the Stape account and Stape custom tags only [S100].

---

## 11. Sources

All read 2026-12-10.

- S1 https://stape.io/
- S2 https://stape.io/gtm-server-hosting
- S3 https://stape.io/price (also https://stape.io/price?calcType=advanced)
- S4 https://stape.io/gateways
- S5 https://stape.io/solutions
- S6 https://stape.io/website-tracking-checker
- S7 https://stape.io/gtm-setup-wizard
- S8 https://stape.io/helpdesk
- S9 https://stape.io/helpdesk/documentation
- S10 https://stape.io/helpdesk/knowledgebase/how-billing-autoupgrade-works
- S11 https://stape.io/helpdesk/knowledgebase/how-many-free-containers
- S12 https://stape.io/helpdesk/documentation/sgtm/get-started
- S13 https://stape.io/helpdesk/documentation/create-server-container-in-stape
- S14 https://stape.io/helpdesk/documentation/add-custom-domain-in-stape
- S15 https://stape.io/helpdesk/documentation/sgtm-server-locations-zones
- S16 https://stape.io/helpdesk/documentation/multi-zone-sgtm-container-hosting
- S17 https://stape.io/helpdesk/documentation/stape-global-cdn
- S18 https://stape.io/helpdesk/documentation/own-cdn
- S19 https://stape.io/helpdesk/documentation/disabled-cdn
- S20 https://stape.io/helpdesk/documentation/custom-domain-options-for-sgtm
- S21 https://stape.io/helpdesk/documentation/sgtm/power-ups
- S22 https://stape.io/helpdesk/documentation/logs-feature
- S23 https://stape.io/helpdesk/documentation/monitoring-feature
- S24 https://stape.io/helpdesk/documentation/how-to-create-monitoring-alerts
- S25 https://stape.io/helpdesk/documentation/requests-analytics-feature
- S26 https://stape.io/helpdesk/documentation/custom-loader-power-up
- S27 https://stape.io/helpdesk/documentation/cookie-keeper-power-up
- S28 https://stape.io/helpdesk/documentation/anonymizer-power-up
- S29 https://stape.io/helpdesk/documentation/bot-detection-power-up
- S30 https://stape.io/helpdesk/documentation/geo-headers-power-up
- S31 https://stape.io/helpdesk/documentation/user-agent-info-power-up
- S32 https://stape.io/helpdesk/documentation/request-delay-power-up
- S33 https://stape.io/helpdesk/documentation/multi-domains-power-up
- S34 https://stape.io/helpdesk/documentation/poas-data-feed-power-up
- S35 https://stape.io/helpdesk/documentation/enricher-power-up
- S36 https://stape.io/helpdesk/documentation/ai-traffic-detection-power-up
- S37 https://stape.io/helpdesk/documentation/click-id-restorer-power-up
- S38 https://stape.io/helpdesk/documentation/sgtm-preview-header-config-power-up
- S39 https://stape.io/helpdesk/documentation/user-id-power-up
- S40 https://stape.io/helpdesk/documentation/google-service-account-power-up
- S41 https://stape.io/helpdesk/documentation/block-request-by-ip-power-up
- S42 https://stape.io/helpdesk/documentation/dedicated-ip-power-up
- S43 https://stape.io/helpdesk/documentation/ad-blocker-info-power-up
- S44 https://stape.io/helpdesk/documentation/file-proxy-power-up
- S45 https://stape.io/helpdesk/documentation/xml-to-json-power-up
- S46 https://stape.io/helpdesk/documentation/open-container-for-bot-index-power-up
- S47 https://stape.io/helpdesk/documentation/schedule-power-up
- S48 https://stape.io/helpdesk/documentation/sgtm/data-store
- S49 https://stape.io/helpdesk/documentation/data-store-feature
- S50 https://stape.io/helpdesk/documentation/connections-feature
- S51 https://stape.io/helpdesk/documentation/container-settings-and-info
- S52 https://stape.io/helpdesk/documentation/usage-statistics-of-a-container-by-client-type
- S53 https://stape.io/helpdesk/documentation/request-limits-and-pause-logic
- S54 https://stape.io/helpdesk/documentation/stape-api-overview
- S55 https://stape.io/helpdesk/documentation/stape-api
- S56 https://stape.io/helpdesk/documentation/developers/sdk
- S57 https://stape.io/helpdesk/documentation/meta-conversions-api-gateway-overview
- S58 https://stape.io/helpdesk/documentation/how-to-configure-meta-conversions-api-gateway
- S59 https://stape.io/helpdesk/documentation/stape-gateway-overview
- S60 https://stape.io/helpdesk/documentation/configure-stape-gateway
- S61 https://stape.io/helpdesk/documentation/signals-gateway-overview
- S62 https://stape.io/price-gateway
- S63 https://stape.io/helpdesk/knowledgebase/meta-conversions-api-gateway-cost
- S64 https://stape.io/helpdesk/documentation/plan-tiers-and-limits
- S65 https://stape.io/helpdesk/documentation/agency-account-overview
- S66 https://stape.io/helpdesk/documentation/standard-account-overview
- S67 https://stape.io/helpdesk/knowledgebase/single-sign-on
- S68 https://stape.io/helpdesk/documentation/how-to-set-up-meta-conversions-api
- S69 https://stape.io/helpdesk/documentation/how-to-set-up-google-analytics-4-tracking
- S70 https://stape.io/helpdesk/documentation/how-to-set-up-google-ads-conversion-tracking
- S71 https://stape.io/helpdesk/documentation/how-to-set-up-tiktok-events-api
- S72 https://stape.io/helpdesk/documentation/how-to-set-up-snapchat-conversions-api
- S73 https://stape.io/helpdesk/documentation/how-to-set-up-pinterest-conversions-api
- S74 https://stape.io/helpdesk/documentation/microsoft-ads-uet-conversion-api-tag
- S75 https://stape.io/blog/linkedin-conversion-api-tag-for-server-google-tag-manager
- S76 https://stape.io/helpdesk/documentation/gtm-integration-for-linkedin-advertisers
- S77 https://stape.io/solutions/linkedin-conversion-api-tag
- S78 https://github.com/stape-io/linkedin-tag
- S79 https://stape.io/helpdesk/documentation/google-ads-connection
- S80 https://stape.io/helpdesk/documentation/google-data-manager-api-connection
- S81 https://stape.io/helpdesk/documentation/microsoft-advertising-connection
- S82 https://stape.io/helpdesk/documentation/how-to-use-same-origin-approach-for-server-gtm
- S83 https://stape.io/helpdesk/documentation/how-to-use-same-origin-through-cloudflare
- S84 https://stape.io/news/a-new-way-to-set-up-a-custom-domain-in-server-gtm
- S85 https://stape.io/helpdesk/documentation/custom-subdomain-not-verified
- S86 https://stape.io/helpdesk/knowledgebase/certificate-authority-authorization-caa-records
- S87 https://stape.io/helpdesk/knowledgebase/when-should-i-use-cname-record-instead-of-a-records-for-domain-verification (search snippet only)
- S88 https://stape.io/solutions/autoscaling
- S89 https://stape.io/helpdesk/knowledgebase/what-does-3-cloud-servers-or-5-cloud-servers-per-container-mean
- S90 https://stape.io/blog/stape-an-alternative-to-google-cloud-platform
- S91 https://stape.io/helpdesk/knowledgebase/what-is-the-difference-between-global-sgtm-hosting-and-eu-sgtm-hosting
- S92 https://stape.io/eu-hosting
- S93 https://stape.io/helpdesk/documentation/snapchat-conversions-api-gateway-overview
- S94 https://stape.io/helpdesk/documentation/tiktok-events-api-gateway-overview (returned no TikTok specifics); search snippets from https://stape.io/blog/what-is-tiktok-events-api-gateway and https://stape.io/helpdesk/documentation/how-to-configure-tiktok-events-api-gateway (not opened)
- S95 https://stape.io/meta-signals-gateway
- S96 https://stape.io/helpdesk/documentation/test-and-preview-sgtm-configuration
- S97 https://stape.io/helpdesk/documentation/consent-management-platform-overview
- S98 https://stape.io/helpdesk/documentation/overview-of-model-context-protocol-mcp-server
- S99 https://stape.io/helpdesk/documentation/ai-assistant-overview
- S100 https://stape.io/helpdesk/documentation/stape-support-policy
- S101 https://stape.io/helpdesk/documentation/how-billing-works
- S102 https://stape.io/sla
- S103 https://stape.io/helpdesk/knowledgebase/how-to-get-help-from-stape
- S104 https://stape.io/helpdesk/documentation/how-to-use-subscription-auto-upgrade
- S105 https://stape.io/solutions/data-tag-client
- S106 https://stape.io/helpdesk/documentation/gateways/meta-capi-gateway-setup
- S107 https://stape.io/helpdesk/documentation/gateways/how-to-set-up-signals-gateway
- S108 https://stape.io/helpdesk/documentation/sgtm/how-to-use-same-origin
- S109 https://stape.io/helpdesk/documentation/sgtm/container-settings
- S110 https://stape.io/helpdesk/documentation/sgtm/logs
- S111 https://stape.io/helpdesk/documentation/sgtm/monitoring
- S112 https://stape.io/helpdesk/documentation/sgtm/connections
- S113 https://stape.io/helpdesk/documentation/toolkit/stape-setup-wizard
- S114 https://stape.io/helpdesk/documentation/toolkit/consent-management-platform
- S115 https://stape.io/helpdesk/documentation/toolkit/model-context-protocol
- S116 https://stape.io/helpdesk/documentation/developers/stape-api
- S117 https://stape.io/helpdesk/documentation/billing/plans
- S118 https://stape.io/helpdesk/documentation/account-management/agency-account
- S119 https://stape.io/helpdesk/documentation/gateways/stape-gateway-setup
- S120 https://stape.io/helpdesk/documentation/gateways/snapchat-capi
- S121 https://stape.io/blog/google-tag-gateway-gtg-with-stape (search snippet only)
- S122 https://stape.io/helpdesk/documentation/server-config/meta-capi-setup, .../server-config/ga4-setup, .../server-config/google-ads-conversion-setup, .../server-config/tiktok-events-api-setup, .../server-config/snapchat-capi-setup, .../server-config/pinterest-capi-setup, .../sgtm/linkedin-integration (index pages)
- S123 https://stape.io/helpdesk/documentation/billing/billing-overview
- S124 https://stape.io/helpdesk/documentation/sgtm/dns-configuration (index page)
- S125 https://stape.io/helpdesk/documentation/sgtm/requests-analytics (index page)
