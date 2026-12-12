# Admin panel, plans, billing (Paddle), notifications and settings: design

Status: draft for approval · 2026-12-12 (builder check done; owner answered the three open questions)

## Intent

Trackr needs a back office to run as a business. Filament was removed because the owner does not want a second, PHP-rendered UI. The replacement is an **admin area inside the existing Nuxt app**. It talks only to the **Laravel API**, which stays the one API for the customer dashboard, the admin and the gateway.

The owner asked for everything at once:
- customer management;
- subscriptions and billing;
- plans and pricing;
- notification channels;
- invoicing;
- the settings these need.

**Payments:** Paddle (Paddle Billing, the current API, not Paddle Classic). Paddle is the merchant of record, so it sells to the customer, collects and remits tax, and issues invoices. The business is registered in Bangladesh, which is why Stripe is not an option.

## Goals

1. **Admin access.** Platform admins (users with `is_admin`) get an Admin area at `/admin` in the Nuxt app. The API enforces access, not the UI.
2. **Customers.** Admins can find and manage any customer and everything under it: people, containers, domains, subscriptions, invoices, usage and activity. They also have the operator actions Filament had: pause, resume, disable, check DNS and delete.
3. **Plans and pricing.** Admins edit plans (limits, features, visibility, order) and prices (monthly and annual) without code. Prices are synced to Paddle.
4. **Subscriptions.** Customers subscribe, upgrade, downgrade and cancel from the dashboard, paying through Paddle's checkout. Admins see every subscription and can change or cancel one, or comp a container.
5. **Invoicing.** Customers and admins can see every transaction and download Paddle's invoice PDF. Admins can refund, and can send a manual invoice with a payment link. A manual invoice lets an agency's client pay without owning the account (audit finding 35).
6. **Metering and limits.** The gateway counts requests per container. Each container's usage is shown against its plan, with warnings at 80% and 100% and a block at 110%. Free is soft-blocked, never deleted.
7. **Notification channels.** Admins configure where platform events go (email, Slack, signed webhooks) and which events go to each channel, with a test button and a delivery log.
8. **Settings.** Admins manage company details, sign-up open or closed, default region and plan, usage thresholds, and a maintenance banner. They can also see, read-only, whether Paddle is configured.

## Non-goals (this round)

- Roles below platform admin, such as "support" or "finance". One `is_admin` flag; roles can come later.
- Impersonating a customer.
- Customers' own alert channels and alert rules (the roadmap's monitoring phase). This round only routes *platform* events to *admin* channels.
- Multiple currencies. Prices are in USD. Paddle shows local tax.
- Migrating existing subscribers to a new price. A price change applies to new subscriptions only.
- Usage-based overage charges. Limits block; they don't bill extra.
- Showing invoices in our own name. Paddle is the seller, so its invoices name Paddle.

## Anti-goals

- **No secret ever goes back to the browser.** This covers the Paddle API key, the webhook secret, SMTP passwords, Slack URLs and webhook signing secrets. The API returns only "set" plus a short hint.
- **Webhooks must be authenticated.** An unauthenticated or replayed Paddle webhook must never change a subscription or a container's plan.
- **Admins edit through actions, not raw fields.** No raw status editing: admins act through named actions, so a container cannot be put in a state the provisioner never produces.
- **Billing never kills live tracking unannounced.** A failed payment never blocks a container at once. Paddle's retry period applies first, then a downgrade to Free, then the normal Free limits.

## Constraints

- **Paddle approval.** Bangladesh is not on Paddle's list of unsupported seller countries, but Paddle reviews every seller. Live approval and the payout route must be confirmed with Paddle by the owner. All building and testing uses Paddle's **sandbox**.
- **Webhooks need a public URL.** Paddle cannot reach localhost. Local end-to-end testing needs a tunnel (for example cloudflared). We also provide a `billing:sync` command that pulls subscriptions and transactions from Paddle's API, for reconciliation and for local use without a tunnel.
- **Credentials stay in `.env`.** Paddle credentials (API key, client-side token, webhook secret, sandbox flag) stay in `api/.env`. The admin Settings page shows whether each is present, but they cannot be edited in the UI.
- **Admins need 2FA.** Admin endpoints require two-factor sign-in to be confirmed on the admin's account. Without it they get 403 `two_factor_required` and a prompt to set it up.
- **Existing stack.** Laravel 13, Sanctum SPA cookies through the Nuxt proxy, Fortify 2FA, MariaDB, Redis, Nuxt 4 with Tailwind v4 and the existing UI components. No new UI framework.
- **Audit trail.** Every admin mutation is written to `audit_logs` with the admin as actor and `properties.via = "admin"`.

## Approaches considered

**Admin UI**
- **Chosen: in the existing Nuxt app, under `/admin`, with its own layout.** It shares login, the API proxy, the design system and types.
- **Rejected: a second Nuxt app.** It would duplicate the auth cookies, the proxy and the components, for no gain.

**Paddle integration**
1. **Chosen: Laravel Cashier (Paddle) 2.x.**
   - It handles webhook signature checks, customers, subscriptions, transactions, checkout sessions, swaps with proration, pause and cancel.
   - Billable model: `Workspace`. Each paid container is one Cashier subscription, with `type = "container:<uuid>"`.
   - We add our own Paddle API client only for what Cashier lacks: products and prices, adjustments (refunds), manually-collected transactions and invoice PDFs.
   - Fallback: if Cashier Paddle does not yet support Laravel 13, use approach 2 with the same tables and interfaces.
2. **Hand-rolled Paddle Billing client.** Full control, but we would re-implement webhook verification, signature tolerance, subscription state and checkout. More code, more risk.
3. **Paddle-hosted only (checkout links plus Paddle's customer portal, no local copy).** Least code, but there would be no local subscription state. Admins could not see revenue, and limits could not follow plan changes. Rejected.

**Billing unit:** per container (each container has its own plan today, as on Stape).

**Billing accounts** (*my call, from the builder check*): Paddle allows one customer per email, and one person can own several workspaces. So the Cashier billable is a **`BillingAccount`** keyed by billing email (unique), holding the Paddle customer id. A workspace points at one billing account: its billing email, defaulting to the owner's. Workspaces that share an email share the Paddle customer. Subscriptions and transactions are still tied to a workspace and container through `custom_data`, so each workspace sees only its own.

## Design

### 1. Admin access and layout

- **API.** Routes live under `/api/v1/admin/*`, behind `auth:sanctum` plus a new `admin` middleware:
  - `is_admin` must be true, otherwise 403 `not_admin`;
  - 2FA must be confirmed, otherwise 403 `two_factor_required`.
- **Rate limit:** 120 requests per minute per admin.
- **Nuxt.**
  - Pages: `app/pages/admin/**`, layout `admin`, with a middleware that redirects non-admins to `/app`.
  - The dashboard sidebar shows an "Admin" link for admins only.
  - Admin lists are server-paginated (25 per page), searchable and filterable. Query state lives in the URL.
- **Sections:** Overview · Customers · Users · Containers · Domains · Subscriptions · Invoices · Plans · Notifications · Settings · Audit log.

### 2. Overview

Counts and short lists:
- customers, and new ones in the last 7 and 30 days;
- active paid subscriptions and **MRR**, computed from local subscription rows, annual divided by 12;
- `past_due` subscriptions;
- containers by status, and domains in a failing status;
- containers at or over 100% of their limit;
- the last 10 transactions and the last 10 sign-ups.

### 3. Customers (workspaces) and users

**Customers list**
- Columns: name, owner email, created, containers (count by status), paid containers, MRR, billing country, flags (suspended, past due).
- Search by name, owner email, container public id or domain host.

**Customer detail.** Tabs:
- Overview: owner, billing email, country, Paddle customer id, MRR.
- Members: role, 2FA status.
- Containers: plan, status, usage this period.
- Domains.
- Subscriptions.
- Invoices.
- Activity: the audit log filtered to the workspace.

**Customer actions**
- Edit name, owner (must be a member), billing email and billing country.
- **Suspend customer** (with a reason):
  - every container becomes `disabled`, so its sGTM stops and the gateway returns 410/403 as today;
  - the workspace gets `suspended_at` and a reason;
  - members can still sign in and see a banner with the reason, but cannot create or change containers (403 `workspace_suspended`).
- **Unsuspend:** containers return to their previous status and are redeployed.
- **Delete customer:** soft delete. Only allowed with no active paid subscription; admins cancel subscriptions first.
- **Suspension and billing** (*my call*): suspending **pauses** the customer's Paddle subscriptions, so there's no charge while suspended. Unsuspending resumes them. Suspended members can still open the billing page to pay an open invoice, update the card or cancel.

**Containers (also a global list)**
- Pause, Resume, and Disable (with a reason the customer sees). These are the existing provisioner paths.
- Check DNS for a domain.
- Delete.
- **Change plan.** Two paths:
  - if the container has a Paddle subscription, this goes through Paddle (see §5);
  - if not, admins can set a **complimentary plan**: any plan, no charge, marked `comped`, with an optional end date, after which the container returns to Free.

**Users list and detail**
- Search by name or email. Columns: workspaces, admin flag, 2FA, last sign-in, created.
- Actions:
  - edit name and email;
  - grant or remove admin, with a guard so the last admin cannot be removed;
  - reset 2FA;
  - **disable sign-in** (`users.disabled_at` plus a reason; existing sessions and tokens are revoked);
  - enable sign-in;
  - send a password reset email.
- Admins cannot disable themselves.

### 4. Plans and pricing

**The `plans` table stays the source of truth** for limits and features.

Fields admins edit:
- name, public, sort, request limit, domain limit, log retention days, replicas;
- features (a fixed, known list with labels, each on or off).

Limit changes apply immediately to every container on the plan, through route republishing for limit state and the next limit evaluation.

**Plan codes are immutable after creation.**
- A plan in use cannot be deleted, only hidden (`public = false`) or **retired** (`retired_at`).
- New containers and checkouts can't pick a retired plan; existing ones keep it.

**New `plan_prices` table:** `id`, `plan_id`, `interval` (month or year), `amount_cents` (USD), `paddle_price_id`, `active`, `created_at`.

**Pricing rules**
- **Saving a price** creates a new Paddle price under the plan's Paddle product, marks the old local row inactive, and archives the old Paddle price. Existing subscriptions keep their old price; new checkouts use the active one.
- **Free has no Paddle price**: amount 0, never charged, no subscription.
- **Paddle products** are created or updated automatically when a plan is created or renamed (`plans.paddle_product_id`).
- **"Sync with Paddle"** re-pushes all plans and prices, idempotently. A plan whose Paddle sync failed shows the error and is not offered at checkout.
- The landing page and the dashboard read prices from active `plan_prices`. `plans.price_*_cents` are dropped after migrating their values into `plan_prices`.

### 5. Subscriptions (customer side and admin side)

**Customer: container → Plan tab**
- Shows the current plan, the billing interval, the next bill date and amount, and usage this period.
- **Choose a plan**, monthly or annual: a paid plan opens Paddle's overlay checkout (Paddle.js) with:
  - the price id;
  - the Paddle customer (created on first checkout from the workspace, using the billing email or the owner's email);
  - `custom_data = {workspace_id, container_id, plan_id}`.
- Billing is managed by the workspace roles the code already allows: **Owner** and **Billing** (`WorkspaceRole::canManageBilling()`, *my call*).
- The container's plan changes when the **webhook** confirms the subscription, never on the client's word. The page polls the container until the plan changes, with a 60 s timeout, then tells the customer it will update shortly.
- **Upgrade** (paid to higher paid): swap with immediate prorated charge.
- **Downgrade** (paid to lower paid): takes effect at the next billing date, shown as "scheduled".
- **Cancel:** at the end of the period. The container returns to Free then, and the change can be undone until then.
- **Deleting a container that has a subscription** (customer or admin, *my call*): the confirmation says "Billing for this container stops now. The rest of this period is not refunded." The subscription is canceled immediately, with no automatic refund. Admins can refund by hand (§6).
- **Update payment method:** Paddle's hosted flow (the subscription's update-payment-method transaction).

**Webhooks handled** (Cashier's events plus our listeners):
- `subscription.created`, `subscription.updated`, `subscription.canceled`, `subscription.past_due`, `subscription.paused`, `subscription.resumed`;
- `transaction.completed`, `transaction.paid`, `transaction.payment_failed`;
- `adjustment.created`, `adjustment.updated`.

**Mapping to the container**
- Active or trialing subscription → the container's `plan_id` is the subscription's plan.
- `past_due` → the plan is kept; customer and admins are notified; the container banner says "payment failed".
- Canceled (period ended), or paused by Paddle after failed retries → the container goes to Free. Limits are then evaluated, so it may be blocked if over Free's limit (never deleted).

**Idempotency**
- Every webhook is stored first in a `webhook_events` table (unique Paddle event id) and processed once.
- Out-of-order events: compare `occurred_at` with the subscription's last-applied event time.

**Admin: Subscriptions list**
- Filter by status, plan or customer.
- Actions:
  - change plan (with a proration choice: immediately or next billing date);
  - cancel now or at period end;
  - pause or resume;
  - **open in Paddle** (a link to the sandbox or live dashboard).

### 6. Invoicing

- **Local `transactions`** come from Cashier and webhooks: Paddle id, status, totals, tax, currency, billed time, invoice number, subscription or container link.
- **Customer:** Billing page lists transactions per workspace, with an invoice PDF download. Paddle's API returns a short-lived URL, so the API redirects to it.
- **Admin: Invoices list** (all transactions; filter by status, customer, date). Actions:
  - download PDF;
  - **refund**, full or by line, with a reason. This is a Paddle adjustment; status updates via webhook.
  - **Create manual invoice:**
    - choose the customer, line items (from plan prices or custom amounts), payment terms (for example net 14) and the billing email;
    - creates a Paddle *manually-collected* transaction, which Paddle emails as an invoice with a payment link;
    - the payment link is also shown to copy;
    - this covers the agency case, where a client pays without owning the account.
  - **Two kinds** (*owner's decision*):
    - **One-off charge:** custom lines, one invoice and a pay link. It changes no container's plan.
    - **Invoiced subscription for a container:** the admin picks a container and a plan price, and enters the client's billing email (its own billing account, so its own Paddle customer). Paddle creates a manually-collected transaction with `custom_data = {workspace_id, container_id, plan_id}`. When it is paid, Paddle turns it into a subscription with manual collection: Paddle emails the client an invoice every period. That subscription maps onto the container exactly like a card subscription (§5).
- Refund requests also notify the admin channels.

### 7. Metering and limits

**Gateway**
- For every proxied request to a container, increment an in-memory counter per container. Health checks and 4xx returned by the gateway itself are not counted.
- Every 5 s, flush to Redis with `HINCRBY gw:usage:<YYYYMMDDHH> <container_public_id> n` (TTL 7 days).
- On shutdown, flush.
- An under-count of at most 5 s on a crash is accepted (roadmap target ≤ 0.01%).

**API**
- A `usage:rollup` job (every 5 minutes) moves completed and current hours into `usage_hourly` (container, hour, count; upserted, so it is idempotent).
- It maintains `containers.period_requests` for the current period.

**Usage period** (*my call*): request limits are **per month** on every plan, as the plans are described everywhere.
- Paid, monthly or annual: monthly windows anchored to the subscription's start day. An annual Pro customer gets 500k requests each month, not each year.
- Free and comped: the calendar month in UTC.

**Limit evaluation** (after each rollup):
- under 80% → `ok`;
- 80% or more → `warn_80`, once per period, emailing the workspace's Owner, Admin and Developer members;
- 100% or more → `warn_100`, once per period, same emails;
- 110% or more:
  - **Free:** blocked immediately.
  - **Paid and comped** (*owner's decision*): a grace period starts (default 3 days, a platform setting), with emails to the customer and an admin-channel event. If still at 110% or more when grace ends, the container is blocked until it upgrades or the monthly window resets.
  - Blocking is always soft: never deleted, and the container resumes on upgrade or reset.
- The `grace_period` and `soft_block_over_limit` plan features are dropped from the feature list. Grace now applies to every paid plan, and every block is soft.
- `blocked` is published to the gateway, which already answers 403 `container_blocked`.
- **New period, or upgrade to a plan with a higher limit:** re-evaluate immediately, which unblocks.
- Thresholds (80, 100, 110 and grace days) are platform settings.

**Custom domains over a smaller plan's limit** (*owner's decision*). This happens after a cancel, a failed payment ending in Free, a downgrade or an expired comp.
- All domains keep serving for **14 days**, with a dashboard warning and emails at the start and 3 days before the end.
- After 14 days, only the **oldest** domains within the new limit (by `created_at`) keep serving. The others get the status `over_limit`: removed from the gateway, shown with the reason "Your plan includes N domains".
- They come back automatically when the plan allows them again (upgrade), or when the customer removes enough domains.
- Plan-gated features (logs, cookie keeper and so on) follow the new plan immediately.

**Dashboard:** a usage meter on each container (requests this period of limit, with reset date) and on the customer detail in admin.

### 8. Notification channels (platform events to admin channels)

**Channels**, stored in `notification_channels` with secrets encrypted at rest:
- **Email:** recipients list. Delivered with the app's mailer.
- **SMTP / mailer settings:** host, port, user, password (encrypted), from name and address. Editable in Settings → Email delivery, with a "send test email" button. When set, they override `.env` mail settings.
- **Slack:** incoming webhook URL (encrypted).
- **Webhook:** URL, plus an auto-generated signing secret (shown once). Requests are POSTed as JSON with:
  - `X-Trackr-Signature: sha256=<hex HMAC of timestamp.body>`;
  - `X-Trackr-Timestamp`;
  - 3 retries with backoff.

**Events** (a fixed catalogue):
- `customer.signed_up`
- `subscription.created`, `subscription.canceled`, `subscription.past_due`
- `transaction.completed`, `transaction.payment_failed`, `refund.created`
- `container.error`
- `domain.acme_failed`, `certificate.expired`
- `usage.blocked`
- `paddle.sync_failed`, `webhook.signature_failed`

**Routing:** a matrix of events × channels with checkboxes. Defaults: every event to the email channel.

**Delivery log:** `notification_deliveries` keeps the last 30 days. Each row has the channel, event, status, response code, error and time, and a "send again" action. A "Test" button sends a sample event.

Customer-facing emails (domain active, invitation, payment failed, usage warnings) stay as Laravel notifications to workspace members. They are not routed through admin channels.

### 9. Settings

A `settings` key/value table: typed values, encrypted where secret, cached, audited on change. Sections:
- **Company:** legal name, address, tax id, support email, logo URL. Used in emails and the dashboard footer. Paddle's invoices name Paddle as seller.
- **Sign-up:** open or closed, plus an optional allowed email domains list.
- **Defaults:** default region and default plan for new containers.
- **Usage limits:** warn and block percentages, grace days.
- **Maintenance banner:** a message shown on the dashboard, and an on/off switch.
- **Email delivery:** SMTP settings (§8).
- **Paddle (read-only):**
  - environment (sandbox or live) and whether each credential is present;
  - webhook URL to paste into Paddle;
  - last webhook received, last sync, and a "Sync now" button.

### 10. Data changes (summary)

- **New tables:**
  - from Cashier Paddle: `customers`, `subscriptions`, `subscription_items`, `transactions`;
  - `plan_prices`, `webhook_events`, `usage_hourly`, `notification_channels`, `notification_routes`, `notification_deliveries`, `settings`.
- **`workspaces`:** `billing_account_id`, `suspended_at`, `suspended_reason`.
- **`users`:** `disabled_at`, `disabled_reason`, `last_login_at`.
- **`plans`:** `paddle_product_id`, `paddle_sync_error`, `retired_at`. The price columns move to `plan_prices`.
- **`billing_accounts`:** billing email (unique) and Paddle customer id; the Cashier billable. `workspaces.billing_account_id`.
- **`domains`:** `over_limit_since`, and the new status `over_limit`.
- **`containers`:**
  - `comped_until`, `comped_plan_id`;
  - `grace_started_at`;
  - `domains_grace_until`;
  - `status_before_suspend`;
  - `period_started_at`, `period_ends_at`, `period_requests`;
  - `limit_state` gains `warn_80` and `warn_100`. The gateway treats anything except `blocked` as allowed.

### 11. Testing

- Paddle HTTP calls are faked in tests. Webhook tests use fixture payloads signed with a test secret, and include a bad signature and a replay.
- Feature tests cover:
  - admin access (not admin, no 2FA) and every admin action, including the audit entries;
  - plan and price sync;
  - each subscription mapping;
  - suspension;
  - limit evaluation thresholds;
  - notification routing and webhook signing.
- Go tests cover counter flushing.
- End to end, run by the builder with the owner's Paddle sandbox credentials and a tunnel: subscribe, upgrade, cancel, refund and a manual invoice. Results go into this spec.

## Decisions log

**Owner**
- Paddle as merchant of record; business registered in Bangladesh.
- Build all parts in one go.
- Paid containers are blocked too, after a grace period.
- Extra domains: 14-day grace, then the oldest are kept.
- Manual invoices: both one-off and invoiced subscriptions.

**My calls** (from the builder check)
- Monthly usage windows on every plan.
- Billing accounts keyed by billing email.
- Billing managed by the Owner and Billing roles.
- Deleting a paid container cancels it now, with no automatic refund.
- Suspension pauses subscriptions.
- Downgrades are scheduled locally and applied at the next billing date, because Paddle cannot defer an item change.
- Usage counters go in the gateway's Redis DB (2).
- Replica changes from a plan edit apply on the next redeploy.

## Left to the builder

- Page layouts and component breakdown in Nuxt, following the existing dashboard look.
- Exact API resource shapes, pagination format (follow the existing resources), and index choices.
- Exact retry/backoff numbers for outbound webhooks, and the delivery log's retention job.
- Whether Cashier's own migrations are used as-is or adapted (keep its table names if used).

## Results (2026-12-12, branch `admin-billing`)

- **Automated:** PHP 275/275 (Paddle API faked at the HTTP layer; webhooks signed with a test secret), Go `vet` + tests pass (metering, counter), `vue-tsc` clean.
- **End-to-end against a Paddle sandbox: not run.** `api/.env` has no Paddle sandbox credentials yet. The run needs the owner's sandbox API key, client-side token, webhook secret and a tunnel (README, "Paddle (sandbox) setup"). Still to run: subscribe Pro monthly, upgrade to Business, schedule a downgrade, cancel and undo, full refund, manual one-off invoice, manual container-plan invoice paid with the test card.
