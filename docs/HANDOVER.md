# Handover

Read this first if you are picking up Trackr (trackr.bd) in a new session or from another account. For the project as a whole, see the [README](../README.md). Design notes for each feature are in [`docs/superpowers/specs/`](superpowers/specs/).

Last updated: 2026-12-18.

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

## Open items

- **Plan descriptions:** the Starter card reads "on 1 custom domains". The sentence seems to come from the plan's settings in Admin → Plans. Check there first, then the code that builds it.
- **Plan features:** in production, Free has "Custom loader" and "Geo headers" while some paid plans may not. Review the feature ticks in Admin → Plans.
- **Homepage figures:** the hero and comparison sections still say "10k free", but the live Free plan is 15k.
- **Never clicked through on the live site:** the admin Plan requests and plan-offer screens (signing in needs 2FA). Their API is covered by tests.
- **No live test request sent:** the request form was tested locally only, to keep the live inbox clean.
- **Uncommitted, unrelated work:** WordPress plugin changes (and the rebuilt `web/public/downloads/trackr-bd.zip`) sit uncommitted in the local working tree. They are not part of this release.

## Local development gotchas

- **Stale pages in dev:** Nitro keeps cached route HTML in `web/.nuxt/cache/nitro/routes`. If a page looks stale in dev, delete that folder.
- **Typecheck:** `nuxi typecheck` needs `vue-tsc`, which is not installed. Use `npx nuxi build` to check that pages compile.
- **Local plans:** the local database has only 4 plans (free, pro, plus, business), so it doesn't match production's 9.
- **Translations:** English and Bangla must have the same keys, and Bangla uses Latin digits. A unit test enforces both.
