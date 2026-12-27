# Handover

Read this first if you are picking up Trackr (trackr.bd) in a new session or from another account. For the project as a whole, see the [README](../README.md). Design notes for each feature are in [`docs/superpowers/specs/`](superpowers/specs/).

Last updated: 2026-12-27 (GEO headers rollout steps added; not deployed).

## The project in one paragraph

Trackr is a Bangladeshi competitor to stape.io: managed server-side Google Tag Manager hosting, priced in taka. It is a monorepo:

| Folder | What it is |
|---|---|
| `api/` | Laravel 13 API on PHP 8.5, PHPUnit tests. Serves the dashboard, the admin area and the gateway. |
| `web/` | Nuxt 4 app: the marketing site, the customer dashboard (`/app`) and the admin area (`/admin`). English at `/`, Bangla at `/bn`. Vitest and Playwright tests. |
| `gateway/` | Go gateway: routes tracking traffic by host to each customer's sGTM container. |
| `wordpress-plugin/` | The Trackr BD WordPress plugin. |
| `deploy/` | Dockerfiles and Docker Compose files for production. |

## Production

| Item | Value |
|---|---|
| Site | https://trackr.bd (API at https://api.trackr.bd) |
| Server | 201.18.200.226, its own VPS (SSH alias `mzsms-vps`). Nothing of Trackr runs anywhere else. |
| Code on the server | `/opt/trackr`, which tracks the `deploy-vps` branch of the GitHub repo |
| Compose | `/opt/trackr/deploy`. Always pass both files: `docker compose -f docker-compose.yml -f docker-compose.runtime.yml ...` |
| Secrets | `.env.api`, `.env.db`, `.env.gateway` live only on the server. Never print or commit them. |
| Payments | Gateway keys are set in Admin → Billing → Payment gateways. EPS is the only one switched on. |

### How to deploy

1. Fast-forward `main` and `deploy-vps` to the new commit and push both.
2. Back up the database on the server:
   ```sh
   set -o pipefail; mkdir -p /opt/trackr/backups
   docker exec trackr-trackr-db-1 sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --all-databases' \
     | gzip -1 > /opt/trackr/backups/db-$(date +%Y%m%d-%H%M%S)-<label>.sql.gz
   ```
3. `cd /opt/trackr && git pull --ff-only origin deploy-vps`
4. In `/opt/trackr/deploy`: `build trackr-api trackr-web`, then `up -d trackr-api trackr-web trackr-queue trackr-scheduler`.
5. The API runs database migrations when it starts. Check with `docker logs trackr-trackr-api-1`.

Production installs PHP packages with `--no-dev`, so dev-only tools such as Laravel Boost never reach the server.

## What changed on 2026-12-18 (deployed and live)

Commits `89e2223` (feature) and `d8a5e27` (Laravel Boost), on branch `feat-pricing-custom-plans`, merged into `main` and `deploy-vps`. Backup taken before the deploy: `/opt/trackr/backups/db-20261218-132715-pre-custom-plans.sql.gz`.

### 1. A full pricing page: `/pricing` and `/bn/pricing`

Before this, the homepage showed a fixed four plans, so plans added in the admin area never appeared. Now:

- **Every plan comes from the live price list** (`GET /api/v1/plans`: public plans that are not retired). Production has 9: free, starter, pro, plus, plusplus, business, businessplus, enterprise, enterpriseplus.
- **The grid never shows an empty box.** After the plan cards comes a "Custom" tile (`web/app/components/pricing/CustomTile.vue`). It spans whatever is left of the last row, at 2 and 3 columns alike: with 9 plans on desktop it becomes a full-width banner under a 3×3 grid.
- **Page sections:** plan cards with a billing-period toggle; a plan-by-plan comparison table (`Matrix.vue`); Trackr vs Stape, by traffic volume and by feature (`VsStape.vue`, data in `web/app/data/pricing/stape.ts`); the custom plan request form (`#custom-plan`); FAQ.
- **Homepage:** the plans section still shows a few featured plans, plus a "See all N plans" link to `/pricing`. Its "Need more?" card links to the request form.
- **Header:** a "Pricing" link. The old "Plans" section link was removed so the menu has only one.
- **Caching:** in production `/pricing` is cached for 5 minutes (`swr: 300` in `web/nuxt.config.ts`, production only), so an admin's price change shows within about 5 minutes.
- **Stape figures** were taken from stape.io on 2026-12-18. Stape shows only yearly prices; its monthly prices on our page are inferred from those.

### 2. Custom plans for individual customers

Before this, an admin could hide a plan or put a container on any plan for free, but a customer could not pay for a hidden plan. Also, anyone who knew a hidden or retired plan's code could buy it through the API. Both are fixed.

- **Offers:** table `plan_workspace`. An admin offers a hidden plan to chosen workspaces. Only those workspaces see it, marked "Custom for you", and they pay for it like any other plan. The workspace's billing contacts get an email (`CustomPlanOffered`) unless the admin unticks it.
- **Rules:** `Plan::availableTo()` / `isAvailableTo()` in `api/app/Models/Plan.php`. A plan is choosable when it is not retired and is either public or offered to that workspace. Free is always choosable, and a container can always keep its current plan. Checkout and plan changes go through `ensureChoosable()` in `BillingController`.
- **Admin:** each plan's page (`/admin/plans/{id}`) has an "Offered to customers" section with Offer and Withdraw. Withdrawing doesn't take the plan away from a container already on it.

### 3. Custom plan request form and admin inbox

- **Public form** on `/pricing#custom-plan`. It posts to `POST /api/v1/plan-requests`, which allows 5 submissions per 10 minutes and has a hidden spam-trap field (`fax`).
- **Stored in `plan_requests`.** A request is linked to an existing account when the email matches one.
- **Admin → Plan requests** (`/admin/plan-requests`): filter by status (new, contacted, won, closed), search, an internal note, delete, and "Offer a plan". Offering a plan from a request marks it won.
- **Notifications:** new platform event `plan.requested`. It was switched on automatically for every channel that already receives sign-up alerts. Admins can change that in Admin → Notifications.

### 4. Laravel Boost (developer tooling only)

`laravel/boost` was installed as a dev dependency. It rewrote `api/CLAUDE.md` with Laravel guidelines and added skills in `api/.claude/skills/` and an MCP config in `api/.mcp.json`. Follow `api/CLAUDE.md` when working in `api/`. For example, run `vendor/bin/pint --dirty --format agent` after PHP changes.

### Key files

| Area | Files |
|---|---|
| API | `api/database/migrations/2026_12_18_100000_create_plan_offers_and_requests.php`, `app/Models/PlanRequest.php`, `app/Models/Plan.php`, `app/Http/Controllers/Api/PlanRequestController.php`, `app/Http/Controllers/Admin/PlanRequestAdminController.php`, `app/Http/Controllers/Admin/PlanAdminController.php` (`offer`, `withdraw`), `app/Notifications/CustomPlanOffered.php`, `routes/api.php`, `routes/admin.php` |
| Web | `web/app/pages/pricing.vue`, `web/app/components/pricing/*`, `web/app/composables/usePlanCatalog.ts`, `web/app/data/landing/plans.ts` (`catalogFromApi`), `web/app/pages/admin/plan-requests.vue`, `web/app/components/admin/AdminOfferPlanModal.vue`, `web/app/components/admin/AdminCustomerPicker.vue` |
| Tests | `api/tests/Feature/Admin/CustomPlansTest.php`, `web/tests/unit/pricing.test.ts` |

Test results at deploy time: API 618 passed, web unit tests 150 passed, `nuxi build` succeeded.

## Built and deployed later on 2026-12-18

### Invite a new customer on a plan, with the PDF invoice

An admin can now sign up a customer who has no account yet, on a chosen plan, in one step.

**How it works:**
1. **Admin → Invitations → Invite customer** (also linked from the Customers page). From a plan request with no account, use **Invite with a plan**, which also marks the request won.
2. The admin enters name, email, company (used as the workspace name), plan, billing period, payment terms (3, 7, 14 or 30 days), the first container's name and an optional personal note.
3. Trackr creates the user (with no usable password yet), the workspace, a first container (default region, awaiting its GTM config) and a taka invoice for the plan. If the plan is hidden, it is also offered to that workspace so they can renew it.
4. The customer gets **one email** (`CustomerInvitation`) with the invoice attached as a PDF and a **Set up your account** button to `/welcome/{token}`. The usual "invoice issued" email is not sent alongside it.
5. On `/welcome/{token}` they choose a password. That marks their email verified, signs them in and opens the invoice on `/app/billing?invoice={id}`. Paying it puts the container on the plan, through the normal taka payment flow.
6. **Resend** on the Invitations page sends a fresh link (the old one stops working) with the same invoice.

**Rules:**
- The email must not already have an account. If it does, use New invoice or Offer a plan on that customer.
- The plan must be paid, not retired, have a taka price, and the billing period must be switched on.
- A taka payment gateway must be on. Without one, nothing is created.
- The link lasts at least 7 days, and at least as long as the payment terms.

**Code:**

| Area | Files |
|---|---|
| API | migration `2026_12_18_133646_create_customer_invites_table.php`, `app/Models/CustomerInvite.php`, `app/Services/Admin/CustomerInvites.php`, `app/Notifications/CustomerInvitation.php`, `app/Http/Controllers/Admin/CustomerInviteAdminController.php` (`GET/POST /api/v1/admin/customer-invites`, `POST .../{id}/resend`), `app/Http/Controllers/Api/CustomerInviteController.php` (public `GET /api/v1/customer-invites/{token}`, `POST .../accept`) |
| Shared change | `Container::openIn()` now holds the container-creation steps, used by the dashboard and by invites. `LocalBilling::issueManual()` takes `notify: false` to skip its own email. |
| Web | `web/app/pages/admin/invites.vue`, `web/app/components/admin/AdminInviteCustomerModal.vue`, `web/app/pages/welcome/[token].vue`; buttons added in `admin/customers/index.vue` and `admin/plan-requests.vue`; nav item in `layouts/admin.vue` |
| Tests | `api/tests/Feature/Admin/CustomerInviteTest.php` (10 tests). Full API suite: 628 passed. Web unit tests: 150 passed. `nuxi build` succeeded. |

**Checked in a browser locally:** the `/welcome/{token}` page, setting a password and being signed in. **Not checked in a browser:** the admin invite form, because local admin sign-in needs a 2FA code and no taka gateway is on locally. The API behind it is covered by tests.

**Deploy:** live on trackr.bd. It added one migration (`customer_invites`), which the API ran on start.

## Fixed on 2026-12-20 (deployed and live): pricing page zoomed out on phones

Commit `fed2696`.

**Symptom:** on phones, `/pricing` and `/bn/pricing` were about 1,400px wide instead of the screen width (375px), so the browser zoomed the whole page out to a tiny size. Other pages were fine.

**Cause:** the plan comparison table (`web/app/components/pricing/Matrix.vue`) marks each feature cell with a screen-reader label ("Included" / "Not included") using Tailwind's `sr-only` class, which is `position: absolute`. The table's `overflow-x-auto` scroll box was not positioned, so those labels were placed against the page instead of the box. That let them escape the box's clipping and stretch the page.

**Fix:** every horizontal scroll box (`overflow-x-auto`) in the web app is now also `relative`, so anything absolute inside it stays clipped. This covers the pricing tables (`Matrix.vue`, `VsStape.vue`), the homepage comparison (`Compare.vue`), tab strips (`Tabs.vue`, admin customer page), `AdminTable.vue`, and the dashboard tables (`AppDomainPanel.vue`, `AppGatewayInvoices.vue`, `AppRequestsPanel.vue`, admin notifications). Code blocks on the docs pages don't need it.

**Rule for new code:** give any `overflow-x-auto` wrapper the `relative` class too.

**How to check:** at a 375px viewport, `document.documentElement.scrollWidth` should be 375 on every page, and `visualViewport.scale` should be 1. After the fix, `/`, `/bn`, `/pricing`, `/bn/pricing`, `/docs`, `/login`, `/register`, `/forgot-password` and `/welcome/{token}` all measure 375.

**Caching note:** pricing pages are sent with `Cache-Control: s-maxage=300, stale-while-revalidate`, which has no `max-age`. A phone that loaded the page before the fix can keep its saved copy for a while, until the page is reloaded.

## Deployed on 2026-12-20: WordPress plugin 1.0.1 and new homepage sections

Commits `9340380` (plugin 1.0.1), `5cfb2ff` (WordPress.org listing assets) and `956a1aa` (homepage), on `main` and `deploy-vps`. Backup taken before the deploy: `/opt/trackr/backups/db-20261219-204756-pre-homepage-wp.sql.gz` (server time is UTC). No database changes.

### WordPress plugin 1.0.1

- Prepared for WordPress.org: the self-hosted updater is removed (WordPress.org delivers updates), tested up to WordPress 7.2, new Bangla strings.
- `web/public/downloads/trackr-bd.zip` is rebuilt from `wordpress-plugin/trackr-bd/` and matches it file for file. `api/resources/wp-plugin.json` says 1.0.1.
- `wordpress-plugin/wporg-assets/` holds the WordPress.org icons, banners and screenshots (a test shop called "Your Shop", API key hidden), with a README on where each file goes.
- **Not yet submitted to WordPress.org.** That is a manual step on wordpress.org by the account owner.
- A stale comment remains in `trackr-bd.php` ("Update checks also run from WP-Cron…"). It was left in so the zip stays identical to the reviewed source; remove it in the next plugin release.

### Homepage (`/` and `/bn`)

- **Logo slider** (`#proof`, `landing/ProofStrip.vue` + `landing/LogoMarquee.vue`, logos in `web/app/data/landing/logos.ts`). It replaces the old text pills. There are two rows: the tools Trackr sends to, and the platforms it works with. They scroll in opposite directions in pure CSS (`marquee-track` in `main.css`). The list is drawn twice and moves by half its width, so the loop has no seam, and the second copy is `aria-hidden`. Hover pauses it. With reduced motion it stands still and wraps. Icons come from the `simple-icons` package; brands without one (LinkedIn, Microsoft Ads, Klaviyo) show as text. Stape and Stripe are deliberately not shown: Stape is a competitor and Trackr doesn't use Stripe, so their logos would suggest a partnership that doesn't exist.
- **WordPress plugin section** (`#wordpress`, `landing/WordPress.vue`, numbered 08, right after Integrations). It has six plugin points taken from the plugin readme, a download button, a link to the "install on your site" guide, and the plugin settings screenshot (`web/public/screens/wp-plugin.png`, a copy of `wporg-assets/screenshot-1.png`). Below them sit six "Everything else Trackr handles" cards: HTTPS, DNS checks, request logs (paid plans only), usage alerts, team roles with 2FA, and paying in taka. Every claim matches what is built today.
- **Plugin download in three places:** the hero (a pill under the sign-up row, `data-testid="hero-plugin-download"`), the WordPress section, and the footer's Resources column. All point at `/downloads/trackr-bd.zip` with the `download` attribute.
- Sections after the new one moved up one number (Personas 09 … FAQ 14). `web/tests/e2e/content.spec.ts` now expects `wordpress` in the section order and heading numbers 01 to 14.
- New strings: `proof.caption/destinations/platforms`, `wordpress.*`, `hero.plugin/pluginDownload`, `footer.links.wpPlugin`, in English and Bangla. `proof.officialImage` is gone.
- Both new sections are `hydrate-never`-safe: plain anchors, no state.

**Screenshots in local dev:** `NuxtPicture` images (`/_ipx/...`) return 404 under `nuxi dev`, because the `ipxStatic` provider only serves images prerendered by `nuxi build`. This also affects the existing product-tour screenshots. The images work in production. Check them with a build: `find .output/public/_ipx -name 'wp-plugin*'`.

**Checked:** 150 unit tests pass and `nuxi build` succeeds. On the live site the new sections are in the HTML, the zip is 1.0.1 (`application/zip`), the screenshot loads, the API is healthy, and a 375px phone measures 375 at scale 1. The Playwright e2e suite was not run: its browser isn't installed on the dev machine (`npx playwright install chromium-headless-shell` would fix that). Section order and heading numbers were checked by hand instead.

## One region, Asia (in the ordinary release, 2026-12-27)

The ordinary release (API, dashboard, queue, scheduler; no gateway step needed) carries a data migration, `single_asia_region`: the `global` region is renamed to Asia and `eu`, `usw` and `use` become inactive, with the location `Asia`. Codes, hosts and DNS names do not change, so every live container and custom domain keeps its address. `down()` restores the old names and flags.

- Start `trackr-api` first and wait until it is healthy (it runs the migrations), then `trackr-queue trackr-scheduler`, then `trackr-web`: the workers must not start before `container_moves` exists.
- Check afterwards: `curl -s https://api.trackr.bd/api/v1/regions` lists only Asia; one container in `eu` and one in `use` still answer on their built-in address (`/healthy`); a custom domain in a retired region still loads `gtm.js`.
- (Superseded the same day by the takeover in the next section: no container is in a retired region any more.) Containers in the retired regions show "Europe (retired region)" and get "Change region" in their row menu while paused. A move to Asia changes the built-in address and each custom domain's CNAME target; the customer can go back while the DNS change is pending.

## Account rules and the mail fix (2026-12-27)

- **Old-region containers are Asia's.** A migration gives every container of a retired region to the one region on offer and records the region it was opened in as `containers.address_region_id`. Hosts and DNS records come from `Container::ingressRegion()` (the address region if set, else the region), so built-in hosts, preview hosts and customers' CNAMEs do not change and nobody has to touch DNS. A real region move clears the address region. The migration does nothing while more than one region is active.
- **One workspace per account.** `POST /api/v1/workspaces` answers 422 `workspace_limit` for someone who already owns a workspace, and an account's only workspace cannot be deleted (409 `last_workspace`): a plan and its usage belong to a workspace, so a second or a fresh one was a second free allowance. Being a member of other people's workspaces is unchanged. The dashboard no longer offers "New workspace".
- **Verified email before any container.** With Admin → Settings → Sign-up → require verification on (it is on in production), nobody creates a container before verifying, also not someone who picked a paid plan at sign-up (the old pay-first exception is gone). The verification email goes out at sign-up for everyone.
- **Container count per customer.** Admin → Customers → a customer → Plan → "Set custom containers" (`PUT /api/v1/admin/customers/{workspace}/limits` with `container_limit`, null to clear; stored in `workspaces.container_limit_override`). It stays through plan changes, like the custom request limit.
- **Mail.** From 2026-12-21 to 2026-12-27 no mail left the server: the host provider's resolver (153.92.2.6) drops large DNSSEC answers, so Stalwart's lookups failed with "DNSSEC validation failed". `/opt/trackr-mail/compose.yaml` now sets `dns: [1.1.1.1, 8.8.8.8]` (old file: `compose.yaml.before-dns-20261227`). The app marks an alert "sent" once the mail server takes it, which is not proof of delivery: check `/opt/trackr-mail/logs/stalwart.log.<date>` for `delivery.delivered` and `mx-lookup-failed`. New sign-ups already reach every admin by email through Admin → Notifications → "All platform admins".

## GEO headers rollout (live since 2026-12-27)

**Status:** all five steps were done on 2026-12-27 with commit `455f808`. The gateway runs from `docker-compose.yml` (no Traefik labels; built-in hosts use the `trackr-static` router), trusts `172.16.2.1,172.16.1.1,172.31.250.1`, reads `/geoip/country.mmdb` (DB-IP Lite, built 2026-12-01) and `PLATFORM_GEO_HEADERS=true`. Checked by capturing one request at the tagging server of `nttk4qzn`: with the setting on it received `X-Geo-Country: BD`, `X-Geo-Country-Name: Bangladesh` and `X-Geo-Ipaddress` equal to the public address in `X-Forwarded-For`, and forged `X-GEO-*` headers were gone; with it off, no GEO header. Not yet done: the same check in server GTM Preview, and a real region move. Rollback material on the server: images `trackr-api|trackr-web|trackr-gateway:pre-geo-headers`, `backups/db-20261226-2200-pre-geo-headers.sql.gz`, `backups/env.gateway.before-country`, `backups/env.api.before-geo`, `deploy/docker-compose.old-gateway.yml`; `backups/check-hosts.sh` checks every live address. An ordinary `up -d` is safe again. The steps below are kept as the record and for a rebuild.


The gateway can tell server GTM the visitor's country and IP address (`X-GEO-Country`, `X-GEO-Country-Name` and `X-GEO-Ipaddress`, the names Stape's GEO Headers uses), but only once Traefik passes it the visitor's address with the PROXY protocol. This changes how all tracking traffic arrives, so it goes live in five steps. Design: [`2026-12-26-visitor-country-and-container-actions-design.md`](superpowers/specs/2026-12-26-visitor-country-and-container-actions-design.md).

**Do not apply the new `docker-compose.yml` to the gateway in one go.** It is the end state: it has no Traefik labels on `trackr-gateway`. Steps 1 and 2 change only `.env.gateway` and run the gateway from a copy of the old compose file, with the labels still there. Until step 3 is done, never run `up -d` without service names. The usual deploy of `trackr-api trackr-web trackr-queue trackr-scheduler` is safe.

On the server, before the first step. The old compose file is taken from git by commit, not copied from the working tree: an ordinary deploy may already have pulled the new file, and a copy of that would have no labels (rolling back with it would take every built-in host down).

```sh
cd /opt/trackr && git pull --ff-only origin deploy-vps && cd deploy
git show 6da35d2:deploy/docker-compose.yml > docker-compose.old-gateway.yml     # the last version with the gateway's Traefik labels
grep -c 'traefik.tcp' docker-compose.old-gateway.yml     # must print 5
cp .env.gateway /opt/trackr/backups/env.gateway.before-country     # holds secrets
docker tag trackr-gateway trackr-gateway:before-country
OLD="docker compose -f docker-compose.old-gateway.yml -f docker-compose.runtime.yml"
NEW="docker compose -f docker-compose.yml -f docker-compose.runtime.yml"
BUILTIN=<id>.<region>.trk.trackr.bd     # a running container's built-in host
CUSTOM=<an active customer domain>
check() { for h in $BUILTIN $CUSTOM; do curl -sS -m 10 https://$h/healthy; done; docker logs --since 2m trackr-trackr-gateway-1 2>&1 | grep -E '"level":"(WARN|ERROR)"'; }
```

`check` should print `ok` twice and no new warnings about PROXY headers. (`http server` warnings about failed TLS handshakes are ordinary internet noise.)

**Step 1: new API and gateway, which trust Traefik.** Nothing sends a header yet, so nothing changes for customers. Traefik's connections reach the gateway through Docker's published port, so their source is the *gateway address* of one of the gateway container's networks. Print them:

```sh
docker network inspect trackr-edge trackr-private trackr-runtime -f '{{.Name}} {{range .IPAM.Config}}{{.Gateway}}{{end}}'
```

Put those exact addresses in `.env.gateway`. Never put a subnet there: customers' own containers are on `trackr-runtime`, and a trusted peer can claim any visitor address.

```sh
GW_TRUSTED_PROXIES=<edge gateway>,<private gateway>,172.31.250.1
```

Deploy the API as usual, then the gateway:

```sh
$OLD build trackr-gateway && $OLD up -d --no-deps trackr-gateway
check
# Send a PROXY header the way Traefik will, without touching Traefik. Must print ok:
curl -sS -m 10 --haproxy-protocol --connect-to ::127.0.0.1:18743 https://$BUILTIN/healthy
```

If the last command fails, the gateway log says `PROXY header refused` with the `peer` to add. Do not go on until it prints `ok`.

**If tracking ever stops after a Docker network was removed and created again** (it can come back with a different address, which the gateway then no longer trusts): delete the `GW_TRAEFIK_PROXY_PROTOCOL=1` line and restart the gateway. Traefik stops sending the header within 5 seconds and tracking is back, without the visitor's address. Then put the new address in `GW_TRUSTED_PROXIES`, repeat the `curl --haproxy-protocol` check and add the line again.

*Rollback:* `cp /opt/trackr/backups/env.gateway.before-country .env.gateway; docker tag trackr-gateway:before-country trackr-gateway; $OLD up -d --no-deps --no-build trackr-gateway`. If step 2 is already live, undo step 2 first: the old gateway cannot read PROXY headers.

**Before step 2, the privacy page.** From step 2 on, every container's server GTM receives the visitor's real IP address in `X-Forwarded-For`, whether or not GEO headers is on (until now it received a private proxy address, by mistake). With GEO headers on, a container additionally receives that address as `X-GEO-Ipaddress`, and the visitor's country. Both sentences are in `web/app/pages/privacy.vue` since 2026-12-27 ("The requests we pass to your container carry the visitor's IP address…" and "If you turn on GEO headers…", with the DB-IP link): deploy `trackr-web` before step 2 and check `https://trackr.bd/privacy` shows them. The policy also promises an email to account owners before important changes take effect: the owner decides whether this one counts, and if it does, the email goes out before step 2.

**Step 2: Traefik sends the header.** Add to `.env.gateway`, each on a line of its own (check the file ends with a newline first; the single quotes matter):

```sh
GW_TRAEFIK_STATIC_RULE='HostSNIRegexp(`^[a-z0-9-]+\.[a-z0-9-]+\.trk\.trackr\.bd$`)'
GW_TRAEFIK_PROXY_PROTOCOL=1
```

```sh
$OLD up -d --no-deps trackr-gateway
curl -s http://127.0.0.1:18781/traefik     # shows trackr-static and trackr-proxy
sleep 10; check                            # Traefik reads that address every 5 s
```

The custom domain now uses the PROXY protocol, which proves the service and its `trackr-proxy` transport. The built-in host has two routers with the same rule, the old label router and `trackr-static`, and Traefik may use either; both work, so `check` passing does not prove `trackr-static` was accepted. Before step 3, make sure Traefik took it:

```sh
docker logs --since 5m traefik 2>&1 | grep -i -E 'trackr-static|trackr-proxy|providers.http'     # must print no error
```

(`traefik` is the container name from `/docker/traefik/docker-compose.yml`; use `docker ps` if it differs.) An error there naming `trackr-static` means step 3 would leave built-in hosts without a router: stop and roll step 2 back.

*Rollback:* delete the two lines, `$OLD up -d --no-deps trackr-gateway`, wait 10 seconds, `check`. If step 4 is live, undo step 4 first (`PLATFORM_GEO_HEADERS=false`, then `gateway:sync`): without the header the gateway cannot know the visitor, so the dashboard would offer a switch that does nothing.

**Step 3: remove the label router.** Only after step 2 checks out. The new compose file sets the static rule itself.

```sh
$NEW up -d --no-deps trackr-gateway
sleep 10; check
```

Built-in hosts now use only `trackr-static`. Once this has run well for a few days, delete `docker-compose.old-gateway.yml`, the saved `env.gateway.before-country` and the `GW_TRAEFIK_STATIC_RULE` line in `.env.gateway`.

*Rollback:* `$OLD up -d --no-deps trackr-gateway` (back to step 2). If step 4 is live, undo step 4 first: the old compose file has no `/geoip` volume, so the gateway could not read the country database.

**Step 4: the country database.** The owner chose **DB-IP "IP to Country Lite"** (2026-12-27): free, no account, licence CC BY 4.0, updated monthly, MMDB. The gateway reads two fields of it: `country.iso_code` for `X-GEO-Country` and `country.names.en` for `X-GEO-Country-Name`. Its licence asks for the link "IP Geolocation by DB-IP" (to `https://db-ip.com`) on pages that use its results: the dashboard's GEO headers card shows it once the setting is available, and the privacy page sentence below must carry it too.

The owner downloads the file: the download page (`https://db-ip.com/db/download/ip-to-country-lite`) asks to agree with the licensing terms first. Take the MMDB file of the current month (`dbip-country-lite-YYYY-MM.mmdb.gz`), unpack it, check the unpacked file against the MD5 or SHA1 shown on that page (they are of the `.mmdb`, not of the `.gz`) and copy it to the server as `/root/country.mmdb`:

```sh
gunzip -c dbip-country-lite-*.mmdb.gz > country.mmdb
sha1sum country.mmdb     # compare with the download page
LC_ALL=C grep -a -o -E 'iso_code|names|United States' country.mmdb | sort -u     # should print all three
scp country.mmdb mzsms-vps:/root/country.mmdb
```

Then, on the server:

```sh
docker run --rm -v trackr_trackr-geoip:/geoip -v /root/country.mmdb:/in.mmdb:ro redis:7-alpine \
  sh -c 'cp /in.mmdb /geoip/new && chmod 644 /geoip/new && mv /geoip/new /geoip/country.mmdb'
printf '\nGW_GEOIP_DB=/geoip/country.mmdb\n' >> .env.gateway     # the leading newline keeps it off the previous line
$NEW up -d --no-deps trackr-gateway
docker logs trackr-trackr-gateway-1 2>&1 | grep 'country database'     # "country database loaded"
```

**The privacy page must be live before the next command**, because `PLATFORM_GEO_HEADERS=true` lets every customer turn GEO headers on. `https://trackr.bd/privacy` must say that a container with GEO headers on receives the visitor's IP address and approximate location (country), with the link "IP Geolocation by DB-IP" to `https://db-ip.com`. The sentence is in the repo since 2026-12-27, so a deployed `trackr-web` shows it: open the page and check.

Then set `PLATFORM_GEO_HEADERS=true` in `.env.api` and run:

```sh
$NEW up -d trackr-api trackr-queue trackr-scheduler
$NEW exec trackr-api php artisan gateway:sync
```

Check the real file at once, before telling customers about the setting: turn GEO headers on for one test container only, and send one request from a public address whose country you know. Server GTM Preview must show `X-GEO-Country-Name` with the right country. If the name is missing, the file has no usable `country.names.en` for that country: `X-GEO-Country` still works and the name is simply not sent.

DB-IP publishes a new file each month. To update, copy the new `country.mmdb` to the server and run only the `docker run` command: the gateway picks up the new file within 10 minutes.

*Rollback:* set `PLATFORM_GEO_HEADERS=false`, run the same two commands (`up -d`, then `gateway:sync`), then remove `GW_GEOIP_DB` and run `$NEW up -d --no-deps trackr-gateway`. The API publishes `geo_headers` to the gateway only while the switch is true, so after `gateway:sync` no container gets any of the three headers, whatever its own setting. Those settings are kept, and apply again if the switch is turned back on.

**Step 5: check it for real.** Turn GEO headers on for a test container, open server GTM Preview and send a hit from a phone or browser. The incoming request must show all three headers: `X-GEO-Country` with your country's two-letter code, `X-GEO-Country-Name` with its English name, and `X-GEO-Ipaddress` with your own public address. It must also show `X-Forwarded-For` with your public address instead of a `172.x` one.

*Rollback:* turn the setting off for that container.

## Open items

- **Plan descriptions:** the Starter card reads "on 1 custom domains". The sentence seems to come from the plan's settings in Admin → Plans. Check there first, then the code that builds it.
- **Plan features:** in production, Free has "Custom loader" and "Geo headers" while some paid plans may not. Review the feature ticks in Admin → Plans.
- **Homepage figures:** the hero and comparison sections still say "10k free", but the live Free plan is 15k.
- **Never clicked through on the live site:** the admin Plan requests and plan-offer screens (signing in needs 2FA). Their API is covered by tests.
- **No live test request sent:** the request form was tested locally only, to keep the live inbox clean.
- **WordPress.org submission:** plugin 1.0.1 and its listing assets are ready in `wordpress-plugin/`, but nothing has been submitted yet.
- **E2E tests:** install Playwright's browser and run `npx playwright test` once, to confirm the homepage changes against the full suite.

## Local development gotchas

- **Stale pages in dev:** Nitro keeps cached route HTML in `web/.nuxt/cache/nitro/routes`. If a page looks stale in dev, delete that folder.
- **Typecheck:** `nuxi typecheck` needs `vue-tsc`, which is not installed. Use `npx nuxi build` to check that pages compile.
- **Local plans:** the local database has only 4 plans (free, pro, plus, business), so it doesn't match production's 9.
- **Translations:** English and Bangla must have the same keys, and Bangla uses Latin digits. A unit test enforces both.
