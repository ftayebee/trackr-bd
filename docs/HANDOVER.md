# Handover

Read this first if you are picking up Trackr (trackr.bd) in a new session or from another account. For the project as a whole, see the [README](../README.md). Design notes for each feature are in [`docs/superpowers/specs/`](superpowers/specs/).

Last updated: 2026-12-20 (homepage and plugin 1.0.1 deploy).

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
